<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

class MunkiinfoSanitizeUrlValues extends Migration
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
        if (! Capsule::schema()->hasTable($this->tableName)) {
            return;
        }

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
        // Irreversible: original credentials/tokens cannot be restored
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

        // Scheme-relative URLs: //user:pass@host/path
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            // Fail closed for credential/token-looking strings without a usable URL shape
            if (strpos($url, '@') !== false || strpos($url, '?') !== false || strpos($url, '#') !== false) {
                return '';
            }
            return $url;
        }

        $host = $parts['host'];
        // Restore brackets for IPv6 hosts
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
