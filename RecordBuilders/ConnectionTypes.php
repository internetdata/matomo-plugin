<?php

namespace Piwik\Plugins\InternetData\RecordBuilders;

use Piwik\ArchiveProcessor;
use Piwik\ArchiveProcessor\Record;
use Piwik\ArchiveProcessor\RecordBuilder;
use Piwik\DataTable;
use Piwik\Metrics;

class ConnectionTypes extends RecordBuilder
{
    const RECORD = 'InternetData_connectionType';

    public function getRecordMetadata(ArchiveProcessor $archiveProcessor): array
    {
        return [Record::make(Record::TYPE_BLOB, self::RECORD)];
    }

    protected function aggregate(ArchiveProcessor $archiveProcessor): array
    {
        $table = new DataTable();
        $query = $archiveProcessor->getLogAggregator()
            ->queryVisitsByDimension(['label' => 'log_visit.internetdata_connection']);
        while ($row = $query->fetch()) {
            $columns = [];
            foreach ([
                Metrics::INDEX_NB_UNIQ_VISITORS, Metrics::INDEX_NB_VISITS, Metrics::INDEX_NB_ACTIONS,
                Metrics::INDEX_NB_USERS, Metrics::INDEX_MAX_ACTIONS, Metrics::INDEX_SUM_VISIT_LENGTH,
                Metrics::INDEX_BOUNCE_COUNT, Metrics::INDEX_NB_VISITS_CONVERTED,
            ] as $metric) {
                $columns[$metric] = $row[$metric];
            }
            $table->sumRowWithLabel($row['label'] ?? '', $columns);
        }
        return [self::RECORD => $table];
    }
}
