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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Category\CategoryLock;
use Nuevo5\AdminApi\Category\CategoryPaths;
use Nuevo5\AdminApi\Category\CategoryRuns;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Master data and tree of the categories (docs/backend/categories.md).
 */
class CategoryApiTest extends TestCase
{
    use AdminApiBehaviour;

    /**
     * Main category of the main shop of the demo data
     */
    private const MAIN = 3;

    /**
     * Writing SEO URLs registers one shop after the other; the tests after this one expect the main shop.
     */
    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('categories');
    }

    public function testCreateReadAndChange(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/categories/form-options');
        static::assertContains('extend', $options['boxLayouts']);
        static::assertNotSame([], $options['customerGroups']);

        $id = $this->create('N5 Test', self::MAIN);
        $category = $this->requestJson(200, 'GET', '/v1/categories/' . $id);
        static::assertSame(['N5 Test', self::MAIN, true, 0, 0], [$category['name'], $category['parentId'], $category['active'], $category['childCount'], $category['articleCount']]);
        static::assertSame([self::MAIN], array_column($category['path'], 'id'));
        static::assertSame('|3|', $this->path($id));
        static::assertSame($id, $this->lastChild(self::MAIN));
        static::assertStringContainsStringIgnoringCase('n5-test', $category['links'][0]['url']);

        $connection = $this->getContainer()->get(Connection::class);
        $connection->update('s_categories', ['changed' => '2020-01-01 00:00:00', 'sorting_ids' => '|5|', 'hidefilter' => 1], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $streamId = $this->stream();
        $mediaId = (int) $connection->fetchOne("SELECT MIN(id) FROM s_media WHERE type = 'IMAGE'");
        $groupId = (int) $options['customerGroups'][0]['id'];
        $values = [
            'name' => 'N5 Neu', 'active' => false, 'hideTop' => true, 'external' => 'https://example.org/a?b=1', 'externalTarget' => '_blank',
            'template' => 'custom.tpl', 'productBoxLayout' => 'image', 'streamId' => $streamId, 'mediaId' => $mediaId,
            'cmsHeadline' => 'Überschrift', 'cmsText' => '<p>Text</p>', 'metaTitle' => 'Titel', 'metaDescription' => 'Beschreibung', 'metaKeywords' => 'a, b',
            'shopIds' => [1], 'blockedCustomerGroupIds' => [$groupId],
        ];
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/categories/' . $id, $values + ['changed' => 'old'])['code']);
        $saved = $this->requestJson(200, 'PUT', '/v1/categories/' . $id, $values + ['changed' => '2020-01-01 00:00:00']);
        static::assertSame($values, array_intersect_key(array_replace($values, $saved), $values));
        static::assertNotSame('2020-01-01 00:00:00', $saved['changed']);
        static::assertSame([], $saved['links'], 'no address while inactive');
        static::assertSame(
            ['sorting_ids' => '|5|', 'hidefilter' => '1'],
            array_map('strval', $connection->fetchAssociative('SELECT sorting_ids, hidefilter FROM s_categories WHERE id = ?', [$id]) ?: []),
            'fields of the listing stay'
        );

        // A template the shop no longer has stays valid, everything can be emptied again
        $emptied = array_fill_keys(['external', 'externalTarget', 'productBoxLayout', 'streamId', 'mediaId', 'cmsText', 'metaTitle'], null) + ['template' => 'custom.tpl', 'shopIds' => [], 'blockedCustomerGroupIds' => []];
        $saved = $this->requestJson(200, 'PUT', '/v1/categories/' . $id, $emptied + ['changed' => null, 'force' => true]);
        static::assertSame([null, null, null, [], []], [$saved['external'], $saved['streamId'], $saved['mediaId'], $saved['shopIds'], $saved['blockedCustomerGroupIds']]);
        static::assertNull($connection->fetchOne('SELECT shops FROM s_categories WHERE id = ?', [$id]));
    }

    public function testInvalidFields(): void
    {
        $this->signIn();
        $errors = $this->requestJson(422, 'POST', '/v1/categories', [
            'name' => ' ', 'active' => 1, 'external' => 'javascript:alert(1)', 'externalTarget' => 'a b', 'template' => '../../x.tpl', 'productBoxLayout' => 'x',
            'streamId' => 999999, 'mediaId' => 99999999, 'metaTitle' => str_repeat('a', 256), 'shopIds' => [999], 'blockedCustomerGroupIds' => ['1'], 'path' => '|1|',
            'attributes' => ['nix' => 1],
        ])['errors'];
        static::assertSame([
            'name' => 'required', 'active' => 'type', 'external' => 'url', 'externalTarget' => 'invalid', 'template' => 'invalid', 'productBoxLayout' => 'option',
            'streamId' => 'not_found', 'mediaId' => 'not_found', 'metaTitle' => 'too_long', 'shopIds' => 'not_found', 'blockedCustomerGroupIds' => 'type', 'path' => 'unknown',
            'attributes.nix' => 'unknown', 'parentId' => 'required',
        ], array_column($errors, 'code', 'field'));
        $this->requestJson(422, 'POST', '/v1/categories', ['name' => 'N5', 'parentId' => 9999999]);
    }

    public function testRootIsNoCategory(): void
    {
        $this->signIn();
        $this->requestJson(404, 'GET', '/v1/categories/1');
        $this->requestJson(404, 'PUT', '/v1/categories/1', ['name' => 'x', 'changed' => null, 'force' => true]);
        $this->requestJson(404, 'PUT', '/v1/categories/1/position', ['parentId' => self::MAIN]);
        $this->requestJson(404, 'DELETE', '/v1/categories/1?force=1');
    }

    public function testFirstSubcategoryTakesTheArticles(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $articles = $this->assign($parent, 2);

        $problem = $this->requestJson(409, 'POST', '/v1/categories', ['name' => 'N5 Kind', 'parentId' => $parent]);
        static::assertSame(['takes_articles', 2], [$problem['code'], $problem['articleCount']]);
        $child = $this->requestJson(201, 'POST', '/v1/categories', ['name' => 'N5 Kind', 'parentId' => $parent, 'takeOverArticles' => true]);
        static::assertSame([2, null], [$child['articleCount'], $child['runId']]);
        static::assertSame([], $this->assigned($parent));
        static::assertSame($articles, $this->assigned($child['id']));
        static::assertSame([self::MAIN, $parent, $child['id']], $this->shownIn($articles[0], $child['id']));
        // A second one takes nothing
        $this->create('N5 Zweites', $parent);
    }

    public function testMoveKeepsPathsAndArticles(): void
    {
        $this->signIn();
        $a = $this->create('N5 A', self::MAIN);
        $b = $this->create('N5 B', self::MAIN);
        $child = $this->create('N5 A1', $a);
        $leaf = $this->create('N5 A11', $child);
        $articles = $this->assign($leaf, 2);
        static::assertSame([self::MAIN, $a, $child, $leaf], $this->shownIn($articles[0], $leaf));

        static::assertSame(['id' => $child, 'parentId' => $b, 'runId' => null], $this->requestJson(200, 'PUT', '/v1/categories/' . $child . '/position', ['parentId' => $b, 'previousId' => null]));
        static::assertSame('|' . $b . '|3|', $this->path($child));
        static::assertSame('|' . $child . '|' . $b . '|3|', $this->path($leaf));
        foreach ($articles as $article) {
            static::assertSame([self::MAIN, $b, $child, $leaf], $this->shownIn($article, $leaf));
        }
        static::assertStringContainsStringIgnoringCase('n5-b/', $this->requestJson(200, 'GET', '/v1/categories/' . $leaf)['links'][0]['url']);

        // Top level: a path without categories above
        $this->requestJson(200, 'PUT', '/v1/categories/' . $child . '/position', ['parentId' => 1]);
        static::assertSame('', $this->path($child));
        static::assertSame('|' . $child . '|', $this->path($leaf));
        static::assertSame([$child, $leaf], $this->shownIn($articles[0], $leaf));

        $own = $this->requestJson(422, 'PUT', '/v1/categories/' . $child . '/position', ['parentId' => $leaf]);
        static::assertSame('own_branch', $own['errors'][0]['code']);
        $this->requestJson(422, 'PUT', '/v1/categories/' . $child . '/position', ['parentId' => $child]);
        $main = $this->requestJson(409, 'PUT', '/v1/categories/' . self::MAIN . '/position', ['parentId' => $b]);
        static::assertSame('main_category', $main['code']);
        static::assertNotSame([], $main['shops']);
    }

    public function testSortWithinTheParent(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $ids = array_map(fn (string $name): int => $this->create($name, $parent), ['N5 1', 'N5 2', 'N5 3']);
        $this->requestJson(200, 'PUT', '/v1/categories/' . $ids[2] . '/position', ['parentId' => $parent, 'previousId' => $ids[0]]);
        static::assertSame([$ids[0], $ids[2], $ids[1]], $this->children($parent));
        $this->requestJson(200, 'PUT', '/v1/categories/' . $ids[1] . '/position', ['parentId' => $parent, 'previousId' => null]);
        static::assertSame([$ids[1], $ids[0], $ids[2]], $this->children($parent));
        $this->requestJson(422, 'PUT', '/v1/categories/' . $ids[1] . '/position', ['parentId' => $parent, 'previousId' => self::MAIN]);
    }

    public function testTooDeep(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Tief', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        // Paths are read from the parents, so only the length below the moved category is set here
        $this->getContainer()->get(Connection::class)->update('s_categories', ['path' => '|' . str_repeat('1', 249 - \strlen((string) $parent)) . '|' . $parent . '|3|'], ['id' => $child]);
        $other = $this->create('N5 Ziel', $this->create('N5 Ziel oben', self::MAIN));
        $problem = $this->requestJson(422, 'PUT', '/v1/categories/' . $parent . '/position', ['parentId' => $other]);
        static::assertSame('too_deep', $problem['errors'][0]['code']);
    }

    public function testLargeBranchInTheBackground(): void
    {
        $this->signIn();
        $source = $this->create('N5 Groß', self::MAIN);
        $target = $this->create('N5 Ziel', self::MAIN);
        $children = [];
        for ($i = 0; $i < CategoryRuns::DIRECT_CATEGORIES; ++$i) {
            $children[] = $this->create('N5 ' . $i, $source);
        }
        $articles = $this->assign($children[0], 1);
        $runId = $this->requestJson(200, 'PUT', '/v1/categories/' . $source . '/position', ['parentId' => $target])['runId'];
        static::assertIsInt($runId);
        static::assertSame($runId, $this->requestJson(200, 'GET', '/v1/categories/' . $source)['runId']);
        static::assertSame('|' . $source . '|' . $target . '|3|', $this->path($children[0]), 'paths are right at once');

        $runs = $this->getContainer()->get(CategoryRuns::class);
        static::assertContains(['id' => $runId, 'status' => 'open'], $runs->pendingRuns(100));
        for ($i = 0; $i < 5 && $runs->runStatus($runId) === 'open'; ++$i) {
            $runs->workStep($runId, 'open');
        }
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/category_tree/' . $runId);
        static::assertSame([true, 21, 21], [$progress['finished'], $progress['done'], $progress['total']]);
        static::assertSame([self::MAIN, $source, $target, $children[0]], $this->shownIn($articles[0], $children[0]));
        static::assertNull($this->requestJson(200, 'GET', '/v1/categories/' . $source)['runId']);
    }

    public function testRebuildRepairsTheBranch(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        $articles = $this->assign($child, 2);
        $connection = $this->getContainer()->get(Connection::class);
        $connection->update('s_categories', ['path' => '|999|'], ['id' => $child]);
        $connection->executeStatement('DELETE FROM s_articles_categories_ro WHERE articleID = ? AND parentCategoryID = ? AND categoryID = ?', [$articles[0], $child, $parent]);
        $connection->insert('s_articles_categories_ro', ['articleID' => $articles[1], 'categoryID' => 999, 'parentCategoryID' => $child]);
        $connection->executeStatement('DELETE FROM s_articles_categories WHERE articleID = ? AND categoryID = ?', [$articles[1], $child]);
        $connection->insert('s_articles_categories_ro', ['articleID' => 987654, 'categoryID' => $child, 'parentCategoryID' => $child]);

        $runId = $this->requestJson(202, 'POST', '/v1/categories/' . $parent . '/rebuild')['runId'];
        static::assertSame($runId, $this->requestJson(202, 'POST', '/v1/categories/' . $parent . '/rebuild')['runId'], 'not queued twice');
        static::assertSame(2, $this->getContainer()->get(CategoryRuns::class)->workStep($runId, 'open'));
        static::assertSame('|' . $parent . '|3|', $this->path($child));
        static::assertSame([self::MAIN, $parent, $child], $this->shownIn($articles[0], $child));
        static::assertSame([], $this->shownIn($articles[1], $child));
        static::assertSame([], $this->shownIn(987654, $child));
        static::assertGreaterThan(5, \count($this->getContainer()->get(CategoryPaths::class)->subtree(1)));
    }

    public function testRepairContinuesStoppedRuns(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        $articles = $this->assign($parent, 2);
        $runs = $this->getContainer()->get(CategoryRuns::class);
        $takeOver = $runs->create(CategoryRuns::KIND_ARTICLES, $child, 2, $parent);
        $rename = $runs->create(CategoryRuns::KIND_RENAME, $child, 1);
        $runs->stopRun($takeOver, 'error');
        $runs->stopRun($rename, 'error');

        $rebuild = $this->requestJson(202, 'POST', '/v1/categories/' . $parent . '/rebuild')['runId'];
        static::assertSame('done', $runs->runStatus($rename), 'the repair does its work');
        $pending = array_column($runs->pendingRuns(100), 'id');
        static::assertContains($takeOver, $pending);
        static::assertContains($rebuild, $pending);
        $runs->workStep($takeOver, 'open');
        $runs->workStep($rebuild, 'open');
        static::assertSame([], $this->assigned($parent));
        static::assertSame($articles, $this->assigned($child));
        static::assertNull($this->requestJson(200, 'GET', '/v1/categories/' . $child)['runId']);
    }

    public function testRunWaitsForAChangeOfTheTree(): void
    {
        $this->signIn();
        $id = $this->create('N5 Test', self::MAIN);
        $runs = $this->getContainer()->get(CategoryRuns::class);
        $runId = $runs->create(CategoryRuns::KIND_REBUILD, $id, 1);
        $this->getContainer()->get(Connection::class)->update('s_categories', ['path' => '|999|'], ['id' => $id]);
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $lock = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        $lock->execute([CategoryLock::NAME]);
        static::assertSame(1, (int) $lock->fetchColumn());
        $lock->closeCursor();
        try {
            $runs->workStep($runId, 'open');
            static::fail('The run must not write while the tree is changed.');
        } catch (ProblemException $exception) {
            static::assertSame('busy', $exception->toArray()['code'] ?? null, 'the worker tries again later');
        }
        static::assertSame(['|999|', 'open'], [$this->path($id), $runs->runStatus($runId)]);

        $release = $other->prepare('SELECT RELEASE_LOCK(' . \sprintf(ShopLock::NAME, '?') . ')');
        $release->execute([CategoryLock::NAME]);
        $release->closeCursor();
        $runs->workStep($runId, 'open');
        static::assertSame(['|3|', 'done'], [$this->path($id), $runs->runStatus($runId)]);
    }

    /**
     * The statements per category must give what the core writes.
     */
    public function testRepairMatchesTheCore(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $core = $this->getContainer()->get('categorydenormalization');
        $core->disableTransactions();
        $paths = $this->getContainer()->get(CategoryPaths::class);
        $read = static fn (): array => [
            $connection->fetchAllKeyValue("SELECT id, COALESCE(path, '') FROM s_categories ORDER BY id"),
            $connection->fetchFirstColumn("SELECT CONCAT(articleID, '-', categoryID, '-', parentCategoryID) AS k FROM s_articles_categories_ro ORDER BY k"),
        ];
        $connection->executeStatement('DELETE FROM s_articles_categories_ro');
        $core->rebuildCategoryPath();
        foreach ($connection->fetchAllAssociative('SELECT ac.articleID, ac.categoryID FROM s_articles_categories ac JOIN s_categories c ON c.id = ac.categoryID') as $row) {
            $core->addAssignment((int) $row['articleID'], (int) $row['categoryID']);
        }
        $expected = $read();
        static::assertNotSame([], $expected[1]);
        $connection->executeStatement('DELETE FROM s_articles_categories_ro');
        $connection->executeStatement("UPDATE s_categories SET path = '|7|' WHERE parent IS NOT NULL");
        foreach ($paths->subtree(1) as $id) {
            $paths->repair($id);
        }
        static::assertSame($expected, $read());
    }

    public function testDelete(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        $articles = $this->assign($child, 2);
        $connection = $this->getContainer()->get(Connection::class);
        foreach ([$parent, $child] as $id) {
            $connection->insert('s_core_translations', ['objecttype' => 'category', 'objectdata' => 'a:0:{}', 'objectkey' => $id, 'objectlanguage' => '2', 'dirty' => 1]);
        }
        $connection->insert('s_articles_categories_seo', ['shop_id' => 1, 'article_id' => $articles[0], 'category_id' => $child]);

        $problem = $this->requestJson(409, 'DELETE', '/v1/categories/' . $parent);
        static::assertSame(['in_use', true], [$problem['code'], $problem['forceable']]);
        $counts = array_column($problem['usages'], 'count', 'type');
        static::assertSame([1, 2], [$counts['category'], $counts['article']]);

        $this->requestJson(204, 'DELETE', '/v1/categories/' . $parent . '?force=1');
        $this->requestJson(404, 'GET', '/v1/categories/' . $child);
        static::assertSame([0, 0, 0, 0, 0, 0], array_map(static fn (string $sql): int => (int) $connection->fetchOne($sql . ' IN (?)', [[$parent, $child]], [ArrayParameterType::INTEGER]), [
            'SELECT COUNT(*) FROM s_categories WHERE id',
            'SELECT COUNT(*) FROM s_categories_attributes WHERE categoryID',
            'SELECT COUNT(*) FROM s_articles_categories WHERE categoryID',
            'SELECT COUNT(*) FROM s_articles_categories_ro WHERE parentCategoryID',
            'SELECT COUNT(*) FROM s_articles_categories_seo WHERE category_id',
            "SELECT COUNT(*) FROM s_core_translations WHERE objecttype = 'category' AND objectkey",
        ]));
        static::assertSame(2, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE id IN (?)', [$articles], [ArrayParameterType::INTEGER]), 'articles stay');

        $main = $this->requestJson(409, 'DELETE', '/v1/categories/' . self::MAIN . '?force=1');
        static::assertFalse($main['forceable']);
        static::assertContains('shop', array_column($main['usages'], 'type'));
    }

    public function testAWrongPathDoesNotHideTheMainCategoryOfAShop(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        $connection = $this->getContainer()->get(Connection::class);
        $connection->update('s_categories', ['path' => '|999|'], ['id' => $child]);
        $connection->executeStatement('UPDATE s_core_shops SET category_id = ? WHERE `default` = 0 ORDER BY id LIMIT 1', [$child]);

        $problem = $this->requestJson(409, 'DELETE', '/v1/categories/' . $parent . '?force=1');
        static::assertFalse($problem['forceable']);
        static::assertContains('shop', array_column($problem['usages'], 'type'));
        $this->requestJson(200, 'GET', '/v1/categories/' . $child);
    }

    public function testCustomerStreamsKeepTheirCategories(): void
    {
        $this->signIn();
        $parent = $this->create('N5 Eltern', self::MAIN);
        $child = $this->create('N5 Kind', $parent);
        foreach (['OrderedProductOfCategoryCondition', 'NotOrderedProductOfCategoryCondition'] as $class) {
            $this->getContainer()->get(Connection::class)->insert('s_customer_streams', [
                'name' => 'N5',
                'conditions' => (string) json_encode(['Shopware\\Bundle\\CustomerSearchBundle\\Condition\\' . $class => ['categoryIds' => [$child]]]),
            ]);
        }

        $problem = $this->requestJson(409, 'DELETE', '/v1/categories/' . $parent . '?force=1');
        static::assertFalse($problem['forceable']);
        static::assertSame(2, array_column($problem['usages'], 'count', 'type')['customer-stream'] ?? 0);
    }

    private function create(string $name, int $parentId): int
    {
        return (int) $this->requestJson(201, 'POST', '/v1/categories', ['name' => $name, 'parentId' => $parentId])['id'];
    }

    /**
     * Assigns articles of the demo data as the core does.
     *
     * @return list<int>
     */
    private function assign(int $categoryId, int $count): array
    {
        $connection = $this->getContainer()->get(Connection::class);
        $core = $this->getContainer()->get('categorydenormalization');
        $core->disableTransactions();
        $ids = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_articles ORDER BY id LIMIT ' . $count));
        foreach ($ids as $id) {
            $connection->insert('s_articles_categories', ['articleID' => $id, 'categoryID' => $categoryId]);
            $core->addAssignment($id, $categoryId);
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function assigned(int $categoryId): array
    {
        return array_map('intval', $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT articleID FROM s_articles_categories WHERE categoryID = ? ORDER BY articleID', [$categoryId]));
    }

    /**
     * @return list<int>
     */
    private function shownIn(int $articleId, int $assigned): array
    {
        return array_map('intval', $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            'SELECT categoryID FROM s_articles_categories_ro WHERE articleID = ? AND parentCategoryID = ? ORDER BY categoryID',
            [$articleId, $assigned]
        ));
    }

    private function path(int $id): string
    {
        return (string) $this->getContainer()->get(Connection::class)->fetchOne('SELECT path FROM s_categories WHERE id = ?', [$id]);
    }

    /**
     * @return list<int>
     */
    private function children(int $parentId): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/categories/tree?parent=' . $parentId)['items'], 'id');
    }

    private function lastChild(int $parentId): int
    {
        $children = $this->children($parentId);

        return (int) end($children);
    }

    private function stream(): int
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_product_streams', ['name' => 'N5 Test', 'type' => 1]);

        return (int) $connection->lastInsertId();
    }
}
