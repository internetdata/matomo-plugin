<?php

namespace Piwik\Plugins\InternetData\Columns;

use Piwik\Metrics\Formatter;
use Piwik\Network\IPUtils;
use Piwik\Piwik;
use Piwik\Plugins\InternetData\Failure;
use Piwik\Plugins\InternetData\Lookup;
use Piwik\Plugins\UserCountry\Columns\Base;
use Piwik\Tracker\Action;
use Piwik\Tracker\Request;
use Piwik\Tracker\Visitor;

/** How each visit came: through a VPN, a proxy, Tor or a privacy relay, from a server, or directly. */
class ConnectionType extends Base
{
    const LABELS = [
        'direct' => 'InternetData_Direct',
        'vpn' => 'InternetData_Vpn',
        'proxy' => 'InternetData_Proxy',
        'tor' => 'InternetData_Tor',
        'relay' => 'InternetData_Relay',
        'hosting' => 'InternetData_Hosting',
    ];

    protected $columnName = 'internetdata_connection';
    protected $columnType = 'VARCHAR(10) NULL';
    protected $type = self::TYPE_TEXT;
    protected $category = 'UserCountry_VisitLocation';
    protected $nameSingular = 'InternetData_ConnectionType';
    protected $namePlural = 'InternetData_ConnectionTypes';
    protected $segmentName = 'connectionType';
    protected $acceptValues = 'direct, vpn, proxy, tor, relay, hosting';

    /** A connection type's name, for what a visit or a report's row holds. */
    public static function label($connection): string
    {
        return Piwik::translate(self::LABELS[$connection] ?? 'General_Unknown');
    }

    public function formatValue($value, $idSite, Formatter $formatter)
    {
        return self::label($value);
    }

    /**
     * @param Action|null $action
     * @return string|null
     */
    public function onNewVisit(Request $request, Visitor $visitor, $action)
    {
        $ip = $this->getUserInfo($request, $visitor)['ip'];
        if ($ip !== IPUtils::binaryToStringIP($request->getIp())) {
            // Your privacy settings leave only the network, and a VPN's or Tor's servers are single addresses.
            return null;
        }
        try {
            $record = Lookup::getInstance()->ask($ip);
        } catch (Failure $e) {
            return null;
        }
        return $record === null ? null : $record->connection();
    }
}
