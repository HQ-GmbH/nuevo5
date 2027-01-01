<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundleDBAL\SearchTerm;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\Components\Dbal\GroupedResult;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Http\AfterResponse;
use Nuevo5\Components\Search\SearchIndexChanges;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Components\MemoryLimit;
use Shopware_Components_Config;
use Throwable;

class SearchIndexer implements SearchIndexerInterface
{
    /**
     * Percent of matches to delete search index keywords
     */
    public const INDEX_DELETE_THRESHOLD = 0.9;

    /**
     * Up to this number of matches a keyword always stays: in a small shop it belongs to all articles without being
     * a filler word, and with a single article nothing would be found
     */
    public const INDEX_DELETE_MINIMUM = 50;

    /**
     * Also held by the run of the new backend that builds the index
     */
    private const LOCK = 'nuevo5_search_index';

    /**
     * How long a rebuild waits for another one
     */
    private const LOCK_SECONDS = 600;

    private const STRATEGY_LIVE = 3;

    /**
     * With more articles no visitor waits for the daily rebuild if it can be done elsewhere
     */
    private const LARGE = 1000;

    /**
     * Time a search may spend on changed articles; the rest follows with the next one or in the background
     */
    private const SEARCH_SECONDS = 0.2;

    /**
     * One page searches several times, e.g. for the filters: with a long backlog only the first one works on it
     */
    private const PAUSE_SECONDS = 5.0;

    private const CHANGES_PER_STEP = 100;

    /**
     * If no background worker has started for this long, there is none
     */
    private const WORKER_SECONDS = 600;

    /**
     * An interrupted rebuild is repeated after this time, also the first one after the update to this version
     */
    private const RETRY_SECONDS = 600;

    /**
     * Columns of s_categories whose translation has another name
     */
    private const CATEGORY_TRANSLATION_KEYS = ['meta_title' => 'metatitle'];

    private Connection $connection;

    private Shopware_Components_Config $config;

    private TermHelperInterface $termHelper;

    private int $batchSize;

    private bool $isScheduled = false;

    private float $pausedUntil = 0.0;

    public function __construct(
        Shopware_Components_Config $config,
        Connection $connection,
        TermHelperInterface $termHelper,
        int $batchSize = 4000,
        private readonly ?SearchIndexChanges $changes = null,
        private readonly ?AfterResponse $afterResponse = null,
        private readonly ?LoggerInterface $logger = null
    ) {
        $this->config = $config;
        $this->connection = $connection;
        $this->termHelper = $termHelper;
        $this->batchSize = $batchSize > 0 ? $batchSize : 4000;
    }

    /**
     * nuevo5: called before every search. Changed articles are read again at once; a whole rebuild only happens here if
     * nothing could be found otherwise, the shop is small or there is nobody else to do it.
     */
    public function validate()
    {
        if (!$this->isLive()) {
            return;
        }

        $state = $this->state();
        if (!$state['filled']) {
            if ($state['hasArticles']) {
                $this->buildUnlessRunning();
            }

            return;
        }

        if ($state['changed'] && microtime(true) > $this->pausedUntil) {
            $end = microtime(true) + self::SEARCH_SECONDS;
            try {
                $this->refreshChanges(self::SEARCH_SECONDS);
                if (microtime(true) > $end) {
                    $this->pausedUntil = microtime(true) + self::PAUSE_SECONDS;
                }
            } catch (Throwable $exception) {
                // The search still finds everything else
                $this->logger?->error('Search index: changed articles could not be read.', ['exception' => $exception]);
                $this->pausedUntil = microtime(true) + self::PAUSE_SECONDS;
            }
        }

        if ($state['due']) {
            $this->renew();
        }
    }

    /**
     * Whether the index follows the changes by itself (basic setting "searchRefreshStrategy").
     */
    public function isLive(): bool
    {
        return (int) $this->config->get('searchRefreshStrategy', self::STRATEGY_LIVE) === self::STRATEGY_LIVE;
    }

    /**
     * Whether the whole index has to be built again.
     */
    public function isDue(): bool
    {
        $state = $this->state();

        return $state['hasArticles'] && ($state['due'] || !$state['filled']);
    }

    public function hasChanges(): bool
    {
        return $this->state()['changed'];
    }

    /**
     * @return bool false if there was nothing to do or another process is at work
     */
    public function buildIfDue(): bool
    {
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            return false;
        }
        try {
            if (!$this->isDue()) {
                return false;
            }
            $this->build();

            return true;
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * Reads the changed articles, variants, manufacturers and categories again for about the given time, at least one
     * step. Filler words stay out as after the last rebuild.
     *
     * @return int changes worked on
     */
    public function refreshChanges(float $seconds): int
    {
        if ($this->changes === null || !ShopLock::acquire($this->connection, self::LOCK)) {
            return 0;
        }
        $count = 0;
        $end = microtime(true) + $seconds;
        try {
            // Asked again with the lock: a rebuild may have been interrupted
            if (!$this->state()['changed']) {
                return 0;
            }
            $tables = $this->getSearchTables();
            do {
                $next = $this->changes->next(self::CHANGES_PER_STEP);
                if ($next['notes'] === []) {
                    break;
                }
                $this->connection->beginTransaction();
                try {
                    $this->refreshElements($tables, $next['elements']);
                    $this->changes->forget($next['notes']);
                    $this->connection->commit();
                } catch (Throwable $exception) {
                    $this->connection->rollBack();
                    throw $exception;
                }
                $count += \count($next['notes']);
            } while (microtime(true) < $end);
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }

        return $count;
    }

    public function build()
    {
        MemoryLimit::setMinimumMemoryLimit(1024 * 1024 * 512);
        @set_time_limit(0);

        // The same connection may hold the lock already, e.g. in a background run
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw new RuntimeException('Another process is building the search index.');
        }
        try {
            $this->buildAll();
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * In one transaction: until it ends, the searches of visitors find what the former index contains, also if the rebuild
     * is interrupted.
     */
    private function buildAll(): void
    {
        // Before the transaction: otherwise the basic settings could not be saved meanwhile
        $this->setNextUpdateTimestamp();
        // Without this note an interrupted rebuild is repeated, see state()
        $this->connection->executeStatement('DELETE FROM s_nuevo5_search_filler_words WHERE field_id = 0');
        // Changes saved until now are part of the rebuild
        $notes = $this->changes?->notes() ?? [];

        $this->connection->beginTransaction();
        try {
            $this->replaceIndex();
            $this->changes?->forget($notes);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    private function replaceIndex(): void
    {
        $this->connection->executeStatement('DELETE FROM s_nuevo5_search_filler_words');

        // DELETE, because TRUNCATE would end the transaction
        $this->connection->executeStatement('DELETE FROM `s_search_index`');

        // Get a list of all tables and columns in this tables that should be processed by search
        /**
         * Example return:
         * tableID | table      | where  | reference_table       | fieldIDs | fields                    | foreign_key
         * 1       | s_articles | NULL   | NULL                  | 3,4      | name, keywords            | NULL
         * 2       | s_categories | NULL | s_articles_categories | 1,2      | metakeywords, description | categoryID
         */
        $tables = $this->getSearchTables();

        foreach ($tables as $table) {
            $this->indexTable($table);
        }

        $this->cleanupIndex();

        $this->cleanupKeywords();

        $this->connection->insert('s_nuevo5_search_filler_words', ['field_id' => 0, 'keyword' => '']);
    }

    /**
     * The daily rebuild: in large shops the background worker does it, else it follows after the answer was sent.
     */
    private function renew(): void
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_articles LIMIT 1 OFFSET ' . self::LARGE) !== false) {
            if ($this->hasWorker()) {
                return;
            }
            if ($this->afterResponse?->isPossible()) {
                if (!$this->isScheduled) {
                    $this->isScheduled = true;
                    $this->afterResponse->run('Rebuilding the search index', fn (): bool => $this->buildIfDue());
                }

                return;
            }
        }
        $this->buildIfDue();
    }

    /**
     * Whether the cron job or the console worker continues the runs in the background ({@see BackgroundRuns}).
     */
    private function hasWorker(): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ' . BackgroundRuns::WORKER_TABLE . ' WHERE started_at > ? LIMIT 1',
            [date('Y-m-d H:i:s', time() - self::WORKER_SECONDS)]
        ) !== false;
    }

    /**
     * "changed" only if the filler words of the last rebuild are known: with one of them, only the articles read since
     * would be found.
     *
     * @return array{filled: bool, hasArticles: bool, changed: bool, due: bool}
     */
    private function state(): array
    {
        $row = $this->connection->fetchAssociative("
            SELECT NOW() AS now,
                (SELECT v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id
                    WHERE e.name = 'fuzzysearchlastupdate' AND v.shop_id = 1 LIMIT 1) AS last,
                (SELECT 1 FROM s_search_index LIMIT 1) AS filled,
                (SELECT 1 FROM s_articles LIMIT 1) AS articles,
                (SELECT 1 FROM s_nuevo5_search_filler_words WHERE field_id = 0) AS complete,
                (SELECT 1 FROM s_nuevo5_search_index_changes LIMIT 1) AS changed
        ") ?: [];

        $interval = (int) $this->config->get('cacheSearch');
        if ($interval < 360) {
            $interval = 86400;
        }
        $last = !empty($row['last']) ? unserialize($row['last'], ['allowed_classes' => false]) : null;
        $age = \is_string($last) && $last !== '' ? strtotime((string) $row['now']) - (int) strtotime($last) : null;
        $isComplete = !empty($row['complete']);

        return [
            'filled' => !empty($row['filled']),
            'hasArticles' => !empty($row['articles']),
            'changed' => $isComplete && !empty($row['changed']),
            'due' => $age === null || $age > $interval || (!$isComplete && $age > self::RETRY_SECONDS),
        ];
    }

    /**
     * @param array<array<string, mixed>> $tables
     * @param array<string, list<int>>    $elements ids by kind, {@see SearchIndexChanges}
     */
    private function refreshElements(array $tables, array $elements): void
    {
        $variants = $elements[SearchIndexChanges::VARIANT] ?? [];
        if ($variants !== []) {
            // The free text fields of the variants count for the article
            $elements[SearchIndexChanges::ARTICLE] = array_values(array_unique([
                ...$elements[SearchIndexChanges::ARTICLE] ?? [],
                ...array_map(intval(...), $this->connection->fetchFirstColumn(
                    'SELECT DISTINCT articleID FROM s_articles_details WHERE id IN (?)',
                    [$variants],
                    [ArrayParameterType::INTEGER]
                )),
            ]));
        }

        foreach ($tables as $table) {
            $ids = $elements[self::recordsOf($table)] ?? [];
            if ($ids === []) {
                continue;
            }
            $this->connection->executeStatement(
                'DELETE FROM s_search_index WHERE elementID IN (?) AND fieldID IN (?)',
                [$ids, explode(', ', $table['fieldIDs'])],
                [ArrayParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            $this->indexTable($table, $ids);
        }
    }

    /**
     * Kind of the records the entries of a table belong to; empty for a table of a plugin that is assigned in another
     * way, whose changes the next rebuild reads.
     *
     * @param array<string, mixed> $table
     */
    private static function recordsOf(array $table): string
    {
        return empty($table['foreign_key']) ? SearchIndexChanges::ARTICLE : match ($table['table']) {
            's_articles_details' => SearchIndexChanges::VARIANT,
            's_articles_supplier' => SearchIndexChanges::MANUFACTURER,
            's_categories' => SearchIndexChanges::CATEGORY,
            default => '',
        };
    }

    /**
     * Writes the words of a table to the index.
     *
     * @param array<string, mixed> $table
     * @param list<int>|null       $ids   only these records, {@see self::recordsOf()}; null: all
     */
    private function indexTable(array $table, ?array $ids = null): void
    {
        // Set primary key
        $table['elementID'] = empty($table['foreign_key']) && $table['table'] !== 's_articles' ? 'articleID' : 'id';

        if ($table['table'] === 's_articles_attributes') {
            $table['elementID'] = '(SELECT articleID FROM s_articles_details WHERE id = articledetailsID LIMIT 1)';
        }

        // Build sql query to fetch values from this table
        $sql = 'SELECT ' . $table['elementID'] . ' as id, ' . $table['fields'] . ' FROM ' . $table['table'];

        // If any "where" condition is set, add to query
        if (!empty($table['where'])) {
            $sql .= ' WHERE (' . $table['where'] . ')';
        }
        if ($ids !== null) {
            $column = $table['elementID'];
            $list = implode(', ', $ids);
            if ($table['table'] === 's_articles_attributes') {
                // Not with the subquery above, which would be run for every row of the table
                $column = 'articledetailsID';
                $list = 'SELECT id FROM s_articles_details WHERE articleID IN (' . $list . ')';
            }
            $sql .= (empty($table['where']) ? ' WHERE ' : ' AND ') . $column . ' IN (' . $list . ')';
        }

        // Get all fields & values from current table
        $getTableKeywords = $this->connection->fetchAllAssociative($sql);

        if ($table['table'] === 's_categories') {
            $getTableKeywords = $this->mapCategoryKeywords($getTableKeywords);
        }

        // nuevo5: rows without an article, e.g. free text fields of deleted variants. As the last row they kept the
        // keywords collected before from being written.
        $getTableKeywords = array_values(array_filter($getTableKeywords, static fn (array $row): bool => $row['id'] !== null));

        // If no result, return
        if (empty($getTableKeywords)) {
            return;
        }

        // Build array from columns fieldIDs, fields and do_not_split
        $fieldIds = explode(', ', $table['fieldIDs']);
        $fieldNames = explode(', ', $table['fields']);
        $doNotSplits = explode(', ', $table['doNotSplit']);
        $fields = [];
        foreach ($fieldIds as $key => $fieldId) {
            $fields[$fieldId] = ['fieldName' => $fieldNames[$key], 'doNotSplit' => $doNotSplits[$key]];
        }

        $keywords = [];
        $sqlIndex = [];

        // Go through every row of result
        foreach ($getTableKeywords as $currentRow => $row) {
            // Go through every column of result
            foreach ($fields as $fieldID => $field) {
                if ((string) $row[$field['fieldName']] === '') {
                    // nuevo5: without splitting, an empty column would become an empty keyword of the article
                    continue;
                }

                $field_keywords = [$row[$field['fieldName']]];

                if (!(bool) $field['doNotSplit']) {
                    // Split string from column into keywords
                    $field_keywords = $this->termHelper->splitTerm($row[$field['fieldName']]);
                }

                if (empty($field_keywords)) {
                    continue;
                }

                foreach ($field_keywords as &$keyword) {
                    $keyword = $this->connection->quote($keyword);
                    $keywords[] = $keyword;
                }
                unset($keyword);

                // SQL-queries to fill s_search_index
                $sqlIndex[] = 'SELECT sk.id as keywordID, ' . $row['id'] . ' as elementID, ' . $fieldID . ' as fieldID '
                    . 'FROM s_search_keywords sk '
                    . 'WHERE sk.keyword IN (' . implode(', ', $field_keywords) . ')'
                    // A rebuild removes the filler words at the end
                    . ($ids !== null ? ' AND NOT EXISTS (SELECT 1 FROM s_nuevo5_search_filler_words fw WHERE fw.field_id = ' . (int) $fieldID . ' AND fw.keyword = sk.keyword)' : '');
            }

            // If no new keywords were found, proceed with next table
            if (empty($keywords)) {
                continue;
            }

            // If last row or more than 5000 keywords fetched, write results to index
            if ($currentRow == \count($getTableKeywords) - 1 || \count($keywords) > $this->batchSize) {
                $keywords = array_unique($keywords); // Remove duplicates
                $sql_keywords = 'INSERT IGNORE INTO `s_search_keywords` (`keyword`) VALUES';
                $sql_keywords .= ' (' . implode('), (', $keywords) . ')';

                // Insert Keywords
                $this->connection->executeStatement($sql_keywords);

                $keywords = [];

                // Update index
                $sqlIndex = implode("\n\nUNION ALL\n\n", $sqlIndex);
                $sqlIndex = "INSERT IGNORE INTO s_search_index (keywordID, elementID, fieldID)\n\n" . $sqlIndex;

                $this->connection->executeStatement($sqlIndex);
                $sqlIndex = [];
            }
        }
    }

    /**
     * nuevo5: every search comes here, so simultaneous ones built the index at the same time and failed with a duplicate
     * key or a deadlock.
     */
    private function buildUnlessRunning(): void
    {
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            return;
        }
        try {
            $this->build();
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * Updates the last update timestamp in the database
     */
    private function setNextUpdateTimestamp(): void
    {
        $sql = '
            SET @parent = (SELECT id FROM s_core_config_elements WHERE name = \'fuzzysearchlastupdate\');
            DELETE FROM `s_core_config_values` WHERE element_id = @parent;
            INSERT INTO `s_core_config_values` (`element_id`, `shop_id`, `value`) VALUES
            (@parent, 1, CONCAT(\'s:\', LENGTH(NOW()), \':"\', NOW(), \'";\'));
        ';
        $this->connection->executeStatement($sql);
    }

    /**
     * @throws DBALException
     */
    private function cleanupIndex(): void
    {
        $tables = $this->getSearchTables();
        $qb = $this->connection->createQueryBuilder();
        $qb
            ->select('si.keywordID', 'si.fieldID', 'sk.keyword')
            ->addSelect('(SELECT tableId FROM s_search_fields WHERE s_search_fields.id = si.fieldID) AS tableId')
            ->addSelect('COUNT(*) AS count_self')
            ->from('s_search_index', 'si')
            ->innerJoin('si', 's_search_keywords', 'sk', 'si.keywordID=sk.id')
            ->groupBy('si.keywordID')
            ->addGroupBy('si.fieldID')
            ->setParameter('threshold', static::INDEX_DELETE_THRESHOLD)
            ->setParameter('minimum', static::INDEX_DELETE_MINIMUM);

        $selected = []; // To avoid identical selects
        foreach ($tables as $table) {
            if (!empty($table['foreign_key'])) {
                $qb->leftJoin(
                    'si',
                    $table['reference_table'] ?: 's_articles',
                    't' . $table['tableID'],
                    sprintf(
                        'si.elementID = t%d.%s AND si.fieldID IN (:fieldIDs%1$d)',
                        $table['tableID'],
                        $table['foreign_key']
                    )
                );
                $qb->setParameter('fieldIDs' . $table['tableID'], $table['fieldIDs']);
            }

            if (!\in_array($table['reference_table'] ?: $table['table'], $selected)) {
                $qb->addSelect(
                    sprintf(
                        '(SELECT GREATEST(COUNT(*) * :threshold, :minimum) FROM %s) AS cnt_%1$s',
                        $selected[] = ($table['reference_table'] ?: $table['table'])
                    )
                );
            }

            $qb->orHaving(
                sprintf(
                    'tableId = %d AND count_self > cnt_%s',
                    $table['tableID'],
                    $table['reference_table'] ?: $table['table']
                )
            );
        }

        // For any reason, $qb->execute()->fetchAll() misses some results (compare result with $collectToDelete).
        // As a workaround, sql is fetched and enriched with parameters for now.
        // Second issue is that Doctrine doesn't support STRAIGHT_JOIN until now.

        // Get mapped sql:
        $mappedSql = str_replace(
            array_map(
                function ($param) {
                    return ':' . $param;
                },
                array_keys($qb->getParameters())
            ),
            array_values($qb->getParameters()),
            // Replace SELECT by SELECT STRAIGHT JOIN
            substr_replace($qb->getSQL(), 'SELECT STRAIGHT_JOIN', 0, 6)
        );

        $collectToDelete = $this->connection->fetchAllAssociative($mappedSql);
        foreach ($collectToDelete as $delete) {
            $sql = '
                DELETE FROM s_search_index
                WHERE keywordID=? AND fieldID=?
            ';
            $this->connection->executeStatement($sql, [$delete['keywordID'], $delete['fieldID']]);
            $this->connection->executeStatement(
                'INSERT IGNORE INTO s_nuevo5_search_filler_words (field_id, keyword) VALUES (?, ?)',
                [$delete['fieldID'], $delete['keyword']]
            );
        }
    }

    /**
     * Cleanups search keywords in the database.
     */
    private function cleanupKeywords(): void
    {
        $sql = '
            DELETE sk FROM `s_search_keywords` sk
            LEFT JOIN s_search_index si
            ON sk.id=si.keywordID
            WHERE si.keywordID IS NULL
        ';
        $this->connection->executeStatement($sql);
    }

    /**
     * Get all tables and columns that might be involved in this search request as an array
     */
    private function getSearchTables(): array
    {
        return $this->connection->fetchAllAssociative("
            SELECT STRAIGHT_JOIN
                st.id AS tableID,
                st.table,
                st.where,
                st.referenz_table as reference_table,
                st.foreign_key,
                GROUP_CONCAT(sf.id SEPARATOR ', ') AS fieldIDs,
                GROUP_CONCAT(sf.field SEPARATOR ', ') AS `fields`,
                GROUP_CONCAT(sf.do_not_split SEPARATOR ', ') AS `doNotSplit`
            FROM s_search_fields sf FORCE INDEX (tableID)
                INNER JOIN s_search_tables st
                    ON st.id = sf.tableID
                    AND sf.relevance != 0
            GROUP BY sf.tableID
       ");
    }

    /**
     * Adds a row with the translated values for every translation of a category
     *
     * @param list<array<string, mixed>> $keywords
     *
     * @return list<array<string, mixed>>
     */
    private function mapCategoryKeywords(array $keywords): array
    {
        $ids = array_column($keywords, 'id');

        $translations = GroupedResult::fetchAllColumnGrouped($this->connection->createQueryBuilder()
            ->select('objectkey', 'objectdata')
            ->from('s_core_translations')
            ->where('objectkey IN (:ids)')
            ->andWhere('objecttype = :type')
            ->setParameter('type', 'category')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->executeQuery());

        $mapping = [];
        foreach ($keywords as $keyword) {
            $mapping[] = $keyword;
            $id = $keyword['id'];

            if (!isset($translations[$id])) {
                continue;
            }

            // nuevo5: every translated column counts, only the last one of the table did. Without a translation the column is
            // empty here, its original value is in the row above.
            foreach ($translations[$id] as $translation) {
                $translation = unserialize((string) $translation, ['allowed_classes' => false]);
                if (!\is_array($translation)) {
                    continue;
                }
                $row = ['id' => $id];
                foreach (array_keys($keyword) as $column) {
                    if ($column !== 'id') {
                        $value = $translation[self::CATEGORY_TRANSLATION_KEYS[$column] ?? $column] ?? null;
                        $row[$column] = \is_scalar($value) ? (string) $value : '';
                    }
                }
                $mapping[] = $row;
            }
        }

        return $mapping;
    }
}
