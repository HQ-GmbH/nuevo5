<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace HQGmbHEnterpriseSearch\Components;

use Doctrine\DBAL\Connection;

/**
 * Fills the search statistics from the search log of the shop (s_statistics_search), which knows the shop of every
 * search. The log only reaches back 30 days if the cron job for cleaning up is active.
 */
final class StatisticsImport
{
    public const TABLE = 's_plugin_hq_enterprise_search_statistics';

    /**
     * Dates and hits come from the log: its last search of a term in a shop is the latest one. The number of searches
     * never gets smaller, because the statistics may be older than the log. The tables are not compared with each
     * other, as their collations may differ.
     */
    private const FROM_LOG = 'INSERT INTO `s_plugin_hq_enterprise_search_statistics`
            (`shopId`, `searchTerm`, `firstSearchDate`, `lastSearchDate`, `searchesCount`, `resultsCount`, `minScore`, `avgScore`, `maxScore`, `suggestions`)
        SELECT source.shopId, source.term, source.firstDate, source.lastDate, source.searches, source.hits, 0, 0, 0, 0
        FROM (
            SELECT shop.id AS shopId, latest.searchterm AS term, terms.firstDate, terms.lastDate, terms.searches, latest.results AS hits
            FROM (
                SELECT shop_id, searchterm, MIN(datum) AS firstDate, MAX(datum) AS lastDate, COUNT(*) AS searches, MAX(id) AS latestId
                FROM s_statistics_search
                WHERE shop_id IS NOT NULL
                GROUP BY shop_id, searchterm
            ) terms
            INNER JOIN s_statistics_search latest ON latest.id = terms.latestId
            INNER JOIN s_core_shops shop ON shop.id = terms.shop_id
        ) source
        ON DUPLICATE KEY UPDATE
            `firstSearchDate` = LEAST(`firstSearchDate`, source.firstDate),
            `lastSearchDate` = source.lastDate,
            `searchesCount` = GREATEST(`searchesCount`, source.searches),
            `resultsCount` = source.hits';

    /**
     * Joins the rows of a shop with the same term in the oldest one; the latest one knows the latest search.
     */
    private const JOIN_ROWS = 'UPDATE `s_plugin_hq_enterprise_search_statistics` kept
        INNER JOIN (
            SELECT MIN(id) AS keptId, MAX(id) AS latestId, SUM(searchesCount) AS searches, MIN(firstSearchDate) AS firstDate, MAX(lastSearchDate) AS lastDate
            FROM `s_plugin_hq_enterprise_search_statistics`
            GROUP BY shopId, searchTerm
            HAVING COUNT(*) > 1
        ) same ON same.keptId = kept.id
        INNER JOIN `s_plugin_hq_enterprise_search_statistics` latest ON latest.id = same.latestId
        SET kept.searchesCount = same.searches, kept.firstSearchDate = same.firstDate, kept.lastSearchDate = same.lastDate,
            kept.resultsCount = latest.resultsCount, kept.minScore = latest.minScore, kept.avgScore = latest.avgScore,
            kept.maxScore = latest.maxScore, kept.suggestions = latest.suggestions';

    private const REMOVE_JOINED_ROWS = 'DELETE spare FROM `s_plugin_hq_enterprise_search_statistics` spare
        INNER JOIN (
            SELECT MIN(id) AS keptId, shopId, searchTerm
            FROM `s_plugin_hq_enterprise_search_statistics`
            GROUP BY shopId, searchTerm
            HAVING COUNT(*) > 1
        ) same ON same.shopId = spare.shopId AND same.searchTerm = spare.searchTerm
        WHERE spare.id > same.keptId';

    /**
     * Oldest row and searches of every term before the log is added
     */
    private const REMEMBER_SUMS = 'INSERT INTO hq_enterprise_search_sums (firstId, searches)
        SELECT MIN(id), SUM(searchesCount) FROM `s_plugin_hq_enterprise_search_statistics` GROUP BY searchTerm';

    /**
     * What the log has added to the shops was counted in the oldest row of the term until now. The sum of the term
     * stays as it was.
     */
    private const TAKE_OFF_ADDED = 'UPDATE `s_plugin_hq_enterprise_search_statistics` mixed
        INNER JOIN hq_enterprise_search_sums earlier ON earlier.firstId = mixed.id
        INNER JOIN (
            SELECT MIN(id) AS firstId, SUM(searchesCount) AS searches
            FROM `s_plugin_hq_enterprise_search_statistics`
            GROUP BY searchTerm
        ) current ON current.firstId = mixed.id
        SET mixed.searchesCount = GREATEST(1, mixed.searchesCount + earlier.searches - current.searches)
        WHERE current.searches > earlier.searches';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Adds what the statistics do not know yet; can be repeated.
     */
    public function addFromLog(): void
    {
        $this->connection->executeStatement(self::FROM_LOG);
    }

    /**
     * One row per shop and term if there are several, needed before the unique index is created.
     */
    public function joinRows(): void
    {
        $this->connection->transactional(function (): void {
            $this->connection->executeStatement(self::JOIN_ROWS);
            $this->connection->executeStatement(self::REMOVE_JOINED_ROWS);
        });
    }

    /**
     * Separates rows that count the searches of all shops, with the unique index of shop and term in place. Searches
     * the log no longer knows stay with the shop that has the row, so the sum of a term never gets smaller. Only once
     * per table: later, searches in the log that are missing here were not counted in another shop.
     */
    public function separateShops(): void
    {
        // Changes of tables, even of temporary ones, do not belong into the transaction
        $this->connection->executeStatement('DROP TEMPORARY TABLE IF EXISTS hq_enterprise_search_sums');
        $this->connection->executeStatement('CREATE TEMPORARY TABLE hq_enterprise_search_sums (firstId INT NOT NULL PRIMARY KEY, searches BIGINT NOT NULL)');
        try {
            $this->connection->transactional(function (): void {
                $this->connection->executeStatement(self::REMEMBER_SUMS);
                $this->addFromLog();
                $this->connection->executeStatement(self::TAKE_OFF_ADDED);
                // At least the searches of the shop itself, if the other shops had searched the term before it was counted here
                $this->addFromLog();
            });
        } finally {
            $this->connection->executeStatement('DROP TEMPORARY TABLE IF EXISTS hq_enterprise_search_sums');
        }
    }
}
