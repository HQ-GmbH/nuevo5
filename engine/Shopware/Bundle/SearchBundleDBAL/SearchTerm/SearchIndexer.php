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
use Nuevo5\Components\Dbal\GroupedResult;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Components\MemoryLimit;
use Shopware_Components_Config;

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
     * Columns of s_categories whose translation has another name
     */
    private const CATEGORY_TRANSLATION_KEYS = ['meta_title' => 'metatitle'];

    private Connection $connection;

    private Shopware_Components_Config $config;

    private TermHelperInterface $termHelper;

    private int $batchSize;

    public function __construct(
        Shopware_Components_Config $config,
        Connection $connection,
        TermHelperInterface $termHelper,
        int $batchSize = 4000
    ) {
        $this->config = $config;
        $this->connection = $connection;
        $this->termHelper = $termHelper;
        $this->batchSize = $batchSize > 0 ? $batchSize : 4000;
    }

    public function validate()
    {
        $strategy = $this->config->get('searchRefreshStrategy', 3);

        // Search index refresh strategy is configured for "live refresh"?
        if ($strategy !== 3) {
            return;
        }

        $interval = (int) $this->config->get('cacheSearch');

        if (empty($interval) || $interval < 360) {
            $interval = 86400;
        }

        $sql = "
            SELECT NOW() AS current, cf.value AS last, (SELECT 1 FROM s_search_index LIMIT 1) AS not_force
            FROM s_core_config_elements ce, s_core_config_values cf
            WHERE ce.name = 'fuzzysearchlastupdate'
            AND cf.element_id = ce.id
            AND cf.shop_id = 1
        ";
        $result = $this->connection->fetchAllAssociative($sql);

        if (empty($result) || !isset($result[0])) {
            $this->buildUnlessRunning();

            return;
        }

        $result = $result[0];

        $last = !empty($result['last']) ? unserialize($result['last'], ['allowed_classes' => false]) : null;

        if (empty($last) || empty($result['not_force']) || strtotime($last) < strtotime($result['current']) - $interval) {
            $this->buildUnlessRunning();
        }
    }

    public function build()
    {
        MemoryLimit::setMinimumMemoryLimit(1024 * 1024 * 512);
        @set_time_limit(0);

        $this->setNextUpdateTimestamp();

        // Truncate search index table (using DELETE to avoid committing database transactions in tests)
        $this->connection->executeStatement('DELETE FROM `s_search_index`');

        // Get a list of all tables and columns in this tables that should be processed by search
        /**
         * Example return:
         * tableID | table      | where  | reference_table       | fieldIDs | fields                    | foreign_key
         * 1       | s_articles | NULL   | NULL                  | 3,4      | name, keywords            | NULL
         * 2       | s_categories | NULL | s_articles_categories | 1,2      | metakeywords, description | categoryID
         */
        $tables = $this->getSearchTables();

        if (!empty($tables)) {
            foreach ($tables as $table) {
                // Set primary key
                $table['elementID'] = empty($table['foreign_key']) && $table['table'] !== 's_articles' ? 'articleID' : 'id';

                if ($table['table'] === 's_articles_attributes') {
                    $table['elementID'] = '(SELECT articleID FROM s_articles_details WHERE id = articledetailsID LIMIT 1)';
                }

                // Build sql query to fetch values from this table
                $sql = 'SELECT ' . $table['elementID'] . ' as id, ' . $table['fields'] . ' FROM ' . $table['table'];

                // If any "where" condition is set, add to query
                if (!empty($table['where'])) {
                    $sql .= ' WHERE ' . $table['where'];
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
                    continue;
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
                            . 'WHERE sk.keyword IN (' . implode(', ', $field_keywords) . ')';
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
        }

        $this->cleanupIndex();

        $this->cleanupKeywords();
    }

    /**
     * nuevo5: every request comes here, so simultaneous ones built the index at the same time and failed with a duplicate
     * key or a deadlock. In a new shop without articles that happened with every page.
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
