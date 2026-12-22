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
use Enlight_Event_EventManager;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\PageRequests;
use Nuevo5\AdminApi\Maintenance\PageWarmUpTask;
use Nuevo5\AdminApi\Maintenance\SitemapTask;
use Nuevo5\AdminApi\Maintenance\ThemeWarmUpTask;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\SitemapBundle\Exception\AlreadyLockedException;
use Shopware\Bundle\SitemapBundle\SitemapExporterInterface;
use Shopware\Bundle\SitemapBundle\SitemapLockInterface;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Maintenance runs through the Admin API and step by step as the background worker does them
 * (docs/admin-api/maintenance-runs.md). No test calls a page of a shop.
 */
class MaintenanceRunsApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const RUNS = '/v1/maintenance-runs';

    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('maintenance-runs');
        foreach (['', '/1/pause', '/1/resume', '/1/cancel'] as $path) {
            $this->requestJson(403, 'POST', self::RUNS . $path, ['kind' => 'seo']);
        }
        $this->requestJson(403, 'PUT', self::RUNS . '/page-kinds', ['kinds' => ['category']]);

        $this->signInWithPrivileges(['performance' => ['read']]);
        $this->requestJson(200, 'GET', self::RUNS);
        $this->requestJson(403, 'POST', self::RUNS, ['kind' => 'topseller']);

        // Whoever may clear the caches may fill them again, but nothing else
        $this->signInWithPrivileges(['performance' => ['clear']]);
        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'http-warmup', 'kinds' => ['category']]);
        $this->requestJson(200, 'POST', self::RUNS . '/' . $run['id'] . '/cancel');
        $this->requestJson(403, 'POST', self::RUNS, ['kind' => 'categories', 'orphans' => 0]);

        $this->signInWithPrivileges(['theme' => ['changeTheme']]);
        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'theme-warmup']);
        static::assertFalse($this->requestJson(200, 'GET', '/v1/background-runs/maintenance/' . $run['id'])['finished']);
        $this->requestJson(403, 'POST', self::RUNS, ['kind' => 'http-warmup', 'kinds' => ['category']]);
    }

    public function testOneRunPerKind(): void
    {
        $this->signIn();
        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'seo']);
        static::assertSame(['seo', null, 'open', true, null, null], [$run['kind'], $run['shopId'], $run['status'], $run['background'], $run['total'], $run['stage']]);
        static::assertContains(['id' => $run['id'], 'status' => 'open'], $this->runs()->pendingRuns(100));

        static::assertFalse($this->requestJson(200, 'POST', self::RUNS . '/' . $run['id'] . '/pause')['background']);
        static::assertNotContains(['id' => $run['id'], 'status' => 'open'], $this->runs()->pendingRuns(100));
        $conflict = $this->requestJson(409, 'POST', self::RUNS, ['kind' => 'seo', 'shopId' => 1]);
        static::assertSame(['running', $run['id']], [$conflict['code'], $conflict['runId']]);
        $again = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'seo']);
        static::assertSame([$run['id'], true], [$again['id'], $again['background']]);

        $this->runs()->stopRun($run['id'], 'error');
        $overview = array_column($this->requestJson(200, 'GET', self::RUNS)['data'], null, 'kind');
        static::assertSame(MaintenanceKind::ALL, array_keys($overview));
        static::assertSame('error', $overview['seo']['run']['backgroundError']);
        static::assertNull($this->requestJson(200, 'POST', self::RUNS . '/' . $run['id'] . '/resume')['backgroundError']);

        $cancelled = $this->requestJson(200, 'POST', self::RUNS . '/' . $run['id'] . '/cancel');
        static::assertSame(['cancelled', false], [$cancelled['status'], $cancelled['background']]);
        static::assertNotNull($cancelled['finishedAt']);
        static::assertSame('closed', $this->requestJson(409, 'POST', self::RUNS . '/' . $run['id'] . '/resume')['code']);
        static::assertNotSame($run['id'], $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'seo', 'shopId' => 1])['id']);
        $this->requestJson(404, 'GET', self::RUNS . '/999999999');
        $this->requestJson(404, 'POST', self::RUNS . '/999999999/pause');
    }

    /**
     * @param array<string, mixed>                    $body
     * @param array<int, array{0: string, 1: string}> $errors
     */
    #[DataProvider('invalidInput')]
    public function testChecksTheInput(array $body, array $errors): void
    {
        $this->signIn();
        static::assertSame(
            array_map(static fn (array $error): array => ['field' => $error[0], 'code' => $error[1]], $errors),
            $this->requestJson(422, 'POST', self::RUNS, $body)['errors']
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<int, array{0: string, 1: string}>}>
     */
    public static function invalidInput(): array
    {
        return [
            'no kind' => [['shopId' => 1], [['kind', 'required']]],
            'unknown kind' => [['kind' => 'all'], [['kind', 'option']]],
            'unknown shop' => [['kind' => 'seo', 'shopId' => 99999], [['shopId', 'option']]],
            'shop as text' => [['kind' => 'seo', 'shopId' => '1'], [['shopId', 'type']]],
            'no shop allowed' => [['kind' => 'topseller', 'shopId' => 1], [['shopId', 'unknown']]],
            'no confirmation' => [['kind' => 'categories'], [['orphans', 'required']]],
            'no pages' => [['kind' => 'http-warmup', 'kinds' => []], [['kinds', 'required']]],
            'pages' => [['kind' => 'http-warmup', 'kinds' => ['category', 'x'], 'clearFirst' => 1, 'concurrency' => 11], [['kinds', 'option'], ['clearFirst', 'type'], ['concurrency', 'max']]],
        ];
    }

    public function testSeoUrls(): void
    {
        $connection = $this->connection();
        $target = $this->categoryPage();
        $article = $this->articlePage();
        $before = $connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND subshopID = 1 AND main = 1', [$article]);
        $connection->executeStatement('DELETE FROM s_core_rewrite_urls WHERE org_path IN (?, ?)', [$target, $article]);
        $connection->executeStatement("INSERT INTO s_core_rewrite_urls (org_path, path, main, subshopID) VALUES ('sViewport=detail&sArticle=99999999', 'n5-left-over', 1, 1)");
        $notified = [];
        $this->getContainer()->get('events')->addListener('Shopware_CronJob_RefreshSeoIndex_CreateRewriteTable', static function ($arguments) use (&$notified): void {
            $notified[] = $arguments->get('shopContext')->getShop()->getId();
        });

        $this->signIn();
        $run = $this->finish(MaintenanceKind::SEO, 1);
        static::assertSame($run['total'], $run['done']);
        static::assertSame([1], $notified, 'plugins write their own URLs');
        static::assertNotFalse($connection->fetchOne('SELECT 1 FROM s_core_rewrite_urls WHERE org_path = ? AND subshopID = 1 AND main = 1', [$target]));
        $path = $connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND subshopID = 1 AND main = 1', [$article]);
        static::assertNotFalse($path);
        if ($before !== false) {
            static::assertSame($before, $path);
        }
        static::assertFalse($connection->fetchOne("SELECT 1 FROM s_core_rewrite_urls WHERE path = 'n5-left-over'"));
        $overview = array_column($this->requestJson(200, 'GET', self::RUNS)['data'], null, 'kind');
        static::assertNotNull($overview['seo']['lastUpdate']);
    }

    /**
     * Same values as the calculation of the classic module, without an empty table in between.
     */
    #[DataProvider('rankings')]
    public function testRankings(string $kind, string $service, string $method, string $table, string $columns): void
    {
        $connection = $this->connection();
        $articles = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_articles ORDER BY id LIMIT 3'));
        static::assertCount(3, $articles);
        foreach ([$articles[0], $articles[1], $articles[1]] as $position => $id) {
            $connection->insert('s_order_details', ['orderID' => 990000 + intdiv($position, 2), 'ordernumber' => 'n5', 'articleID' => $id, 'articleordernumber' => 'n5', 'name' => 'n5', 'quantity' => 1, 'price' => 1, 'modus' => 0]);
            $connection->insert('s_emarketing_lastarticles', ['articleID' => $id, 'sessionID' => 'n5-' . $position % 2, 'time' => '2026-12-01 00:00:00', 'userID' => 0, 'shopID' => 1]);
        }
        $connection->insert('s_order_details', ['orderID' => 990000, 'ordernumber' => 'n5', 'articleID' => $articles[2], 'articleordernumber' => 'n5', 'name' => 'n5', 'quantity' => 1, 'price' => 1, 'modus' => 0]);
        $connection->insert('s_emarketing_lastarticles', ['articleID' => $articles[2], 'sessionID' => 'n5-0', 'time' => '2026-12-01 00:00:00', 'userID' => 0, 'shopID' => 1]);

        $connection->executeStatement('DELETE FROM ' . $table);
        $this->getContainer()->get($service)->$method();
        $select = 'SELECT ' . $columns . ' FROM ' . $table . ' ORDER BY ' . $columns;
        $expected = $connection->fetchAllAssociative($select);
        static::assertNotSame([], $expected);

        // A wrong value and one of a deleted article
        $number = $kind === MaintenanceKind::SIMILAR ? 'viewed' : 'sales';
        $connection->executeStatement('UPDATE ' . $table . ' SET ' . $number . ' = 777');
        $connection->insert($table, ['article_id' => 99999999, $number => 5] + ($kind === MaintenanceKind::TOPSELLER ? [] : ['related_article_id' => $articles[0]]) + ($kind === MaintenanceKind::SIMILAR ? ['init_date' => '2026-01-01 00:00:00'] : []));

        $this->signIn();
        $this->finish($kind);
        static::assertEquals($expected, $connection->fetchAllAssociative($select));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function rankings(): array
    {
        return [
            'top sellers' => ['topseller', 'topseller', 'initTopSeller', 's_articles_top_seller_ro', 'article_id, sales'],
            'also viewed' => ['similar-shown', 'similarshown', 'initSimilarShown', 's_articles_similar_shown_ro', 'article_id, related_article_id, viewed'],
            'also bought' => ['also-bought', 'alsobought', 'initAlsoBought', 's_articles_also_bought_ro', 'article_id, related_article_id, sales'],
        ];
    }

    public function testRepairsCategoriesAfterConfirmation(): void
    {
        $connection = $this->connection();
        $assigned = $connection->fetchAssociative('SELECT ac.articleID, ac.categoryID FROM s_articles_categories ac JOIN s_articles a ON a.id = ac.articleID JOIN s_categories c ON c.id = ac.categoryID ORDER BY ac.id LIMIT 1');
        static::assertIsArray($assigned);
        $this->signIn();
        $clean = $this->requestJson(200, 'GET', self::RUNS . '/category-check');

        $connection->insert('s_articles_categories', ['articleID' => 99999999, 'categoryID' => $assigned['categoryID']]);
        $connection->insert('s_articles_categories', ['articleID' => $assigned['articleID'], 'categoryID' => 99999999]);
        $connection->executeStatement('DELETE FROM s_articles_categories_ro WHERE articleID = ? AND parentCategoryID = ?', [$assigned['articleID'], $assigned['categoryID']]);
        $connection->insert('s_articles_categories_ro', ['articleID' => $assigned['articleID'], 'categoryID' => 99999999, 'parentCategoryID' => 99999999]);

        $found = $this->requestJson(200, 'GET', self::RUNS . '/category-check');
        $orphans = $clean['orphans']['total'] + 2;
        static::assertSame($orphans, $found['orphans']['total']);
        static::assertSame($clean['orphans']['articleMissing'] + 1, $found['orphans']['articleMissing']);
        static::assertContains(99999999, array_column($found['orphans']['examples'], 'categoryId'));
        static::assertGreaterThan($clean['index']['missing'], $found['index']['missing']);
        static::assertFalse($connection->fetchOne('SELECT 1 FROM ' . MaintenanceRuns::TABLE . " WHERE kind = 'categories'"), 'the check changes nothing');

        $changed = $this->requestJson(409, 'POST', self::RUNS, ['kind' => 'categories', 'orphans' => $orphans - 1]);
        static::assertSame(['changed', $orphans], [$changed['code'], $changed['orphans']]);

        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'categories', 'orphans' => $orphans]);
        // Created after the confirmation: nobody has seen it, so it stays
        $connection->insert('s_articles_categories', ['articleID' => 99999998, 'categoryID' => $assigned['categoryID']]);
        $this->work($run['id']);

        $run = $this->requestJson(200, 'GET', self::RUNS . '/' . $run['id']);
        static::assertSame(['done', $orphans], [$run['status'], $run['removed']]);
        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = 99999998'));
        $after = $this->requestJson(200, 'GET', self::RUNS . '/category-check');
        static::assertSame(1, $after['orphans']['total']);
        static::assertSame(0, $after['index']['missing']);
        static::assertNotFalse($connection->fetchOne('SELECT 1 FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ? AND parentCategoryID = ?', [$assigned['articleID'], $assigned['categoryID'], $assigned['categoryID']]));
    }

    public function testKindsOfPages(): void
    {
        $this->signIn();
        $list = $this->requestJson(200, 'GET', self::RUNS . '/page-kinds?shopId=1');
        $kinds = array_column($list['data'], 'kind');
        static::assertContains('category', $kinds);
        static::assertGreaterThan(0, array_column($list['data'], 'count', 'kind')['category']);
        static::assertNotContains(false, array_column($list['data'], 'selected'), 'everything until a choice is saved');

        static::assertContains('product', $this->requestJson(200, 'PUT', self::RUNS . '/page-kinds', ['kinds' => ['product', 'category']])['kinds']);
        $selected = array_column($this->requestJson(200, 'GET', self::RUNS . '/page-kinds')['data'], 'selected', 'kind');
        static::assertTrue($selected['category']);
        static::assertFalse($selected['blog']);
        $this->requestJson(422, 'PUT', self::RUNS . '/page-kinds', ['kinds' => ['x']]);
        $this->requestJson(400, 'GET', self::RUNS . '/page-kinds?shopId=99999');
    }

    public function testWarmsUpPages(): void
    {
        $runs = new MaintenanceRuns($this->connection(), [$this->pageTask(array_fill(0, 2000, new Response(200)))]);
        $id = $runs->create(MaintenanceKind::PAGES, 1, ['kinds' => ['category', 'form'], 'clearFirst' => true, 'concurrency' => 4]);
        $names = [];
        for ($step = 0; $step < 1000 && $runs->runStatus($id) === MaintenanceRuns::OPEN; ++$step) {
            $runs->workStep($id, MaintenanceRuns::OPEN);
            $names[] = $runs->present($runs->find($id) ?? [])['stage']['name'] ?? null;
        }
        $run = $runs->present($runs->find($id) ?? []);
        static::assertSame([MaintenanceRuns::DONE, 0, $run['total']], [$run['status'], $run['failed'], $run['done']]);
        static::assertSame(['check', 'clear', 'category'], \array_slice(array_values(array_unique($names)), 0, 3));
    }

    public function testStopsIfTheServerDoesNotReachTheShop(): void
    {
        $runs = new MaintenanceRuns($this->connection(), [$this->pageTask([new ConnectException('refused', new Request('GET', '/'), null, ['errno' => 7])])]);
        $id = $runs->create(MaintenanceKind::PAGES, 1, ['kinds' => ['category'], 'clearFirst' => true]);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        try {
            $runs->workStep($id, MaintenanceRuns::OPEN);
            static::fail('The run must stop');
        } catch (ProblemException $exception) {
            static::assertSame('shop_unreachable', $exception->toArray()['code'] ?? null);
        }
        static::assertSame('check', $runs->present($runs->find($id) ?? [])['stage']['name'] ?? null, 'the cache is still filled');
    }

    public function testCompilesThemes(): void
    {
        $container = $this->getContainer();
        $themes = $container->get(ThemeWarmUp::class);
        static::assertInstanceOf(ThemeWarmUp::class, $themes);
        $shopId = $themes->shops()[0] ?? 0;
        $shop = $container->get('models')->find(Shop::class, $shopId);
        static::assertInstanceOf(Shop::class, $shop);
        $timestamps = $container->get('theme_timestamp_persistor');
        $paths = $container->get('theme_path_resolver');
        $before = (int) $timestamps->getCurrentTimestamp($shopId);

        $themes->compile($shopId);
        $after = (int) $timestamps->getCurrentTimestamp($shopId);
        static::assertGreaterThan($before, $after);
        foreach ([$paths->getCssFilePath($shop, $after), $paths->getJsFilePath($shop, $after)] as $file) {
            static::assertFileExists($file);
            static::assertGreaterThan(0, filesize($file));
            unlink($file);
        }
    }

    public function testAThemeWithAnErrorDoesNotStopTheOthers(): void
    {
        $themes = static::createStub(ThemeWarmUp::class);
        $themes->method('shops')->willReturn([1, 7]);
        $themes->method('compile')->willReturnCallback(static function (int $shopId): void {
            if ($shopId === 1) {
                throw new RuntimeException('LESS');
            }
        });
        $runs = new MaintenanceRuns($this->connection(), [new ThemeWarmUpTask($themes, $this->caches(), new NullLogger())]);
        $id = $runs->create(MaintenanceKind::THEME);
        for ($step = 0; $step < 10 && $runs->runStatus($id) === MaintenanceRuns::OPEN; ++$step) {
            $runs->workStep($id, MaintenanceRuns::OPEN);
        }
        $run = $runs->present($runs->find($id) ?? []);
        static::assertSame([MaintenanceRuns::DONE, 3, 1, [1]], [$run['status'], $run['done'], $run['failed'], $run['failedShopIds']]);
    }

    public function testSitemap(): void
    {
        $generated = [];
        $exporter = static::createStub(SitemapExporterInterface::class);
        $exporter->method('generate')->willReturnCallback(static function (Shop $shop) use (&$generated): void {
            $generated[] = (int) $shop->getId();
        });
        $runs = $this->sitemapRuns($exporter);
        $id = $runs->create(MaintenanceKind::SITEMAP, 1);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        static::assertSame([MaintenanceRuns::DONE, [1]], [$runs->runStatus($id), $generated]);

        $exporter = static::createStub(SitemapExporterInterface::class);
        $exporter->method('generate')->willThrowException(new AlreadyLockedException('locked'));
        $runs = $this->sitemapRuns($exporter);
        $id = $runs->create(MaintenanceKind::SITEMAP, 1);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $this->expectException(ProblemException::class);
        $runs->workStep($id, MaintenanceRuns::OPEN);
    }

    public function testRunAndCronJobDoNotWorkAtTheSameTime(): void
    {
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $id = $this->runs()->create(MaintenanceKind::TOPSELLER);
        $lock = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        $lock->execute([MaintenanceKind::lock(MaintenanceKind::TOPSELLER)]);
        static::assertSame(1, (int) $lock->fetchColumn());
        try {
            static::assertFalse(MaintenanceKind::whileFree($this->connection(), MaintenanceKind::TOPSELLER, static fn () => static::fail('The cron job must wait')));
            $this->runs()->workStep($id, MaintenanceRuns::OPEN);
            static::fail('The run must wait');
        } catch (ProblemException $exception) {
            static::assertSame('busy', $exception->toArray()['code'] ?? null);
        } finally {
            $other->query('SELECT RELEASE_ALL_LOCKS()');
        }
    }

    /**
     * Creates the run through the API and works it off.
     *
     * @return array<string, mixed>
     */
    private function finish(string $kind, ?int $shopId = null): array
    {
        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => $kind] + ($shopId !== null ? ['shopId' => $shopId] : []));
        $this->work($run['id']);
        $run = $this->requestJson(200, 'GET', self::RUNS . '/' . $run['id']);
        static::assertSame('done', $run['status']);

        return $run;
    }

    private function work(int $id): void
    {
        for ($step = 0; $step < 1000 && $this->runs()->runStatus($id) === MaintenanceRuns::OPEN; ++$step) {
            static::assertGreaterThan(0, $this->runs()->workStep($id, MaintenanceRuns::OPEN));
            $this->getContainer()->get('models')->clear();
        }
    }

    /**
     * @param array<int, Response|ConnectException> $answers
     */
    private function pageTask(array $answers): PageWarmUpTask
    {
        $container = $this->getContainer();
        $events = new Enlight_Event_EventManager();

        return new PageWarmUpTask(
            $this->connection(),
            new MaintenanceShops($container, $this->connection(), $container->get('models')),
            $container->get('shopware_cache_warmer.url_provider_factory'),
            $container->get('config'),
            $events,
            $this->caches(),
            new PageRequests(new Client(['handler' => HandlerStack::create(new MockHandler($answers))]), $events, new NullLogger())
        );
    }

    private function sitemapRuns(SitemapExporterInterface $exporter): MaintenanceRuns
    {
        $container = $this->getContainer();
        $shops = new MaintenanceShops($container, $this->connection(), $container->get('models'));

        return new MaintenanceRuns($this->connection(), [new SitemapTask($shops, $container->get('models'), $exporter, static::createStub(SitemapLockInterface::class))]);
    }

    private function runs(): MaintenanceRuns
    {
        $runs = $this->getContainer()->get(MaintenanceRuns::class);
        static::assertInstanceOf(MaintenanceRuns::class, $runs);

        return $runs;
    }

    private function caches(): CacheCleaner
    {
        $caches = $this->getContainer()->get(CacheCleaner::class);
        static::assertInstanceOf(CacheCleaner::class, $caches);

        return $caches;
    }

    private function categoryPage(): string
    {
        $id = $this->connection()->fetchOne("SELECT id FROM s_categories WHERE active = 1 AND blog = 0 AND (external IS NULL OR external = '') AND path LIKE '%|3|%' ORDER BY id LIMIT 1");
        static::assertNotFalse($id);

        return 'sViewport=cat&sCategory=' . $id;
    }

    private function articlePage(): string
    {
        $id = $this->connection()->fetchOne('SELECT a.id FROM s_articles a JOIN s_articles_categories_ro ac ON ac.articleID = a.id AND ac.categoryID = 3 WHERE a.active = 1 ORDER BY a.id LIMIT 1');
        static::assertNotFalse($id);

        return 'sViewport=detail&sArticle=' . $id;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
