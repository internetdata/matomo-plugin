<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Plugins\InternetData\Columns\ConnectionType;
use Piwik\Plugins\Live\VisitorDetailsAbstract;

/** The connection type of each visit in the visits log, the visitor profile and Live's API. */
class VisitorDetails extends VisitorDetailsAbstract
{
    public function extendVisitorDetails(&$visitor)
    {
        $connection = $this->details['internetdata_connection'] ?? null;
        $visitor['connectionType'] = $connection;
        $visitor['connectionTypeName'] = $connection === null ? null : ConnectionType::label($connection);
    }

    public function renderVisitorDetails($visitInfo)
    {
        if (empty($visitInfo['connectionType']) || $visitInfo['connectionType'] === 'direct') {
            return [];
        }
        $line = Piwik::translate('InternetData_ConnectionType') . ': ' . $visitInfo['connectionTypeName'];
        return [[45, '<br/>' . Common::sanitizeInputValue($line)]];
    }
}
