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
        foreach (self::PRESENCE as $name => $signal) {
            $found = $this->read($name, $ip);
            if ($found !== false) {
                $record->flags[$signal] = ($record->flags[$signal] ?? false) || $found !== null;
            }
        }
        $found = $this->read('pubproxy_ip', $ip);
        if ($found !== false) {
            // An address a proxy only listens on isn't where its users' requests come from.
            $record->flags['pubproxy'] = ($found['exit'] ?? '') === 'true';
        }
        foreach (self::READ as $name => $fields) {
            $found = $this->read($name, $ip);
            foreach ($fields as $field => $as) {
                if (($found[$field] ?? '') !== '') {
                    $record->text[$as] = (string) $found[$field];
                }
            }
        }
        return $record;
    }

    /** @return array|null|false what a database says of an address, null for nothing, and false where it can't say */
    private function read(string $name, string $ip)
    {
        $reader = $this->readers()[$name] ?? null;
        try {
            return $reader === null ? false : $reader->get($ip);
        } catch (\Exception $e) {
            // Damaged: the rest still answer.
            return false;
        }
    }

    /** @return Reader[] */
    private function readers(): array
    {
        if ($this->readers === null) {
            $this->readers = [];
            $ranks = [];
            foreach (glob($this->folder . '/*.mmdb') ?: [] as $path) {
                try {
                    $reader = new Reader($path);
                } catch (\Exception $e) {
                    // Half copied, say. The rest still answer.
                    continue;
                }
                // Each names itself: "internetdata tor_ip_v1.mmdb", or "internetdata dcproxy_ip_7d_v1.sample.mmdb".
                $named = '/^internetdata ([a-z_]+?)(?:_(\d+)d)?_v(\d+)(\.sample)?\.mmdb$/';
                if (!preg_match($named, (string) $reader->metadata()->databaseType, $match)) {
                    continue;
                }
                $name = $match[1];
                // Of two, the whole one over a sample, then the newer version, then the one that looks back further.
                $rank = [isset($match[4]) ? 0 : 1, (int) $match[3], (int) $match[2]];
                $known = isset(self::PRESENCE[$name]) || isset(self::READ[$name]) || $name === 'pubproxy_ip';
                if ($known && $rank > ($ranks[$name] ?? [])) {
                    $ranks[$name] = $rank;
                    $this->readers[$name] = $reader;
                }
            }
        }
        return $this->readers;
    }
}
