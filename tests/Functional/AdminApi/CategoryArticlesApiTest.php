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

namespace Shopware\Tests\Functional\AdminApi;

use ArrayObject;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Category\CategoryAssignments;
use Nuevo5\AdminApi\Category\CategoryCopies;
use Nuevo5\AdminApi\Category\CategoryDetails;
use Nuevo5\AdminApi\Category\CategoryLock;
use Nuevo5\AdminApi\Category\CategoryManualSorting;
use Nuevo5\AdminApi\Category\CategoryPaths;
use Nuevo5\AdminApi\Category\CategoryProductPages;
use Nuevo5\AdminApi\Category\CategoryRuns;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CustomSortingServiceInterface;
use Shopware\Components\ManualSorting\PositionServiceInterface;
use Shopware\Components\ManualSorting\ProductLoaderInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Articles, listing, manual sorting and duplicating of categories (docs/backend/category-articles.md).
 */
class CategoryArticlesApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const MAIN = 3;

    /**
     * Loading the order and writing SEO URLs register shops; the tests after this one expect the main shop.
     */
    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('category-articles');
    }

    public function testAssignAndRemoveArticles(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $id = $this->create('N5 Kind', $parent);
        $articles = $this->articles(3);
        $path = '/v1/categories/' . $id;

        $purged = $this->purged();
        static::assertSame(['count' => 3], $this->requestJson(200, 'POST', $path . '/articles', ['articleIds' => [...$articles, 99999999]]));
        $purgedIds = $purged();
        foreach (['c' . $id, 'c' . $parent, 'c' . self::MAIN, 'a' . $articles[0]] as $page) {
            static::assertContains($page, $purgedIds);
        }
        static::assertSame(['count' => 0], $this->requestJson(200, 'POST', $path . '/articles', ['articleIds' => [$articles[0]]]), 'assigned already');
        static::assertSame([self::MAIN, $parent, $id], $this->shownIn($articles[0], $id));

        $list = $this->requestJson(200, 'GET', $path . '/articles?sort=id');
        static::assertSame([3, $articles], [$list['meta']['total'], array_column($list['data'], 'id')]);
        static::assertNotSame('', $list['data'][0]['number']);
        $found = $this->requestJson(200, 'GET', $path . '/articles?q=' . rawurlencode($list['data'][0]['number']));
        static::assertContains($articles[0], array_column($found['data'], 'id'));
        $all = (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_articles');
        static::assertSame($all - 3, $this->requestJson(200, 'GET', $path . '/available-articles')['meta']['total']);
        static::assertNotSame([], $this->requestJson(200, 'GET', $path . '/available-articles/schema')['columns']);

        // A position goes with the article, also in the categories above unless it is still shown there
        foreach ([$id, $parent, self::MAIN] as $category) {
            foreach ($articles as $index => $article) {
                $this->connection()->executeStatement('REPLACE INTO s_categories_manual_sorting (category_id, product_id, position) VALUES (?, ?, ?)', [$category, $article, $index + 1]);
            }
        }
        static::assertSame(['count' => 1], $this->requestJson(200, 'POST', $path . '/articles/remove', ['articleIds' => [$articles[0], 99999999]]));
        static::assertSame([$articles[1], $articles[2]], $this->assigned($id));
        static::assertSame([], $this->shownIn($articles[0], $id));
        static::assertSame([], $this->fixedIn($articles[0], [$id, $parent]));
        static::assertSame([$id, $parent], $this->fixedIn($articles[1], [$id, $parent]));
        $shownInMain = $this->connection()->fetchOne('SELECT 1 FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ?', [$articles[0], self::MAIN]) !== false;
        static::assertSame($shownInMain ? [self::MAIN] : [], $this->fixedIn($articles[0], [self::MAIN]));
    }

    public function testNotEveryCategoryTakesArticles(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $articles = $this->articles(1);
        $this->requestJson(200, 'POST', '/v1/categories/' . $parent . '/articles', ['articleIds' => $articles]);
        $stream = $this->create('N5 Stream', self::MAIN);
        $this->connection()->insert('s_product_streams', ['name' => 'N5', 'type' => 1]);
        $this->connection()->update('s_categories', ['stream_id' => (int) $this->connection()->lastInsertId()], ['id' => $stream]);
        $blog = $this->create('N5 Blog', self::MAIN);
        $this->connection()->update('s_categories', ['blog' => 1], ['id' => $blog]);
        $below = $this->create('N5 Leer', self::MAIN);
        $this->create('N5 Kind', $below);
        foreach ([[$stream, 'stream'], [$blog, 'blog'], [$below, 'has_subcategories']] as [$id, $code]) {
            static::assertSame($code, $this->requestJson(409, 'POST', '/v1/categories/' . $id . '/articles', ['articleIds' => $articles])['code']);
        }
        $this->requestJson(404, 'POST', '/v1/categories/1/articles', ['articleIds' => $articles]);
        $this->requestJson(404, 'GET', '/v1/categories/1/articles');

        // Removing always works, e.g. after an import
        $this->connection()->update('s_categories', ['blog' => 1], ['id' => $parent]);
        static::assertSame(['count' => 1], $this->requestJson(200, 'POST', '/v1/categories/' . $parent . '/articles/remove', ['articleIds' => $articles]));

        foreach ([[[], 'required'], [['1'], 'type'], [range(1, 101), 'too_many']] as [$ids, $code]) {
            static::assertSame([['field' => 'articleIds', 'code' => $code]], $this->requestJson(422, 'POST', '/v1/categories/' . $parent . '/articles', ['articleIds' => $ids])['errors']);
        }
    }

    public function testListing(): void
    {
        $this->signIn();
        $id = $this->create('N5 Liste', self::MAIN);
        $path = '/v1/categories/' . $id . '/listing';
        $listing = $this->requestJson(200, 'GET', $path);
        static::assertSame([false, [], false, []], [$listing['hideSortings'], $listing['sortingIds'], $listing['hideFilter'], $listing['facetIds']]);
        static::assertNotSame([], $listing['defaultSortingIds']);
        static::assertNotContains('Kategorien', array_column($listing['facets'], 'name'));
        static::assertContains(true, array_column($listing['sortings'], 'manual'));

        $sortings = [$listing['sortings'][2]['id'], $listing['sortings'][0]['id']];
        $facets = [$listing['facets'][1]['id']];
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['hideFilter' => true, 'changed' => 'old'])['code']);
        $this->connection()->update('s_categories', ['changed' => '2020-01-01 00:00:00'], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $purged = $this->purged();
        $saved = $this->requestJson(200, 'PUT', $path, ['hideSortings' => true, 'sortingIds' => $sortings, 'facetIds' => $facets, 'changed' => '2020-01-01 00:00:00']);
        static::assertContains('c' . $id, $purged());
        static::assertSame([true, $sortings, false, $facets], [$saved['hideSortings'], $saved['sortingIds'], $saved['hideFilter'], $saved['facetIds']]);
        static::assertNotSame('2020-01-01 00:00:00', $saved['changed']);
        static::assertSame($saved['changed'], $this->requestJson(200, 'GET', '/v1/categories/' . $id)['changed']);
        static::assertSame('|' . implode('|', $sortings) . '|', $this->connection()->fetchOne('SELECT sorting_ids FROM s_categories WHERE id = ?', [$id]));

        $errors = $this->requestJson(422, 'PUT', $path, ['hideSortings' => 1, 'sortingIds' => [99999], 'facetIds' => [$facets[0], $facets[0]], 'x' => 1, 'changed' => $saved['changed']])['errors'];
        static::assertSame(['hideSortings' => 'type', 'sortingIds' => 'not_found', 'facetIds' => 'duplicate', 'x' => 'unknown'], array_column($errors, 'code', 'field'));

        // One that was deleted since stays valid
        $this->connection()->update('s_categories', ['sorting_ids' => '|99999|'], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $saved = $this->requestJson(200, 'PUT', $path, ['sortingIds' => [99999, $sortings[0]], 'changed' => $saved['changed']]);
        static::assertSame([99999, $sortings[0]], $saved['sortingIds']);
        $this->requestJson(200, 'PUT', $path, ['sortingIds' => [], 'changed' => null, 'force' => true]);
        static::assertNull($this->connection()->fetchOne('SELECT sorting_ids FROM s_categories WHERE id = ?', [$id]));
    }

    public function testCopyListingToSubcategories(): void
    {
        $this->signIn();
        $id = $this->create('N5 Liste', self::MAIN);
        $child = $this->create('N5 Kind', $id);
        $leaf = $this->create('N5 Blatt', $child);
        $other = $this->create('N5 Andere', self::MAIN);
        $this->connection()->update('s_categories', ['sorting_ids' => '|2|3|', 'hide_sortings' => 1, 'facet_ids' => '|4|', 'hidefilter' => 1], ['id' => $id]);
        $this->connection()->update('s_categories', ['sorting_ids' => '|2|3|', 'hide_sortings' => 1, 'facet_ids' => '|5|'], ['id' => $child]);
        $this->getContainer()->get('models')->clear();
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/categories/' . $id . '/listing')['subcategoryCount']);

        $purged = $this->purged();
        static::assertSame(['count' => 1], $this->requestJson(200, 'POST', '/v1/categories/' . $id . '/listing/copy', ['part' => 'sortings']), 'only what differs');
        static::assertContains('c' . $leaf, $purged());
        static::assertSame([['|2|3|', 1, '|5|', 0], ['|2|3|', 1, null, 0], [null, 0, null, 0]], array_map($this->listingOf(...), [$child, $leaf, $other]));
        static::assertSame(['count' => 2], $this->requestJson(200, 'POST', '/v1/categories/' . $id . '/listing/copy', ['part' => 'filters']));
        static::assertSame([['|2|3|', 1, '|4|', 1], ['|2|3|', 1, '|4|', 1], [null, 0, null, 0]], array_map($this->listingOf(...), [$child, $leaf, $other]));
        $this->requestJson(422, 'POST', '/v1/categories/' . $id . '/listing/copy', ['part' => 'x']);
    }

    public function testManualSorting(): void
    {
        $this->signIn();
        $id = $this->create('N5 Reihenfolge', self::MAIN);
        $articles = $this->articles(5);
        $this->requestJson(200, 'POST', '/v1/categories/' . $id . '/articles', ['articleIds' => $articles]);
        $path = '/v1/categories/' . $id . '/manual-sorting';
        $order = $this->requestJson(200, 'GET', $path);
        static::assertSame([5, 0], [$order['meta']['total'], $order['meta']['fixed']]);
        static::assertSame([1, 2, 3, 4, 5], array_column($order['data'], 'place'));
        static::assertSame([null], array_values(array_unique(array_column($order['data'], 'position'))));
        static::assertNotNull($order['data'][0]['description']);
        $before = array_column($order['data'], 'id');
        $sortingId = $order['meta']['sortingId'];

        // The third to the front: only its place is fixed
        $purged = $this->purged();
        $this->requestJson(204, 'PUT', $path, ['sortingId' => $sortingId, 'positions' => [['articleId' => $before[2], 'position' => 1]]]);
        static::assertContains('c' . $id, $purged());
        $order = $this->requestJson(200, 'GET', $path);
        static::assertSame([$before[2], $before[0], $before[1], $before[3], $before[4]], array_column($order['data'], 'id'));
        static::assertSame(1, $order['meta']['fixed']);

        // To the fourth place: those before it are fixed as well
        $this->requestJson(204, 'PUT', $path, ['sortingId' => $sortingId, 'positions' => [['articleId' => $before[2], 'position' => 4]]]);
        $order = $this->requestJson(200, 'GET', $path);
        static::assertSame([$before[0], $before[1], $before[3], $before[2], $before[4]], array_column($order['data'], 'id'));
        static::assertSame([1, 2, 3, 4, null], array_column($order['data'], 'position'));
        $second = $this->requestJson(200, 'GET', $path . '?limit=2&page=2');
        static::assertSame([[3, 4], [$before[3], $before[2]]], [array_column($second['data'], 'place'), array_column($second['data'], 'id')]);

        static::assertSame(['count' => 1], $this->requestJson(200, 'POST', $path . '/release', ['articleIds' => [$before[2], $before[4]]]));
        static::assertSame(3, $this->requestJson(200, 'GET', $path)['meta']['fixed']);
        static::assertSame(['count' => 3], $this->requestJson(200, 'DELETE', $path));
        static::assertSame($before, array_column($this->requestJson(200, 'GET', $path)['data'], 'id'));

        foreach ([
            [['sortingId' => $sortingId, 'positions' => [['articleId' => $before[0], 'position' => 6]]], ['positions' => 'max']],
            [['sortingId' => $sortingId, 'positions' => [['articleId' => 99999999, 'position' => 1]]], ['positions' => 'not_found']],
            [['sortingId' => 99999, 'positions' => [['articleId' => $before[0], 'position' => 1]]], ['sortingId' => 'not_found']],
            [['positions' => []], ['sortingId' => 'required', 'positions' => 'required']],
        ] as [$body, $errors]) {
            static::assertSame($errors, array_column($this->requestJson(422, 'PUT', $path, $body)['errors'], 'code', 'field'));
        }
        $this->requestJson(400, 'GET', $path . '?sortingId=99999');
        $this->requestJson(404, 'GET', '/v1/categories/1/manual-sorting');
    }

    public function testManualSortingKnowsWhetherTheShopUsesIt(): void
    {
        $this->signIn();
        $id = $this->create('N5 Reihenfolge', self::MAIN);
        $this->requestJson(200, 'POST', '/v1/categories/' . $id . '/articles', ['articleIds' => $this->articles(2)]);
        $this->connection()->insert('s_search_custom_sorting', ['label' => 'N5 Position', 'active' => 1, 'display_in_categories' => 0, 'position' => 99, 'sortings' => (string) json_encode([ManualSorting::class => ['direction' => 'ASC']])]);
        $manual = (int) $this->connection()->lastInsertId();
        $other = (int) $this->connection()->fetchOne("SELECT id FROM s_search_custom_sorting WHERE active = 1 AND sortings LIKE '%PriceSorting%' ORDER BY id LIMIT 1");
        $path = '/v1/categories/' . $id . '/manual-sorting';
        foreach ([[[$other], false, false, [$other]], [[$other, $manual], false, true, [$other]], [[$manual, $other], true, true, [$other]], [[$manual], true, true, [$manual]]] as [$ids, $default, $offered, $choices]) {
            $this->connection()->update('s_categories', ['sorting_ids' => '|' . implode('|', $ids) . '|'], ['id' => $id]);
            $order = $this->requestJson(200, 'GET', $path);
            static::assertSame([$default, $offered, $choices], [$order['meta']['usedByDefault'], $order['meta']['offered'], array_column($order['sortings'], 'id')]);
            static::assertCount(2, $order['data']);
        }

        // Without an active sorting: an answer instead of an error
        $this->connection()->update('s_categories', ['sorting_ids' => '|99999|'], ['id' => $id]);
        $order = $this->requestJson(200, 'GET', $path);
        static::assertSame([[], [], null], [$order['data'], $order['sortings'], $order['meta']['sortingId']]);
        static::assertSame('no_sorting', $this->requestJson(409, 'PUT', $path, ['sortingId' => $other, 'positions' => [['articleId' => $this->articles(1)[0], 'position' => 1]]])['code']);
    }

    /**
     * The index holds categories and positions of the articles; the test shop runs without it.
     */
    public function testSearchIndex(): void
    {
        $this->signIn();
        $container = $this->getContainer();
        $id = $this->create('N5 Index', self::MAIN);
        $articles = $this->articles(3);
        /** @var ArrayObject<int, int> $journal */
        $journal = new ArrayObject();
        $backlog = static::createStub(BacklogProcessorInterface::class);
        $backlog->method('add')->willReturnCallback(static function (array $entries) use ($journal): void {
            foreach ($entries as $entry) {
                static::assertInstanceOf(Backlog::class, $entry);
                static::assertSame('article_updated', $entry->getEvent());
                $journal->append((int) $entry->getPayload()['id']);
            }
        });
        $connection = $this->connection();
        $paths = $container->get(CategoryPaths::class);
        $details = $container->get(CategoryDetails::class);
        $lock = new CategoryLock($connection);
        $pages = new CategoryProductPages($connection, $paths, $container->get(ContentRefresh::class), static fn (): BacklogProcessorInterface => $backlog, true, true);
        $assignments = new CategoryAssignments($connection, $container->get('models'), $details, $paths, $lock, $pages);
        $sorting = new CategoryManualSorting(
            $connection,
            $container->get('models'),
            $details,
            $lock,
            $pages,
            $container->get(ProductLoaderInterface::class),
            $container->get(PositionServiceInterface::class),
            $container->get(CustomSortingServiceInterface::class),
            $container->get(ContextServiceInterface::class),
            $container->get(ShopRegistrationServiceInterface::class),
            $container->get(EntityTypeRegistry::class)
        );

        $assignments->add($id, $articles);
        static::assertSame($articles, self::take($journal));
        foreach ($articles as $index => $article) {
            $connection->insert('s_categories_manual_sorting', ['category_id' => $id, 'product_id' => $article, 'position' => $index + 1]);
        }
        $sorting->release($id, [$articles[1]]);
        static::assertSame([$articles[1]], self::take($journal));
        $sorting->reset($id);
        static::assertSame([$articles[0], $articles[2]], self::take($journal), 'only those with a position');
        $assignments->remove($id, [$articles[0]]);
        static::assertSame([$articles[0]], self::take($journal));
        $pages->indexAssigned([$id]);
        static::assertSame([$articles[1], $articles[2]], self::take($journal));
    }

    public function testDuplicateABranch(): void
    {
        $this->signIn();
        $id = $this->create('N5 Vorlage', self::MAIN);
        $first = $this->create('N5 Erste', $id);
        $second = $this->create('N5 Zweite', $id);
        $leaf = $this->create('N5 Blatt', $first);
        $articles = $this->articles(2);
        $this->requestJson(200, 'POST', '/v1/categories/' . $leaf . '/articles', ['articleIds' => $articles]);
        $connection = $this->connection();
        $connection->insert('s_categories_manual_sorting', ['category_id' => $leaf, 'product_id' => $articles[1], 'position' => 1]);
        $connection->update('s_categories', ['sorting_ids' => '|2|', 'cmsheadline' => 'Überschrift', 'added' => '2020-01-01 00:00:00'], ['id' => $id]);
        $connection->insert('s_categories_avoid_customergroups', ['categoryID' => $id, 'customergroupID' => 1]);
        foreach ([$id, $leaf] as $category) {
            $connection->insert('s_core_translations', ['objecttype' => 'category', 'objectdata' => serialize(['description' => 'N5 Name', 'cmsheadline' => 'Headline']), 'objectkey' => $category, 'objectlanguage' => '2', 'dirty' => 1]);
        }

        $taken = $this->requestJson(422, 'POST', '/v1/categories/' . $id . '/duplicate', ['parentId' => self::MAIN]);
        static::assertSame([['field' => 'name', 'code' => 'taken']], $taken['errors']);
        $purged = $this->purged();
        $copy = $this->requestJson(201, 'POST', '/v1/categories/' . $id . '/duplicate', ['parentId' => self::MAIN, 'name' => ' N5 Kopie ', 'copyManualSorting' => true]);
        static::assertNull($copy['runId']);
        static::assertContains('c' . self::MAIN, $purged());
        $category = $this->requestJson(200, 'GET', '/v1/categories/' . $copy['id']);
        static::assertSame(['N5 Kopie', true, 'Überschrift', 3, [1]], [$category['name'], $category['active'], $category['cmsHeadline'], $category['descendantCount'], $category['blockedCustomerGroupIds']]);
        static::assertStringStartsNotWith('2020', (string) $category['added']);
        static::assertSame('|2|', $connection->fetchOne('SELECT sorting_ids FROM s_categories WHERE id = ?', [$copy['id']]));
        $children = $this->requestJson(200, 'GET', '/v1/categories/tree?parent=' . $copy['id'])['items'];
        static::assertSame(['N5 Erste', 'N5 Zweite'], array_column($children, 'name'));
        static::assertNotContains($second, array_column($children, 'id'));
        $leafCopy = (int) $connection->fetchOne('SELECT id FROM s_categories WHERE parent = ?', [$children[0]['id']]);
        static::assertSame('|' . $children[0]['id'] . '|' . $copy['id'] . '|3|', $connection->fetchOne('SELECT path FROM s_categories WHERE id = ?', [$leafCopy]));
        static::assertSame($articles, $this->assigned($leafCopy));
        static::assertSame($articles, $this->assigned($leaf), 'the original stays');
        static::assertSame([self::MAIN, $copy['id'], $children[0]['id'], $leafCopy], $this->shownIn($articles[0], $leafCopy));
        static::assertSame([$leafCopy], $this->fixedIn($articles[1], [$leafCopy]));
        static::assertSame([['cmsheadline' => 'Headline'], ['description' => 'N5 Name', 'cmsheadline' => 'Headline']], array_map(
            static fn (int $key): mixed => unserialize((string) $connection->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'category' AND objectkey = ?", [$key]), ['allowed_classes' => false]),
            [$copy['id'], $leafCopy]
        ), 'the translated name belongs to the old name');
        static::assertStringContainsStringIgnoringCase('n5-kopie', $this->requestJson(200, 'GET', '/v1/categories/' . $leafCopy)['links'][0]['url']);
        static::assertTrue($this->requestJson(200, 'GET', '/v1/background-runs/category_copy/' . (int) $connection->fetchOne('SELECT MAX(id) FROM ' . CategoryCopies::TABLE))['finished']);

        // Without articles, inactive, below itself
        $copy = $this->requestJson(201, 'POST', '/v1/categories/' . $id . '/duplicate', ['parentId' => $leaf, 'active' => false, 'copyArticles' => false]);
        $category = $this->requestJson(200, 'GET', '/v1/categories/' . $copy['id']);
        static::assertSame(['N5 Vorlage', false, 3], [$category['name'], $category['active'], $category['descendantCount']]);
        static::assertSame(0, $this->getContainer()->get(CategoryPaths::class)->assignmentCount($this->getContainer()->get(CategoryPaths::class)->subtree($copy['id'])));
    }

    public function testDuplicateALargeBranchInTheBackground(): void
    {
        $this->signIn();
        $id = $this->create('N5 Groß', self::MAIN);
        $children = [];
        for ($i = 0; $i < CategoryRuns::DIRECT_CATEGORIES; ++$i) {
            $children[] = $this->create('N5 ' . $i, $id);
        }
        $this->create('N5 Tief', $children[19]);
        $copy = $this->requestJson(202, 'POST', '/v1/categories/' . $id . '/duplicate', ['parentId' => 1, 'name' => 'N5 Groß 2']);
        $runId = (int) $copy['runId'];
        static::assertFalse($this->requestJson(200, 'GET', '/v1/categories/' . $copy['id'])['active'], 'not visible until it is complete');
        static::assertSame($runId, $this->requestJson(200, 'GET', '/v1/categories/' . $copy['id'])['copyRunId'], 'its page shows the progress, also later');
        static::assertNull($this->requestJson(200, 'GET', '/v1/categories/' . $id)['copyRunId']);

        // One is deleted before its turn: it is left out with everything below it
        $this->requestJson(204, 'DELETE', '/v1/categories/' . $children[19] . '?force=1');
        $copies = $this->getContainer()->get(CategoryCopies::class);
        static::assertContains(['id' => $runId, 'status' => 'open'], $copies->pendingRuns(100));
        static::assertSame(10, $copies->workStep($runId, 'open'));
        // A step that was aborted after copying does not copy again
        $this->connection()->update(CategoryCopies::TABLE, ['last_position' => 0], ['id' => $runId]);
        for ($i = 0; $i < 5 && $copies->runStatus($runId) === 'open'; ++$i) {
            $copies->workStep($runId, 'open');
        }
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/category_copy/' . $runId);
        static::assertSame([true, 22, 22, ['categoryId' => $copy['id']]], [$progress['finished'], $progress['done'], $progress['total'], $progress['result']]);
        $category = $this->requestJson(200, 'GET', '/v1/categories/' . $copy['id']);
        static::assertSame([true, 1, 19, null], [$category['active'], $category['parentId'], $category['descendantCount'], $category['copyRunId']]);
    }

    public function testDuplicateChecksItsInput(): void
    {
        $this->signIn();
        $id = $this->create('N5 Vorlage', self::MAIN);
        $path = '/v1/categories/' . $id . '/duplicate';
        $errors = $this->requestJson(422, 'POST', $path, ['name' => ' ', 'active' => 1, 'copyArticles' => 'x', 'y' => 1])['errors'];
        static::assertSame(['y' => 'unknown', 'parentId' => 'required', 'name' => 'required', 'active' => 'type', 'copyArticles' => 'type'], array_column($errors, 'code', 'field'));
        static::assertSame('not_found', $this->requestJson(422, 'POST', $path, ['parentId' => 9999999])['errors'][0]['code']);
        $this->requestJson(404, 'POST', '/v1/categories/1/duplicate', ['parentId' => self::MAIN]);

        $parent = self::MAIN;
        for ($i = 0; $i < 70; ++$i) {
            $this->connection()->insert('s_categories', ['parent' => $parent, 'description' => 'N5 ' . $i, '`left`' => 0, '`right`' => 0, 'level' => 0, 'added' => '2020-01-01', 'changed' => '2020-01-01', 'active' => 1, 'blog' => 0, 'hidefilter' => 0, 'hidetop' => 0]);
            $parent = (int) $this->connection()->lastInsertId();
        }
        $this->create('N5 Kind', $id);
        $deep = $this->requestJson(422, 'POST', $path, ['parentId' => $parent]);
        static::assertSame([['field' => 'parentId', 'code' => 'too_deep']], $deep['errors']);
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    private function create(string $name, int $parentId): int
    {
        return (int) $this->requestJson(201, 'POST', '/v1/categories', ['name' => $name, 'parentId' => $parentId])['id'];
    }

    /**
     * Active articles of the demo data, sorted by id.
     *
     * @return list<int>
     */
    private function articles(int $count): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT a.id FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id AND d.active = 1 JOIN s_articles_attributes t ON t.articledetailsID = d.id WHERE a.active = 1 ORDER BY a.id LIMIT ' . $count
        ));
    }

    /**
     * @return list<int>
     */
    private function assigned(int $categoryId): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn('SELECT articleID FROM s_articles_categories WHERE categoryID = ? ORDER BY articleID', [$categoryId]));
    }

    /**
     * @return list<int>
     */
    private function shownIn(int $articleId, int $assigned): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn('SELECT categoryID FROM s_articles_categories_ro WHERE articleID = ? AND parentCategoryID = ? ORDER BY categoryID', [$articleId, $assigned]));
    }

    /**
     * Those of the categories in which the article has a position set by hand.
     *
     * @param list<int> $categoryIds
     *
     * @return list<int>
     */
    private function fixedIn(int $articleId, array $categoryIds): array
    {
        $fixed = array_map('intval', $this->connection()->fetchFirstColumn('SELECT category_id FROM s_categories_manual_sorting WHERE product_id = ' . $articleId . ' AND category_id IN (?)', [$categoryIds], [ArrayParameterType::INTEGER]));

        return array_values(array_intersect($categoryIds, $fixed));
    }

    /**
     * @return array{mixed, int, mixed, int}
     */
    private function listingOf(int $id): array
    {
        $row = $this->connection()->fetchAssociative('SELECT sorting_ids, hide_sortings, facet_ids, hidefilter FROM s_categories WHERE id = ?', [$id]) ?: [];

        return [$row['sorting_ids'] ?? null, (int) ($row['hide_sortings'] ?? 0), $row['facet_ids'] ?? null, (int) ($row['hidefilter'] ?? 0)];
    }

    /**
     * @param ArrayObject<int, int> $journal
     *
     * @return list<int> sorted; the journal is empty afterwards
     */
    private static function take(ArrayObject $journal): array
    {
        $ids = array_values($journal->exchangeArray([]));
        sort($ids);

        return $ids;
    }

    /**
     * Collects the pages removed from the HTTP cache from now on.
     *
     * @return callable(): list<string>
     */
    private function purged(): callable
    {
        $pages = [];
        $this->getContainer()->get('events')->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', static function (Enlight_Event_EventArgs $args) use (&$pages): void {
            $pages[] = (string) $args->get('cacheId');
        });

        return static function () use (&$pages): array {
            return $pages;
        };
    }
}
