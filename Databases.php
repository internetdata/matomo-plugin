<?php

namespace Piwik\Plugins\InternetData;

use MaxMind\Db\Reader;

/** The InternetData MMDB files of one folder, read with the library Matomo brings. */
class Databases
{
    /** The databases an address is a signal's by being in. */
    const PRESENCE = [
        'vpn_ip' => 'vpn', 'vpn_ip_extended' => 'vpn', 'tor_ip' => 'tor', 'relay_ip' => 'relay',
        'hosting_ip' => 'hosting', 'resproxy_ip' => 'resproxy', 'mobproxy_ip' => 'mobproxy',
        'dcproxy_ip' => 'dcproxy', 'ispproxy_ip' => 'ispproxy',
    ];

    /** The databases something else is read from, in the order they are asked: a later one's answer stands. */
    const READ = [
        'ip_country' => ['country' => 'country'],
        'ip_geolocation' => [
            'country' => 'country', 'region_code' => 'region_code', 'region' => 'region', 'city' => 'city',
            'postal_code' => 'postal_code', 'latitude' => 'latitude', 'longitude' => 'longitude',
        ],
        'ip_asn' => ['name' => 'as_name'],
        'ip_company' => ['name' => 'company'],
    ];

    /** @var Reader[]|null by the database's ID, without its window and version */
    private $readers;

    /** @var string */
    private $folder;

    public function __construct(string $folder)
    {
        $this->folder = $folder;
    }

    /** @return string[] the databases the folder has, by ID */
    public function names(): array
    {
        $names = array_keys($this->readers());
        sort($names);
        return $names;
    }

    public function find(string $ip): Record
    {
        $record = new Record();
        $readers = $this->readers();
        foreach (self::PRESENCE as $name => $signal) {
            if (isset($readers[$name])) {
                $record->flags[$signal] = ($record->flags[$signal] ?? false) || $readers[$name]->get($ip) !== null;
            }
        }
        if (isset($readers['pubproxy_ip'])) {
            // An address a proxy only listens on isn't where its users' requests come from.
            $record->flags['pubproxy'] = ($readers['pubproxy_ip']->get($ip)['exit'] ?? '') === 'true';
        }
        foreach (self::READ as $name => $fields) {
            $found = isset($readers[$name]) ? $readers[$name]->get($ip) : null;
            foreach ($fields as $field => $as) {
                if (($found[$field] ?? '') !== '') {
                    $record->text[$as] = (string) $found[$field];
                }
            }
        }
        return $record;
    }

    /** @return Reader[] */
    private function readers(): array
    {
        if ($this->readers === null) {
            $this->readers = [];
            $paths = glob($this->folder . '/*.mmdb') ?: [];
            foreach ($paths as $path) {
                try {
                    $reader = new Reader($path);
                } catch (\Exception $e) {
                    // Half copied, say. The rest still answer.
                    continue;
                }
                // Each names itself: "internetdata tor_ip_v1.mmdb", or "internetdata dcproxy_ip_7d_v1.sample.mmdb".
                $named = '/^internetdata ([a-z_]+?)(?:_\d+d)?_v\d+(?:\.sample)?\.mmdb$/';
                $type = (string) $reader->metadata()->databaseType;
                $name = preg_match($named, $type, $match) ? $match[1] : '';
                if (isset(self::PRESENCE[$name]) || isset(self::READ[$name]) || $name === 'pubproxy_ip') {
                    $this->readers[$name] = $reader;
                }
            }
        }
        return $this->readers;
    }
}
