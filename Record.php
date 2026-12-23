<?php

namespace Piwik\Plugins\InternetData;

/**
 * What is known of one address, from either source. Text is empty, and a flag absent, where nothing is known: a field
 * your plan or your databases leave out isn't the same as "no".
 */
class Record
{
    /** The proxies one flag stands for here. */
    const PROXIES = ['pubproxy', 'resproxy', 'mobproxy', 'dcproxy', 'ispproxy'];

    /** @var string[] country, region_code, region, city, postal_code, latitude, longitude, as_name, company */
    public $text = [];

    /** @var bool[] vpn, tor, relay, hosting, and each of PROXIES */
    public $flags = [];

    public function get(string $name): string
    {
        return $this->text[$name] ?? '';
    }

    /**
     * How the visitor comes: the first of these that holds. Each visit gets one, so a report's rows add up to all of
     * them. A VPN server is on a hosting network too, and is a VPN here. Null is where not even VPNs and Tor are known.
     */
    public function connection(): ?string
    {
        $proxies = array_intersect_key($this->flags, array_flip(self::PROXIES));
        $held = [
            'tor' => $this->flags['tor'] ?? null,
            'vpn' => $this->flags['vpn'] ?? null,
            'proxy' => $proxies === [] ? null : in_array(true, $proxies, true),
            'relay' => $this->flags['relay'] ?? null,
            'hosting' => $this->flags['hosting'] ?? null,
        ];
        foreach ($held as $connection => $holds) {
            if ($holds === true) {
                return $connection;
            }
        }
        return $held['tor'] === false && $held['vpn'] === false ? 'direct' : null;
    }
}
