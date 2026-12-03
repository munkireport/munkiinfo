<?php

use CFPropertyList\CFPropertyList;

class Munkiinfo_model extends \Model
{
    /** Keys that must never be stored (often contain secrets). */
    private $blocked_keys = [
        'AdditionalHttpHeaders',
    ];

    /** URL prefs that may embed credentials or tokens (client + Apple catalog). */
    private $url_keys = [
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

    /** Soft cap on keys stored per client upload. */
    private $max_keys = 150;

    /** Sanity cap after TEXT migration (protects against huge payloads). */
    private $max_value_length = 65535;

    public function __construct($serial = '')
    {
          parent::__construct('id', 'munkiinfo'); //primary key, tablename
          $this->rs['id'] = "";
          $this->rs['serial_number'] = $serial;
          $this->rs['munkiinfo_key'] = '';
          $this->rs['munkiinfo_value'] = '';

        if ($serial) {
            $this->retrieve_record($serial);
          
            $this->serial = $serial;
        }
    }

  /**
   * Process data sent by postflight
   *
   * @param string data
   * @author erikng
   **/
    public function process($data)
    {
        // Parse plist or YAML data
        $trimmedData = ltrim($data);
        if (strpos($trimmedData, '<?xml') === 0 || strpos($trimmedData, '<!DOCTYPE plist') !== false || strpos($trimmedData, '<plist') !== false) {
            $parser = new CFPropertyList();
            $parser->parse($data, CFPropertyList::FORMAT_XML);
            $parsedData = $parser->toArray();
        } else {
            $parsedData = \Symfony\Component\Yaml\Yaml::parse($data);
        }

        if (!$parsedData) {
            return;
        }

        $item = array_pop($parsedData);
        if (!$item || !is_array($item)) {
            return;
        }

        $rows = [];
        foreach ($item as $key => $val) {
            if (count($rows) >= $this->max_keys) {
                break;
            }
            if (! is_string($key) || ! preg_match('/^[A-Za-z0-9_]{1,64}$/', $key)) {
                continue;
            }
            if (in_array($key, $this->blocked_keys, true)) {
                continue;
            }

            $value = $this->normalize_value($val);
            if (in_array($key, $this->url_keys, true)) {
                $value = self::sanitize_url($value);
            }

            $rows[] = [
                'serial_number' => $this->serial_number,
                'munkiinfo_key' => $key,
                'munkiinfo_value' => $value,
            ];
        }

        $dbh = $this->getdbh();
        $dbh->beginTransaction();
        try {
            $this->deleteWhere('serial_number=?', $this->serial_number);
            if ($rows) {
                $stmt = $dbh->prepare(
                    'INSERT INTO munkiinfo (serial_number, munkiinfo_key, munkiinfo_value) VALUES (?, ?, ?)'
                );
                foreach ($rows as $row) {
                    $stmt->execute([
                        $row['serial_number'],
                        $row['munkiinfo_key'],
                        $row['munkiinfo_value'],
                    ]);
                }
            }
            $dbh->commit();
        } catch (Exception $e) {
            if ($dbh->inTransaction()) {
                $dbh->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Strip userinfo and query/fragment from URLs that may contain secrets.
     * Public so migrations can reuse the same rules.
     *
     * @param string $url
     * @return string
     */
    public static function sanitize_url($url)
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

    /**
     * Coerce preference values to a safe string for storage.
     *
     * @param mixed $val
     * @return string
     */
    private function normalize_value($val)
    {
        if ($val === null) {
            $val = '';
        } elseif (is_bool($val)) {
            $val = $val ? 'True' : 'False';
        } elseif (is_array($val) || is_object($val)) {
            $encoded = json_encode($val);
            $val = ($encoded === false) ? '' : $encoded;
        } else {
            $val = (string) $val;
        }

        if (strlen($val) > $this->max_value_length) {
            if (function_exists('mb_strcut')) {
                $val = mb_strcut($val, 0, $this->max_value_length, 'UTF-8');
            } else {
                $val = substr($val, 0, $this->max_value_length);
            }
        }

        return $val;
    }
}
