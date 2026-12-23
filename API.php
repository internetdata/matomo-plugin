<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Archive;
use Piwik\DataTable\DataTableInterface;
use Piwik\Piwik;
use Piwik\Plugins\InternetData\Columns\ConnectionType;
use Piwik\Plugins\InternetData\RecordBuilders\ConnectionTypes;

/**
 * Visits by how they came: directly, through a VPN, a proxy, Tor or a privacy relay, or from a server.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    /**
     * Visits by connection type. One whose type is not known, such as from before the plugin was there, is Unknown.
     *
     * @param int|string|int[] $idSite
     * @param string|false $segment
     * @return DataTableInterface
     */
    public function getConnectionType($idSite, string $period, string $date, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);
        $table = Archive::createDataTableFromArchive(ConnectionTypes::RECORD, $idSite, $period, $date, $segment);
        $table->filter('AddSegmentByLabel', ['connectionType', '', true]);
        $table->queueFilter('ColumnCallbackAddMetadata', ['label', 'connection']);
        $table->queueFilter('ColumnCallbackReplace', ['label', ConnectionType::class . '::label']);
        $table->queueFilter('ReplaceColumnNames');
        return $table;
    }
}
