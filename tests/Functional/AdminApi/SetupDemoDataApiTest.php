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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Maintenance\DemoDataTask;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\SeoTask;
use Nuevo5\AdminApi\Maintenance\ThemeWarmUpTask;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\DemoData\DemoDataCatalog;
use Nuevo5\DemoData\DemoDataInstaller;
use Nuevo5\DemoData\DemoTheme;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexerInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Functional\Traits\OldDemoDataBehaviour;

/**
 * Demo data on the page "Setup": only on request, with a warning in a shop with data of its own, as a run in the
 * background, and removing leaves alone what the operator has added.
 */
class SetupDemoDataApiTest extends TestCase
{
    use AdminApiBehaviour;
    use OldDemoDataBehaviour;

    private const PATH = '/v1/setup-checklist/demo-data';
    private const INSTALL = ['config' => ['read', 'update'], 'article' => ['save'], 'category' => ['create'], 'emotion' => ['create'], 'blog' => ['create'], 'theme' => ['changeTheme']];
    private const REMOVE = ['config' => ['read', 'update'], 'article' => ['delete'], 'category' => ['delete'], 'emotion' => ['delete'], 'blog' => ['delete']];

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testEveryRightIsNeeded(): void
    {
        $this->signInWithPrivileges(['config' => ['read']]);
        static::assertSame(['install' => false, 'remove' => false], $this->requestJson(200, 'GET', self::PATH)['allowed']);
        $this->requestJson(403, 'POST', self::PATH . '/remove');
        $this->requestJson(403, 'GET', self::PATH . '/removal');

        foreach (['install' => self::INSTALL, 'remove' => self::REMOVE] as $action => $rights) {
            foreach (array_diff(array_keys($rights), ['config']) as $resource) {
                $this->signInWithPrivileges(array_diff_key($rights, [$resource => 0]));
                $this->requestJson(403, 'POST', self::PATH . '/' . $action, ['acceptOwnData' => true]);
            }
        }
        static::assertNull($this->requestJson(200, 'GET', self::PATH)['run']);

        $this->signInWithPrivileges(self::INSTALL);
        $state = $this->requestJson(202, 'POST', self::PATH . '/install', ['acceptOwnData' => true]);
        static::assertSame([['install' => true, 'remove' => false], 'install', 'open', true], [$state['allowed'], $state['run']['action'], $state['run']['status'], $state['run']['background']]);
        // The page shows the progress with the right of the page
        $this->signInWithPrivileges(['config' => ['read']]);
        static::assertFalse($this->requestJson(200, 'GET', '/v1/background-runs/maintenance/' . $state['run']['id'])['finished']);
        // The page "maintenance runs" does not know the run
        $this->signIn();
        $this->requestJson(404, 'POST', '/v1/maintenance-runs/' . $state['run']['id'] . '/cancel');
        $this->requestJson(422, 'POST', '/v1/maintenance-runs', ['kind' => 'demo-data']);
    }

    public function testAShopWithOwnDataNeedsAConfirmation(): void
    {
        $this->signIn();
        $state = $this->requestJson(200, 'GET', self::PATH);
        static::assertGreaterThan(0, $state['own']['articles']);
        static::assertSame([false, false, 0, \count((new DemoDataCatalog())->getArticles())], [$state['present'], $state['unrecorded'], $state['articles'], $state['articleCount']]);

        $problem = $this->requestJson(409, 'POST', self::PATH . '/install', []);
        static::assertSame(['own_data', $state['own']], [$problem['code'], $problem['own']]);
        static::assertSame([['field' => 'acceptOwnData', 'code' => 'type']], $this->requestJson(422, 'POST', self::PATH . '/install', ['acceptOwnData' => 1])['errors']);
        static::assertSame([['field' => 'force', 'code' => 'unknown']], $this->requestJson(422, 'POST', self::PATH . '/install', ['force' => true])['errors']);
        static::assertNull($this->requestJson(200, 'GET', self::PATH)['run']);
    }

    public function testOneRunAtATimeAndAStoppedOneGivesWay(): void
    {
        $this->signIn();
        $run = $this->requestJson(202, 'POST', self::PATH . '/install', ['acceptOwnData' => true])['run'];
        static::assertSame('running', $this->requestJson(409, 'POST', self::PATH . '/remove', [])['code']);

        $this->runs()->stopRun($run['id'], 'error');
        $again = $this->requestJson(202, 'POST', self::PATH . '/install', ['acceptOwnData' => true])['run'];
        static::assertSame([$run['id'], true, null], [$again['id'], $again['background'], $again['backgroundError']]);

        $this->runs()->stopRun($run['id'], 'error');
        $removal = $this->requestJson(202, 'POST', self::PATH . '/remove', [])['run'];
        static::assertNotSame($run['id'], $removal['id']);
        static::assertSame('remove', $removal['action']);
        static::assertSame(MaintenanceRuns::CANCELLED, $this->runs()->runStatus($run['id']));

        // Cancelling needs the rights of the action
        $this->signInWithPrivileges(self::INSTALL);
        $this->requestJson(403, 'POST', self::PATH . '/cancel', []);
        $this->signInWithPrivileges(self::REMOVE);
        static::assertSame('cancelled', $this->requestJson(200, 'POST', self::PATH . '/cancel', [])['run']['status']);
        static::assertSame('cancelled', $this->requestJson(200, 'POST', self::PATH . '/cancel', [])['run']['status']);
    }

    public function testNothingStartsWhileTheConsoleIsAtWork(): void
    {
        $this->signIn();
        $other = $this->otherConnection();
        $lock = MaintenanceKind::lock(MaintenanceKind::DEMO_DATA);
        static::assertTrue(ShopLock::acquire($other, $lock));
        try {
            static::assertSame('busy', $this->requestJson(409, 'POST', self::PATH . '/install', ['acceptOwnData' => true])['code']);
            static::assertNull($this->requestJson(200, 'GET', self::PATH)['run']);
        } finally {
            ShopLock::release($other, $lock);
            $other->close();
        }
        static::assertSame('open', $this->requestJson(202, 'POST', self::PATH . '/install', ['acceptOwnData' => true])['run']['status']);
    }

    public function testCreatesAndRemovesInTheBackground(): void
    {
        self::deleteSelectionOfMissingBlogPost($this->connection);
        $catalog = new DemoDataCatalog();
        $compiled = [];
        $runs = $this->runsWithoutTheme($compiled);
        $articles = $this->countRows('s_articles');
        $this->signIn();

        $id = $this->requestJson(202, 'POST', self::PATH . '/install', ['acceptOwnData' => true])['run']['id'];
        $this->work($runs, $id);
        $state = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame([true, \count($catalog->getArticles()), false, 'done', 0], [$state['present'], $state['articles'], $state['themeChanges'], $state['run']['status'], $state['run']['failed']]);
        static::assertStringStartsNotWith('__', (string) $state['themeName'], 'The name for people, not the placeholder of the text snippet');
        static::assertSame($articles, $state['own']['articles'], 'Premium articles of the demo data are not own articles');
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/maintenance/' . $id);
        static::assertSame($progress['total'], $progress['done']);
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        static::assertSame([$shopId], $compiled);

        $articleId = $this->articleId('N5-1001');
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1', ['sViewport=detail&sArticle=' . $articleId]));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_search_index WHERE elementID = ? LIMIT 1', [$articleId]));

        // What the operator adds stays: an article, a category in use, a post, an image
        $own = $this->ownArticle($articleId);
        $categoryId = (int) $this->connection->fetchOne('SELECT categoryID FROM s_articles_categories WHERE articleID = ?', [$articleId]);
        $this->connection->insert('s_articles_categories', ['articleID' => $own, 'categoryID' => $categoryId]);
        $blogCategory = (int) $this->connection->fetchOne('SELECT category_id FROM s_blog WHERE title = ?', [$catalog->getBlog()['title']['de']]);
        $this->connection->insert('s_blog', ['title' => 'n5 own post', 'active' => 1, 'category_id' => $blogCategory, 'display_date' => '2026-12-31 00:00:00']);
        $image = (int) $this->connection->fetchOne('SELECT media_id FROM s_articles_img WHERE articleID = ? AND media_id > 0 LIMIT 1', [$articleId]);
        $this->connection->insert('s_articles_img', ['articleID' => $own, 'img' => 'own', 'main' => 1, 'description' => '', 'position' => 1, 'width' => 0, 'height' => 0, 'relations' => '', 'extension' => 'jpg', 'media_id' => $image]);

        $ordered = $this->articleId('N5-1002');
        $this->connection->insert('s_order_details', [
            'orderID' => (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_order WHERE status <> -1'),
            'ordernumber' => 'n5',
            'articleID' => $ordered,
            'articleordernumber' => 'N5-1002',
            'name' => 'n5',
        ]);
        $preview = $this->requestJson(200, 'GET', self::PATH . '/removal')['kept'];
        static::assertContains(['article', true, [['type' => 'order', 'label' => null]]], array_map(static fn (array $kept): array => [$kept['type'], $kept['deactivated'], $kept['reasons']], $preview));

        $id = $this->requestJson(202, 'POST', self::PATH . '/remove', [])['run']['id'];
        $this->work($runs, $id);
        $kept = $this->requestJson(200, 'GET', self::PATH)['run']['kept'];
        static::assertSame($preview, $kept);
        foreach ($kept as $entry) {
            static::assertSame(array_unique($entry['reasons'], \SORT_REGULAR), $entry['reasons'], 'Every reason once');
        }
        static::assertEqualsCanonicalizing(['article', 'category', 'manufacturer', 'media', 'property-set'], array_values(array_unique(array_map(static fn (array $entry): string => $entry['type'], $kept))));
        $state = $this->requestJson(200, 'GET', self::PATH);
        // The ordered article is left, from now on one of the operator
        static::assertSame([false, true, 1, 'done'], [$state['present'], $state['unrecorded'], $state['articles'], $state['run']['status']]);
        static::assertSame($articles + 2, $this->countRows('s_articles'));
        static::assertSame([], $this->requestJson(200, 'GET', self::PATH . '/removal')['kept']);
        static::assertSame(DemoTheme::TEMPLATE, $this->connection->fetchOne('SELECT t.template FROM s_core_shops s JOIN s_core_templates t ON t.id = s.template_id WHERE s.`default` = 1'));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$categoryId]));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$blogCategory]));
        static::assertSame(['n5 own post'], $this->connection->fetchFirstColumn('SELECT title FROM s_blog WHERE category_id = ?', [$blogCategory]));
        static::assertNotFalse($this->connection->fetchOne('SELECT 1 FROM s_media WHERE id = ?', [$image]));
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1', ['sViewport=detail&sArticle=' . $articleId]));
    }

    public function testAnOwnArticleWithANumberOfTheCatalogueStays(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles');
        $this->connection->executeStatement('UPDATE s_articles_details SET ordernumber = ? WHERE articleID = ? AND kind = 1', ['N5-1001', $id]);
        $installer = $this->installer();
        static::assertFalse($installer->hasData());
        for ($step = 0; $step < $installer->countRemoveSteps(); ++$step) {
            $installer->removeStep($step);
        }
        static::assertSame($id, $this->articleId('N5-1001'));
    }

    /**
     * An article of the operator, manufacturer as in the demo data
     */
    private function ownArticle(int $like): int
    {
        $this->connection->insert('s_articles', [
            'name' => 'n5 own article',
            'supplierID' => (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE id = ?', [$like]),
            'taxID' => (int) $this->connection->fetchOne('SELECT taxID FROM s_articles WHERE id = ?', [$like]),
            'datum' => '2026-12-31',
            'changetime' => '2026-12-31 00:00:00',
            'template' => '',
            'mode' => 0,
        ]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_details', ['articleID' => $id, 'ordernumber' => 'n5-own-article', 'kind' => 1, 'position' => 0, 'active' => 1]);
        $this->connection->update('s_articles', ['main_detail_id' => (int) $this->connection->lastInsertId()], ['id' => $id]);

        return $id;
    }

    /**
     * @param array<int, int> $compiled shops whose theme would have been compiled
     */
    private function runsWithoutTheme(array &$compiled): MaintenanceRuns
    {
        $container = $this->getContainer();
        $themes = static::createStub(ThemeWarmUp::class);
        $themes->method('shops')->willReturn([(int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1')]);
        $themes->method('compile')->willReturnCallback(static function (int $shopId) use (&$compiled): void {
            $compiled[] = $shopId;
        });
        $caches = $container->get(CacheCleaner::class);
        static::assertInstanceOf(CacheCleaner::class, $caches);
        $seo = new SeoTask($container, $this->connection, new MaintenanceShops($container, $this->connection, $container->get('models')), $container->get('events'));

        return new MaintenanceRuns($this->connection, [new DemoDataTask(
            $this->connection,
            $this->installer(...),
            new ThemeWarmUpTask($themes, $caches, new NullLogger()),
            $seo,
            static fn (): SearchIndexerInterface => $container->get('shopware_searchdbal.search_indexer'),
            $caches
        )]);
    }

    private function work(MaintenanceRuns $runs, int $id): void
    {
        for ($step = 0; $step < 1000 && $runs->runStatus($id) === MaintenanceRuns::OPEN; ++$step) {
            $runs->workStep($id, MaintenanceRuns::OPEN);
            $this->getContainer()->get('models')->clear();
        }
        static::assertSame(MaintenanceRuns::DONE, $runs->runStatus($id));
    }

    private function otherConnection(): Connection
    {
        // The connection of the shop wraps the shared PDO instance
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);

        return DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));
    }

    private function runs(): MaintenanceRuns
    {
        $runs = $this->getContainer()->get(MaintenanceRuns::class);
        static::assertInstanceOf(MaintenanceRuns::class, $runs);

        return $runs;
    }

    private function installer(): DemoDataInstaller
    {
        return new DemoDataInstaller($this->getContainer(), new DemoDataCatalog());
    }

    private function articleId(string $number): int
    {
        return (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details WHERE ordernumber = ?', [$number]);
    }

    private function countRows(string $table): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }
}
