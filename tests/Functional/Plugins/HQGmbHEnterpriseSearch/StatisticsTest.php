<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

namespace Shopware\Tests\Functional\Plugins\HQGmbHEnterpriseSearch;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\SchemaTool;
use HQGmbHEnterpriseSearch\AdminApi\Controller\StatisticsController;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\Facet\AjaxSuggestionFacet;
use HQGmbHEnterpriseSearch\Bundle\SearchBundle\SearchTermLogger;
use HQGmbHEnterpriseSearch\Bundle\SearchBundleES\FacetHandler\SuggestionFacetHandler;
use HQGmbHEnterpriseSearch\Components\SchemaUpdate;
use HQGmbHEnterpriseSearch\Components\SettingProviderInterface;
use HQGmbHEnterpriseSearch\Components\StatisticsImport;
use HQGmbHEnterpriseSearch\Models\Repository;
use HQGmbHEnterpriseSearch\Models\Settings;
use HQGmbHEnterpriseSearch\Models\Statistics;
use HQGmbHEnterpriseSearch\Models\SynonymGroups;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shop\ShopWriter;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\FacetResult\RadioFacetResult;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchTermLoggerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Api\Resource\Shop as ShopResource;
use Shopware\Components\Model\ModelManager;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;
use Symfony\Component\HttpFoundation\Request;

/**
 * Search statistics of the bundled search: numbers per shop, update of older installations, terms without results.
 * The plugin is not installed in the test database, so the test creates its tables and drops them again.
 */
class StatisticsTest extends TestCase
{
    use ContainerTrait;

    private const TERM = 'phpunit suchstatistik';

    private const TABLES = [
        's_plugin_hq_enterprise_search_synonyms',
        's_plugin_hq_enterprise_search_synonym_groups',
        's_plugin_hq_enterprise_search_statistics',
        's_plugin_hq_enterprise_search_relevance',
        's_plugin_hq_enterprise_search_settings',
    ];

    private Connection $connection;

    /**
     * Not a constant: the table does not exist while the code is analysed
     */
    private string $table = 's_plugin_hq_enterprise_search_statistics';

    private string $groups = 's_plugin_hq_enterprise_search_synonym_groups';

    private string $synonyms = 's_plugin_hq_enterprise_search_synonyms';

    private bool $ownsTables = false;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();
        PluginAutoloader::register();
        $this->connection = $this->getContainer()->get(Connection::class);
        if ($this->tables() !== []) {
            static::markTestSkipped('The plugin is installed; the test would change its tables.');
        }
        $this->ownsTables = true;
        $shops = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops ORDER BY id LIMIT 2'));
        static::assertCount(2, $shops, 'The test needs two shops.');
        [$this->first, $this->second] = $shops;
    }

    protected function tearDown(): void
    {
        if ($this->ownsTables) {
            foreach (self::TABLES as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
            }
            $this->connection->executeStatement('DELETE FROM s_statistics_search WHERE searchterm LIKE ?', [self::TERM . '%']);
            $this->connection->executeStatement('DELETE FROM s_core_shops WHERE name = ?', [self::TERM]);
        }
        parent::tearDown();
    }

    public function testOldIndexMixesTheShops(): void
    {
        $this->createOldTables();
        $this->search($this->first, self::TERM, 4);
        $this->search($this->second, self::TERM, 0);
        $this->search($this->second, self::TERM, 0);

        // This is the error: three searches of the first shop without results, none of the second shop
        static::assertSame([[$this->first, 3, 0]], $this->rows());
    }

    /**
     * The tables of a new installation refer to the shop with a foreign key.
     */
    public function testDeletedShopTakesItsSearchDataAlong(): void
    {
        $this->update();
        static::assertNotSame([], $this->foreignKeys());
        $tables = ['s_statistics_search' => 'shop_id', $this->table => 'shopId', $this->groups => 'shopId', 's_plugin_hq_enterprise_search_relevance' => 'shopId', 's_plugin_hq_enterprise_search_settings' => 'shopId'];
        $count = fn (string $table, int $shop): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $tables[$table] . ' = ?', [$shop]);

        $delete = [
            'new backend and classic form' => fn (int $id) => $this->getContainer()->get(ShopWriter::class)->delete($id),
            'REST API' => function (int $id): void {
                $resource = $this->getContainer()->get(ShopResource::class);
                $resource->setManager($this->getContainer()->get(ModelManager::class));
                $resource->delete($id);
            },
        ];
        foreach ($delete as $way => $action) {
            $this->connection->insert('s_core_shops', [
                'name' => self::TERM, 'host' => 'n5-search.test', 'hosts' => '', 'active' => 0, 'locale_id' => 1, 'currency_id' => 1, 'category_id' => 3, 'customer_group_id' => 1,
            ]);
            $shop = (int) $this->connection->lastInsertId();
            foreach ([$shop, $this->first] as $id) {
                $this->insert($id, self::TERM . ' ' . $way, 1, 0, '2026-01-01 10:00:00', '2026-05-01 10:00:00');
                $this->log($id, self::TERM . ' ' . $way, 0, 1, '2026-01-01 10:00:00');
                $this->fill($this->groups, ['shopId' => $id, 'groupName' => self::TERM]);
                $this->fill($this->synonyms, ['synonymGroupId' => (int) $this->connection->lastInsertId(), 'name' => self::TERM]);
                $this->fill('s_plugin_hq_enterprise_search_relevance', ['shopId' => $id, 'name' => self::TERM, 'field' => 'name' . $id . $way, 'queryType' => 'match']);
                $this->fill('s_plugin_hq_enterprise_search_settings', ['shopId' => $id]);
            }
            $synonymsBefore = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $this->synonyms);

            $action($shop);

            static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ?', [$shop]), $way);
            foreach (array_keys($tables) as $table) {
                static::assertSame(0, $count($table, $shop), $way . ': ' . $table);
                static::assertGreaterThan(0, $count($table, $this->first), $way . ': ' . $table);
            }
            static::assertSame($synonymsBefore - 1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $this->synonyms), $way);
        }
    }

    public function testEveryShopCountsItsOwnSearches(): void
    {
        $this->update();
        $this->search($this->first, self::TERM, 4);
        $this->search($this->second, self::TERM, 0);
        $this->search($this->second, self::TERM, 0);

        static::assertSame([[$this->first, 1, 4], [$this->second, 2, 0]], $this->rows());
        static::assertSame([[self::TERM, $this->second, 2]], $this->withoutResults(['noResults' => 'true']));
        static::assertSame([], $this->withoutResults(['noResults' => 'true', 'shopId' => (string) $this->first]));
        static::assertSame([[self::TERM, $this->second, 2]], $this->withoutResults(['noResults' => 'true', 'shopId' => (string) $this->second]));
    }

    public function testUpdateSeparatesTheShops(): void
    {
        $this->createOldTables();
        // 10 searches in all, 4 of them in the second shop, 3 before the log begins
        $this->insert($this->first, self::TERM, 10, 0, '2026-01-01 10:00:00', '2026-12-05 10:00:00');
        $this->log($this->first, self::TERM, 7, 3, '2026-12-01 10:00:00');
        $this->log($this->second, self::TERM, 0, 4, '2026-12-05 10:00:00');
        // Only in the log of the second shop: had been left out
        $this->log($this->second, self::TERM . ' neu', 2, 1, '2026-12-06 10:00:00');
        // No longer in the log
        $this->insert($this->second, self::TERM . ' alt', 8, 0, '2025-01-01 10:00:00', '2025-02-01 10:00:00');

        $this->update();
        $expected = [
            [$this->first, 6, 7, '2026-01-01 10:00:00', '2026-12-01 10:00:00'],
            [$this->second, 4, 0, '2026-12-05 10:00:00', '2026-12-05 10:00:00'],
        ];
        static::assertSame($expected, $this->rows(self::TERM, true));
        static::assertSame([[$this->second, 1, 2]], $this->rows(self::TERM . ' neu'));
        static::assertSame([[$this->second, 8, 0]], $this->rows(self::TERM . ' alt'));

        // A second update changes nothing
        $this->update();
        static::assertSame($expected, $this->rows(self::TERM, true));
    }

    public function testUpdateNeverLosesSearches(): void
    {
        $this->createOldTables();
        // The other shop had searched the term more often before the statistics began to count it
        $this->insert($this->first, self::TERM, 3, 1, '2026-12-01 10:00:00', '2026-12-02 10:00:00');
        $this->log($this->first, self::TERM, 1, 2, '2026-12-02 10:00:00');
        $this->log($this->second, self::TERM, 1, 9, '2026-12-01 09:00:00');

        $this->update();
        static::assertSame([[$this->first, 2, 1], [$this->second, 9, 1]], $this->rows());
    }

    /**
     * Tables created or updated with version 1.7.0 had no unique index at all: every search added a row.
     */
    public function testUpdateJoinsTheRowsOfSingleSearches(): void
    {
        $this->createOldTables();
        // Counted for both shops until the index was lost, one of the searches in the second shop
        $this->insert($this->first, self::TERM, 4, 0, '2026-01-01 10:00:00', '2026-12-01 10:00:00');
        $this->log($this->second, self::TERM, 0, 1, '2026-12-01 10:00:00');
        $this->connection->executeStatement('ALTER TABLE ' . $this->table . ' DROP INDEX search_term');
        foreach ([[$this->first, 3], [$this->second, 0], [$this->second, 2], [$this->first, 5]] as [$shop, $hits]) {
            $this->search($shop, self::TERM, $hits);
            $this->log($shop, self::TERM, $hits, 1, '2026-12-20 10:00:00');
        }
        static::assertCount(5, $this->rows());

        $this->update();
        static::assertSame([[$this->first, 5, 5], [$this->second, 3, 2]], $this->rows());
        $this->assertOneRowPerShop();

        $this->update();
        static::assertSame([[$this->first, 5, 5], [$this->second, 3, 2]], $this->rows());
    }

    public function testInterruptedUpdateIsContinued(): void
    {
        $this->createOldTables();
        $this->insert($this->first, self::TERM, 5, 0, '2026-12-01 10:00:00', '2026-12-05 10:00:00');
        $this->log($this->first, self::TERM, 3, 3, '2026-12-01 10:00:00');
        $this->log($this->second, self::TERM, 0, 2, '2026-12-05 10:00:00');
        $this->connection->executeStatement('ALTER TABLE ' . $this->table . ' DROP INDEX search_term, ADD UNIQUE INDEX shop_search_term (shopId, searchTerm), ADD INDEX search_term_separation (searchTerm)');
        // A visitor searches before the update is repeated
        $this->search($this->second, self::TERM, 0);
        $this->log($this->second, self::TERM, 0, 1, '2026-12-06 10:00:00');

        $this->update();
        static::assertSame([[$this->first, 3, 3], [$this->second, 3, 0]], $this->rows());
        $this->assertOneRowPerShop();
    }

    /**
     * Tables created with foreign keys, but without the unique index
     */
    public function testUpdateOfTablesWithForeignKeys(): void
    {
        $this->update();
        $this->connection->executeStatement('ALTER TABLE ' . $this->table . ' ADD INDEX single_shop (shopId), DROP INDEX shop_search_term');
        $foreignKeys = $this->foreignKeys();
        static::assertCount(1, $foreignKeys);
        foreach ([[$this->first, 3], [$this->second, 0], [$this->second, 2]] as [$shop, $hits]) {
            $this->search($shop, self::TERM, $hits);
        }
        static::assertCount(3, $this->rows());

        $this->update();
        static::assertSame([[$this->first, 1, 3], [$this->second, 2, 2]], $this->rows());
        static::assertSame($foreignKeys, $this->foreignKeys());
        $this->assertOneRowPerShop();
        $models = $this->getContainer()->get(ModelManager::class);
        static::assertSame([], (new SchemaTool($models))->getUpdateSchemaSql([$models->getClassMetadata(Statistics::class)]));
    }

    /**
     * The metadata cache (APCu, Redis) does not notice new models of a plugin: in the request that updates the plugin
     * it may still hold those of the version before, which know nothing of the unique index.
     */
    public function testUpdateDoesNotRelyOnCachedModels(): void
    {
        $this->createOldTables();
        $this->insert($this->first, self::TERM, 5, 0, '2026-01-01 10:00:00', '2026-01-02 10:00:00');
        $factory = $this->getContainer()->get(ModelManager::class)->getMetadataFactory();
        $metadata = $factory->getMetadataFor(Statistics::class);
        $former = clone $metadata;
        unset($former->table['uniqueConstraints']);
        $factory->setMetadataFor(Statistics::class, $former);
        try {
            $this->update();
        } finally {
            $factory->setMetadataFor(Statistics::class, $metadata);
        }

        static::assertSame([[$this->first, 5, 0]], $this->rows());
        $this->assertOneRowPerShop();
    }

    public function testInstallationTakesOverTheTermsOfAllShops(): void
    {
        $this->update();
        $this->log($this->first, self::TERM, 4, 2, '2026-12-01 10:00:00');
        $this->log($this->second, self::TERM, 5, 1, '2026-12-02 10:00:00');
        $this->log($this->second, self::TERM, 0, 1, '2026-12-03 10:00:00');
        $import = new StatisticsImport($this->connection);

        $import->addFromLog();
        $expected = [
            [$this->first, 2, 4, '2026-12-01 10:00:00', '2026-12-01 10:00:00'],
            [$this->second, 2, 0, '2026-12-02 10:00:00', '2026-12-03 10:00:00'],
        ];
        static::assertSame($expected, $this->rows(self::TERM, true));

        // Installed again with the data kept
        $import->addFromLog();
        static::assertSame($expected, $this->rows(self::TERM, true));
    }

    public function testOldTablesGetTheTypesOfTheCoreAndKeepAllRows(): void
    {
        $this->createOldTables();
        $deletedShop = 987654;
        $this->insert($deletedShop, self::TERM, 5, 0, '2026-01-01 10:00:00', '2026-01-02 10:00:00');
        // 0 is what the classic module stores without a product stream
        $this->connection->executeStatement('INSERT INTO ' . $this->groups . " (shopId, groupName, active, normalSearchRedirectUrl, normalSearchProductStreamId) VALUES (?, ?, 1, '', 0)", [$deletedShop, self::TERM]);

        $this->update();
        static::assertSame([[$deletedShop, 5, 0]], $this->rows());
        static::assertSame([[self::TERM, $deletedShop, 5]], $this->withoutResults(['noResults' => 'true']));
        $group = $this->connection->fetchAssociative('SELECT shopId, normalSearchProductStreamId AS streamId FROM ' . $this->groups);
        static::assertIsArray($group);
        static::assertSame([$deletedShop, 0], array_map(intval(...), array_values($group)));

        foreach ([[$this->table, 'shopId'], [$this->groups, 'shopId'], [$this->groups, 'normalSearchProductStreamId']] as [$table, $column]) {
            $type = $this->connection->fetchOne('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
            static::assertIsString($type);
            static::assertStringContainsString('unsigned', $type, $table . '.' . $column);
        }
    }

    public function testNegativeNumbersStopTheUpdate(): void
    {
        $this->createOldTables();
        $this->insert(-1, self::TERM, 5, 0, '2026-01-01 10:00:00', '2026-01-02 10:00:00');
        try {
            $this->update();
            static::fail('The update must stop.');
        } catch (RuntimeException $exception) {
            static::assertStringContainsString('shopId', $exception->getMessage());
        }
        static::assertSame([[-1, 5, 0]], $this->rows());
        static::assertContains('search_term', $this->indexes());
    }

    public function testNewTablesAreCompleteAtOnce(): void
    {
        $this->update();
        $models = $this->getContainer()->get(ModelManager::class);
        $classes = array_map($models->getClassMetadata(...), [Statistics::class, SynonymGroups::class]);

        static::assertSame([], (new SchemaTool($models))->getUpdateSchemaSql($classes));
        $this->assertOneRowPerShop();
    }

    public function testSearchesWithoutResultsForCallers(): void
    {
        $this->update();
        $this->insert($this->first, self::TERM . ' a', 3, 0, '2026-01-01 10:00:00', '2026-03-01 10:00:00');
        $this->insert($this->second, self::TERM . ' a', 9, 0, '2026-01-01 10:00:00', '2026-04-01 10:00:00');
        $this->insert($this->first, self::TERM . ' b', 5, 0, '2026-01-01 10:00:00', '2026-05-01 10:00:00');
        $this->insert($this->first, self::TERM . ' c', 7, 2, '2026-01-01 10:00:00', '2026-05-01 10:00:00');
        $repository = $this->getContainer()->get(ModelManager::class)->getRepository(Statistics::class);
        static::assertInstanceOf(Repository::class, $repository);
        $descending = [['property' => 'search.searchesCount', 'direction' => 'desc'], ['property' => 'id; DROP TABLE x', 'direction' => 'ASC']];

        $page = $repository->getSearchesWithoutResults($this->connection, 0, 2, $descending, self::TERM);
        static::assertSame(3, $page->getTotalCount());
        static::assertSame([9, 5], array_map(intval(...), array_column($page->getData(), 'searchesCount')));
        static::assertSame(['searchTerm', 'lastSearchDate', 'searchesCount', 'shop'], array_keys($page->getData()[0]));
        static::assertSame($this->connection->fetchOne('SELECT name FROM s_core_shops WHERE id = ?', [$this->second]), $page->getData()[0]['shop']);

        $next = $repository->getSearchesWithoutResults($this->connection, 2, 2, $descending, self::TERM);
        static::assertSame([3], array_map(intval(...), array_column($next->getData(), 'searchesCount')));

        $shop = $repository->getSearchesWithoutResults($this->connection, 0, null, [['property' => 'search.searchTerm']], self::TERM, [$this->first]);
        static::assertSame([self::TERM . ' a', self::TERM . ' b'], array_column($shop->getData(), 'searchTerm'));

        $period = $repository->getSearchesWithoutResults($this->connection, 0, null, [], self::TERM, [], new DateTimeImmutable('2026-03-15'), new DateTimeImmutable('2026-04-15'));
        static::assertSame(['9'], array_map(strval(...), array_column($period->getData(), 'searchesCount')));
    }

    public function testSuggestionsComeFromTheSameShop(): void
    {
        $this->update();
        foreach ([[$this->first, ' hose'], [$this->second, ' hose'], [$this->second, ' jacke']] as [$shop, $name]) {
            $this->insert($shop, self::TERM . $name, 1, 5, '2026-01-01 10:00:00', '2026-01-01 10:00:00');
        }
        $this->connection->executeStatement('UPDATE ' . $this->table . ' SET avgScore = 1');
        $settings = static::createStub(SettingProviderInterface::class);
        $settings->method('getSetting')->willReturn(new Settings());
        $handler = new SuggestionFacetHandler($settings, $this->getContainer()->get('snippets'));
        $context = static::createStub(ShopContextInterface::class);
        $context->method('getShop')->willReturn($this->shop($this->first));
        $criteria = new Criteria();
        $criteria->addFacet(new AjaxSuggestionFacet(self::TERM));
        $result = new ProductNumberSearchResult([], 0, []);

        $handler->hydrate([], $result, $criteria, $context);
        $facet = $result->getFacets()[0] ?? null;
        static::assertInstanceOf(RadioFacetResult::class, $facet);
        static::assertSame([self::TERM . ' hose'], array_map(static fn ($item) => $item->getLabel(), $facet->getValues()));
    }

    private function assertOneRowPerShop(): void
    {
        $indexes = $this->indexes();
        static::assertContains('shop_search_term', $indexes);
        static::assertSame([], array_intersect(['search_term', 'search_term_separation'], $indexes));
    }

    private function update(): void
    {
        (new SchemaUpdate($this->getContainer()->get(ModelManager::class), $this->connection))->run();
    }

    /**
     * Tables as version 1.7.0 and older had them in Shopware 5
     */
    private function createOldTables(): void
    {
        $this->connection->executeStatement('CREATE TABLE ' . $this->table . ' (
            id INT AUTO_INCREMENT NOT NULL, shopId INT NOT NULL, searchTerm VARCHAR(255) NOT NULL, firstSearchDate DATETIME NOT NULL,
            lastSearchDate DATETIME NOT NULL, searchesCount INT NOT NULL, resultsCount INT NOT NULL, minScore DOUBLE PRECISION NOT NULL,
            avgScore DOUBLE PRECISION NOT NULL, maxScore DOUBLE PRECISION NOT NULL, suggestions INT NOT NULL,
            INDEX old_shop (shopId), UNIQUE INDEX search_term (searchTerm), PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci ENGINE = InnoDB');
        $this->connection->executeStatement('CREATE TABLE ' . $this->groups . ' (
            id INT AUTO_INCREMENT NOT NULL, shopId INT NOT NULL, groupName VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL,
            normalSearchRedirectUrl VARCHAR(255) NOT NULL, normalSearchProductStreamId INT DEFAULT NULL, PRIMARY KEY(id)
        ) DEFAULT CHARACTER SET utf8 COLLATE utf8_unicode_ci ENGINE = InnoDB');
    }

    private function search(int $shopId, string $term, int $hits): void
    {
        $criteria = new Criteria();
        $criteria->addCondition(new SearchTermCondition($term));
        (new SearchTermLogger(static::createStub(SearchTermLoggerInterface::class), $this->connection))
            ->logResult($criteria, new ProductNumberSearchResult([], $hits, []), $this->shop($shopId));
    }

    private function shop(int $id): Shop
    {
        $shop = new Shop();
        $shop->setId($id);

        return $shop;
    }

    /**
     * Inserts a row; every column without a default that is not given gets 0 or an empty text.
     *
     * @param array<string, int|string> $values
     */
    private function fill(string $table, array $values): void
    {
        $columns = $this->connection->fetchAllKeyValue(
            "SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND IS_NULLABLE = 'NO' AND COLUMN_DEFAULT IS NULL AND EXTRA NOT LIKE '%auto_increment%'",
            [$table]
        );
        foreach ($columns as $column => $type) {
            $values[(string) $column] ??= \in_array($type, ['varchar', 'text', 'longtext'], true) ? '' : 0;
        }
        $names = array_map($this->connection->quoteIdentifier(...), array_keys($values));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', array_fill(0, \count($values), '?')) . ')',
            array_values($values)
        );
    }

    private function insert(int $shopId, string $term, int $searches, int $hits, string $firstDate, string $lastDate): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->table . ' (shopId, searchTerm, firstSearchDate, lastSearchDate, searchesCount, resultsCount, minScore, avgScore, maxScore, suggestions)
             VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 0)',
            [$shopId, $term, $firstDate, $lastDate, $searches, $hits]
        );
    }

    private function log(int $shopId, string $term, int $hits, int $times, string $date): void
    {
        for ($count = 0; $count < $times; ++$count) {
            $this->connection->insert('s_statistics_search', ['datum' => $date, 'searchterm' => $term, 'results' => $hits, 'shop_id' => $shopId]);
        }
    }

    /**
     * @return list<array<int, int|string>> shop, searches, hits and, if wanted, first and latest search
     */
    private function rows(string $term = self::TERM, bool $dates = false): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative('SELECT * FROM ' . $this->table . ' WHERE searchTerm = ? ORDER BY shopId', [$term]) as $row) {
            $numbers = [(int) $row['shopId'], (int) $row['searchesCount'], (int) $row['resultsCount']];
            $rows[] = $dates ? [...$numbers, (string) $row['firstSearchDate'], (string) $row['lastSearchDate']] : $numbers;
        }

        return $rows;
    }

    /**
     * @param array<string, string> $filter
     *
     * @return list<array{0: mixed, 1: mixed, 2: mixed}> term, shop and searches as the list of the Admin API answers them
     */
    private function withoutResults(array $filter): array
    {
        $request = Request::create('/x', 'GET', ['q' => self::TERM, 'sort' => 'shopName', 'filter' => $filter]);
        $answer = (new StatisticsController($this->connection))->list($request, new AdminApiContext(null, null, $this->getContainer()->get('acl')));
        static::assertSame(\count($answer['data']), $answer['meta']['total']);

        return array_map(static fn (array $row): array => [$row['searchTerm'], $row['shopId'], $row['searchesCount']], $answer['data']);
    }

    /**
     * @return list<string>
     */
    private function foreignKeys(): array
    {
        $names = $this->connection->fetchFirstColumn('SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$this->table]);

        return array_map(strval(...), $names);
    }

    /**
     * @return list<string>
     */
    private function indexes(): array
    {
        $names = $this->connection->fetchFirstColumn('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME', [$this->table]);

        return array_map(strval(...), $names);
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        $names = $this->connection->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 's\\_plugin\\_hq\\_enterprise\\_search\\_%'");

        return array_map(strval(...), $names);
    }
}
