<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MunkiinfoValueToTextAndSanitizeUrls extends Migration
{
    private $tableName = 'munkiinfo';

    private $urlKeys = [
        'SoftwareRepoURL',
        'PackageURL',
        'CatalogURL',
        'ManifestURL',
        'ClientResourceURL',
        'IconURL',
        'HelpURL',
        'SoftwareUpdateServerURL',
        'AppleCatalogURL',
    ];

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

        // Sanitize URL-like keys (strip userinfo / query / fragment)
        $connection = Capsule::connection();
        $connection->table($this->tableName)
            ->whereIn('munkiinfo_key', $this->urlKeys)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($connection) {
                foreach ($rows as $row) {
                    $clean = self::sanitize_url($row->munkiinfo_value);
                    if ($clean !== $row->munkiinfo_value) {
                        $connection->table($this->tableName)
                            ->where('id', $row->id)
                            ->update(['munkiinfo_value' => $clean]);
                    }
                }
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
        // URL sanitize is irreversible
    }

    /**
     * Snapshot of URL sanitizer (keep self-contained — do not require the model).
     * Strips userinfo and query/fragment from URLs that may contain secrets.
     *
     * @param string $url
     * @return string
     */
    private static function sanitize_url($url)
    {
        if ($url === null || $url === '') {
            return '';
        }
        $url = (string) $url;

        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            if (strpos($url, '@') !== false || strpos($url, '?') !== false || strpos($url, '#') !== false) {
                return '';
            }
            return $url;
        }

        $host = $parts['host'];
        if (strpos($host, ':') !== false && $host[0] !== '[') {
            $host = '[' . $host . ']';
        }
        if (! empty($parts['port'])) {
            $host .= ':' . $parts['port'];
        }

        $path = isset($parts['path']) ? $parts['path'] : '';
        return $parts['scheme'] . '://' . $host . $path;
    }
}
