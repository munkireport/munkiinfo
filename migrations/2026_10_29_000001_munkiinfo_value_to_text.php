<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MunkiinfoValueToText extends Migration
{
    private $tableName = 'munkiinfo';

    public function up()
    {
        $capsule = new Capsule();

        if (! $capsule::schema()->hasTable($this->tableName)) {
            return;
        }

        // Drop value-only index; TEXT columns cannot use a full MySQL index safely
        try {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                $table->dropIndex(['munkiinfo_value']);
            });
        } catch (Exception $e) {
            // Index may already be absent or named differently
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->text('munkiinfo_value')->nullable()->change();
        });
    }

    public function down()
    {
        $capsule = new Capsule();

        if (! $capsule::schema()->hasTable($this->tableName)) {
            return;
        }

        // Truncate before shrinking back to VARCHAR(255) so strict MySQL accepts the change
        try {
            $driver = $capsule::connection()->getDriverName();
            if ($driver === 'mysql') {
                $capsule::connection()->statement(
                    'UPDATE '.$this->tableName.' SET munkiinfo_value = LEFT(munkiinfo_value, 255) WHERE CHAR_LENGTH(munkiinfo_value) > 255'
                );
            } elseif ($driver === 'sqlite') {
                $capsule::connection()->statement(
                    'UPDATE '.$this->tableName.' SET munkiinfo_value = SUBSTR(munkiinfo_value, 1, 255) WHERE LENGTH(munkiinfo_value) > 255'
                );
            }
        } catch (Exception $e) {
            // Best-effort; change() may still fail on oversize rows
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->string('munkiinfo_value')->nullable()->change();
        });

        try {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                $table->index('munkiinfo_value');
            });
        } catch (Exception $e) {
            // Ignore if index already exists
        }
    }
}
