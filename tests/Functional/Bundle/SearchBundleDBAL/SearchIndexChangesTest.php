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

namespace Shopware\Tests\Functional\Bundle\SearchBundleDBAL;

use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\SearchSettings\SearchIndexUpkeep;
use Nuevo5\Components\Search\SearchIndexChanges;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\AttributeBundle\Service\DataPersister;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexer;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\TermHelperInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Models\Article\Supplier;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\PluginSdk\ChangeListenerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Translation;

/**
 * With the setting "at once" the search in the database follows every change, without building the whole index again.
 */
class SearchIndexChangesTest extends TestCase
{
    use ChangeListenerTrait;
    use DatabaseTransactionBehaviour;

    private SearchIndexer $indexer;

    protected function setUp(): void
    {
        parent::setUp();
        $indexer = Shopware()->Container()->get('shopware_searchdbal.search_indexer');
        static::assertInstanceOf(SearchIndexer::class, $indexer);
        $this->indexer = $indexer;
        $this->strategy(3);
        $this->sql('DELETE FROM s_nuevo5_search_index_changes');
        $this->indexer->build();
        $this->listen();
    }

    protected function tearDown(): void
    {
        $this->strategy(3);
    }

    public function testArticlesAreFoundAsTheyAreSaved(): void
    {
        $built = $this->lastBuild();
        static::assertSame([], $this->search('n5quokka'));
        $id = $this->article('N5quokka tent', 'N5-QUOKKA-1');
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5quokka'));
        static::assertSame(['N5-QUOKKA-1'], $this->search('N5-QUOKKA-1'));

        $this->articles()->update($id, ['name' => 'N5wombat tent', 'keywords' => 'n5numbat']);
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5wombat'));
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5numbat'));
        static::assertSame([], $this->search('n5quokka'), 'the former name');

        $this->articles()->update($id, ['mainDetail' => ['number' => 'N5-BILBY-1']]);
        static::assertSame(['N5-BILBY-1'], $this->search('N5-BILBY-1'));
        static::assertSame([], $this->search('N5-QUOKKA-1'));

        $this->articles()->update($id, ['active' => false]);
        static::assertSame([], $this->search('n5wombat'));
        $this->articles()->update($id, ['active' => true, 'mainDetail' => ['active' => true]]);
        static::assertSame(['N5-BILBY-1'], $this->search('n5wombat'));

        $this->articles()->delete($id);
        static::assertSame([], $this->search('n5wombat'));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_search_index WHERE elementID = ? AND fieldID IN (SELECT f.id FROM s_search_fields f INNER JOIN s_search_tables t ON t.id = f.tableID WHERE t.foreign_key IS NULL OR t.foreign_key = \'\')', [$id]));
        static::assertSame($built, $this->lastBuild(), 'never built again');
    }

    public function testTranslationsManufacturersCategoriesAndFreeTextFields(): void
    {
        $id = $this->article('N5quokka tent', 'N5-QUOKKA-1');
        $translation = Shopware()->Container()->get(Shopware_Components_Translation::class);
        $translation->write(2, 'article', $id, ['name' => 'N5pademelon']);
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5pademelon'));

        $models = Shopware()->Models();
        $supplier = $models->find(Supplier::class, (int) $this->connection()->fetchOne('SELECT supplierID FROM s_articles WHERE id = ?', [$id]));
        static::assertInstanceOf(Supplier::class, $supplier);
        $supplier->setName('N5potoroo');
        $models->flush();
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5potoroo'));

        $categoryId = $this->categoryId();
        $category = $models->find(Category::class, $categoryId);
        static::assertInstanceOf(Category::class, $category);
        $category->setName('N5bandicoot');
        $models->flush();
        $this->articles()->update($id, ['categories' => [['id' => $categoryId]]]);
        static::assertContains('N5-QUOKKA-1', $this->search('n5bandicoot'));
        $translation->write(2, 'category', $categoryId, ['description' => 'N5dunnart']);
        static::assertContains('N5-QUOKKA-1', $this->search('n5dunnart'));

        $table = (int) $this->connection()->fetchOne("SELECT id FROM s_search_tables WHERE `table` = 's_articles_attributes'");
        if ($table === 0) {
            $this->connection()->insert('s_search_tables', ['`table`' => 's_articles_attributes']);
            $table = (int) $this->connection()->lastInsertId();
        }
        $this->connection()->insert('s_search_fields', ['name' => 'N5', 'relevance' => 50, 'field' => 'attr1', 'tableID' => $table, 'do_not_split' => 0]);
        $variantId = (int) $this->connection()->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        Shopware()->Container()->get(DataPersister::class)->persist(['attr1' => 'n5quoll'], 's_articles_attributes', $variantId);
        static::assertSame(['N5-QUOKKA-1'], $this->search('n5quoll'));
    }

    /**
     * Reading a single record again leaves the same index as building all of it.
     */
    public function testTheIndexIsTheSameAsAfterARebuild(): void
    {
        $this->indexer = new class(Shopware()->Container()->get('config'), $this->connection(), Shopware()->Container()->get('shopware_searchdbal.search_term_helper'), 4000, Shopware()->Container()->get(SearchIndexChanges::class)) extends SearchIndexer {
            public const INDEX_DELETE_MINIMUM = 2;
            public const INDEX_DELETE_THRESHOLD = 0.0;
        };
        $this->article('N5filler N5quokka', 'N5-A-1');
        $this->article('N5filler N5wombat', 'N5-A-2');
        $last = $this->article('N5filler N5numbat', 'N5-A-3');
        $this->indexer->build();
        static::assertSame([], $this->elements('n5filler'), 'a filler word');
        $built = $this->index();

        $this->articles()->update($last, ['name' => 'N5filler N5bilby']);
        $this->indexer->refreshChanges(0.0);
        $this->follow();
        static::assertSame([], $this->elements('n5filler'));
        static::assertSame([$last], $this->elements('n5bilby'));
        $this->articles()->update($last, ['name' => 'N5filler N5numbat']);
        $this->follow();
        static::assertSame($built, $this->index());
    }

    /**
     * The former index stays until the new one is complete; the rebuild is repeated later.
     */
    public function testAnInterruptedRebuildKeepsTheFormerIndex(): void
    {
        $id = $this->article('N5quokka tent', 'N5-QUOKKA-1');
        $this->follow();
        $built = $this->index();
        $this->articles()->update($id, ['name' => 'N5wombat tent']);
        $this->changes();
        $noted = $this->noted();
        static::assertGreaterThan(0, $noted);

        $terms = new class() implements TermHelperInterface {
            private int $calls = 0;

            /**
             * @return list<string>
             */
            public function splitTerm($string): array
            {
                if (++$this->calls > 3) {
                    throw new RuntimeException('interrupted');
                }

                return ['n5interrupted'];
            }
        };
        $indexer = new SearchIndexer(Shopware()->Container()->get('config'), $this->connection(), $terms, 1, Shopware()->Container()->get(SearchIndexChanges::class));
        try {
            $indexer->build();
            static::fail('not interrupted');
        } catch (RuntimeException $exception) {
            static::assertSame('interrupted', $exception->getMessage());
        }
        static::assertSame($built, $this->index());
        static::assertSame([], $this->elements('n5interrupted'));
        static::assertSame($noted, $this->noted());

        static::assertFalse($this->indexer->isDue(), 'not with every search');
        $this->sql("UPDATE s_core_config_values SET value = CONCAT('s:19:\"', NOW() - INTERVAL 11 MINUTE, '\";') WHERE element_id = (SELECT id FROM s_core_config_elements WHERE name = 'fuzzysearchlastupdate')");
        static::assertTrue($this->indexer->isDue());
        static::assertTrue($this->indexer->buildIfDue());
        static::assertSame([$id], $this->elements('n5wombat'));
        static::assertSame(0, $this->noted());
    }

    public function testChangesTheIndexDoesNotContainAreNotNoted(): void
    {
        $id = $this->article('N5quokka tent', 'N5-QUOKKA-1');
        $this->follow();
        foreach ([
            ['mainDetail' => ['inStock' => 7]],
            ['mainDetail' => ['prices' => [['customerGroupKey' => 'EK', 'price' => 12]]]],
            ['active' => false],
            ['categories' => [['id' => $this->categoryId()]]],
        ] as $change) {
            $this->articles()->update($id, $change);
            $this->changes();
            static::assertSame(0, $this->noted(), json_encode($change, \JSON_THROW_ON_ERROR));
        }
    }

    public function testCronJobAndManualKeepTheirMeaning(): void
    {
        foreach ([1, 2] as $strategy) {
            $this->strategy($strategy);
            $number = 'N5-QUOKKA-' . $strategy;
            $this->article('N5quokka' . $strategy, $number);
            static::assertSame([], $this->search('n5quokka' . $strategy));
            static::assertSame(0, $this->noted());
            static::assertSame([], $this->upkeep()->pendingRuns(1));
            $this->indexer->build();
            static::assertSame([$number], $this->search('n5quokka' . $strategy));
        }
    }

    public function testTheBackgroundWorkerFinishesTheRest(): void
    {
        static::assertSame([], $this->upkeep()->pendingRuns(1));
        $id = $this->article('N5quokka tent', 'N5-QUOKKA-1');
        $this->changes();
        static::assertSame([['id' => 0, 'status' => 'changes']], $this->upkeep()->pendingRuns(1));
        static::assertGreaterThan(0, $this->upkeep()->workStep(0, 'changes'));
        static::assertNull($this->upkeep()->runStatus(0));
        static::assertSame([$id], $this->elements('n5quokka'));

        $this->sql("UPDATE s_core_config_values SET value = 's:19:\"2020-01-01 00:00:00\";' WHERE element_id = (SELECT id FROM s_core_config_elements WHERE name = 'fuzzysearchlastupdate')");
        static::assertSame('rebuild', $this->upkeep()->runStatus(0));
        static::assertSame(1, $this->upkeep()->workStep(0, 'rebuild'));
        static::assertSame(0, $this->upkeep()->workStep(0, 'rebuild'));
        static::assertNull($this->upkeep()->runStatus(0));
        static::assertSame([$id], $this->elements('n5quokka'));
    }

    /**
     * A large shop leaves the daily rebuild to the worker as long as there is one.
     */
    public function testNoVisitorWaitsForTheRebuildOfALargeShop(): void
    {
        $supplier = (int) $this->connection()->fetchOne('SELECT MIN(id) FROM s_articles_supplier');
        $this->sql('INSERT INTO s_articles (supplierID, name, taxID, active) SELECT ' . $supplier . ", CONCAT('n5bulk', a.d, b.d, c.d), 1, 0 FROM "
            . implode(', ', array_map(static fn (string $alias): string => '(SELECT 0 d UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) ' . $alias, ['a', 'b', 'c'])));
        static::assertGreaterThan(1000, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_articles'));
        $this->sql("UPDATE s_core_config_values SET value = 's:19:\"2020-01-01 00:00:00\";' WHERE element_id = (SELECT id FROM s_core_config_elements WHERE name = 'fuzzysearchlastupdate')");
        $this->sql('DELETE FROM ' . BackgroundRuns::WORKER_TABLE);
        $this->connection()->insert(BackgroundRuns::WORKER_TABLE, ['name' => 'cron', 'started_at' => date('Y-m-d H:i:s')]);
        $this->indexer->validate();
        static::assertTrue($this->indexer->isDue());

        $this->sql('DELETE FROM ' . BackgroundRuns::WORKER_TABLE);
        $this->indexer->validate();
        static::assertFalse($this->indexer->isDue(), 'nobody else does it');
    }

    private function article(string $name, string $number): int
    {
        return (int) $this->articles()->create([
            'name' => $name,
            'active' => true,
            'tax' => 19,
            'supplier' => 'N5 search manufacturer',
            'categories' => [['id' => $this->categoryId()]],
            'mainDetail' => ['number' => $number, 'active' => true, 'inStock' => 5, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]]],
        ])->getId();
    }

    private function articles(): ArticleResource
    {
        $resource = Shopware()->Container()->get(ArticleResource::class);
        $resource->setManager(Shopware()->Models());

        return $resource;
    }

    private function categoryId(): int
    {
        return (int) $this->connection()->fetchOne("SELECT c.id FROM s_categories c WHERE c.path LIKE '%|3|%' AND NOT EXISTS (SELECT 1 FROM s_categories k WHERE k.parent = c.id) ORDER BY c.id LIMIT 1");
    }

    /**
     * What the shop finds, after the end of the transaction that saved.
     *
     * @return list<string>
     */
    private function search(string $term): array
    {
        $this->changes();
        $criteria = (new Criteria())->addBaseCondition(new SearchTermCondition($term))->limit(50);
        $context = Shopware()->Container()->get('shopware_storefront.context_service')->createShopContext(1);
        $numbers = array_keys(Shopware()->Container()->get('shopware_search.product_number_search')->search($criteria, $context)->getProducts());

        return array_map(strval(...), $numbers);
    }

    private function follow(): void
    {
        $this->changes();
        $this->indexer->refreshChanges(5.0);
        static::assertSame(0, $this->noted());
    }

    private function noted(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_nuevo5_search_index_changes');
    }

    private function lastBuild(): string
    {
        return (string) $this->connection()->fetchOne("SELECT CONCAT(v.id, v.value) FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'fuzzysearchlastupdate'");
    }

    /**
     * @return list<int>
     */
    private function elements(string $word): array
    {
        return array_map(intval(...), $this->connection()->fetchFirstColumn('SELECT DISTINCT i.elementID FROM s_search_index i INNER JOIN s_search_keywords k ON k.id = i.keywordID WHERE k.keyword = ?', [$word]));
    }

    /**
     * @return list<string>
     */
    private function index(): array
    {
        return array_map(strval(...), $this->connection()->fetchFirstColumn("SELECT CONCAT(k.keyword, '|', i.fieldID, '|', i.elementID) AS entry FROM s_search_index i INNER JOIN s_search_keywords k ON k.id = i.keywordID ORDER BY entry"));
    }

    private function upkeep(): SearchIndexUpkeep
    {
        return new SearchIndexUpkeep(fn (): SearchIndexer => $this->indexer, false);
    }

    private function strategy(int $strategy): void
    {
        Shopware()->Container()->get('config')->offsetSet('searchRefreshStrategy', $strategy);
    }

    private function sql(string $sql): void
    {
        $this->connection()->executeStatement($sql);
    }

    private function connection(): \Doctrine\DBAL\Connection
    {
        return Shopware()->Container()->get(\Doctrine\DBAL\Connection::class);
    }
}
