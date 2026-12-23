<?php

namespace Piwik\Plugins\InternetData;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;

/**
 * What the API said, in a table of the plugin's own, by a hash of the address. Two requests at once may each add a row
 * for one address: with a unique key they would wait on each other, and bulk tracking, which holds a transaction open,
 * could lose its visits to a deadlock.
 */
class Answers
{
    const TABLE = 'internetdata_answer';

    public static function install(): void
    {
        DbHelper::createTable(self::TABLE, '
            `idanswer` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `address` CHAR(64) NOT NULL,
            `answer` TEXT NOT NULL,
            `expires` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`idanswer`),
            KEY `address` (`address`),
            KEY `expires` (`expires`)');
    }

    public static function uninstall(): void
    {
        Db::query('DROP TABLE IF EXISTS `' . Common::prefixTable(self::TABLE) . '`');
    }

    public static function purge(): void
    {
        Db::deleteAllRows(Common::prefixTable(self::TABLE), 'WHERE expires < ?', 'expires', 10000, [time()]);
    }

    /** @return array|null what was said of an address, until it expires */
    public static function of(string $address): ?array
    {
        $kept = self::rows('WHERE address = ? AND expires > ? ORDER BY idanswer DESC LIMIT 1', [$address, time()]);
        return $kept[0] ?? null;
    }

    /** @return array[] the newest of all, newest first */
    public static function newest(int $count): array
    {
        return self::rows('ORDER BY idanswer DESC LIMIT ' . $count, []);
    }

    public static function add(string $address, array $answer, int $seconds): void
    {
        $sql = 'INSERT INTO `' . Common::prefixTable(self::TABLE) . '` (address, answer, expires) VALUES (?, ?, ?)';
        try {
            Db::query($sql, [$address, json_encode($answer), time() + $seconds]);
        } catch (\Exception $e) {
            // The visit counts for more than what is kept of its lookup.
            Common::printDebug('InternetData: an answer was not kept: ' . $e->getMessage());
        }
    }

    private static function rows(string $where, array $values): array
    {
        try {
            $rows = Db::fetchAll('SELECT answer FROM `' . Common::prefixTable(self::TABLE) . '` ' . $where, $values);
        } catch (\Exception $e) {
            Common::printDebug('InternetData: no kept answers: ' . $e->getMessage());
            return [];
        }
        return array_map(function (array $row): array {
            return (array) json_decode($row['answer'], true);
        }, $rows);
    }
}
