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
use Nuevo5\AdminApi\Maintenance\MaintenanceCleanup;
use Nuevo5\AdminApi\Maintenance\MaintenanceJob;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\MaintenanceStage;
use Nuevo5\AdminApi\Maintenance\MaintenanceStep;
use Nuevo5\AdminApi\Maintenance\MaintenanceTask;
use Nuevo5\AdminApi\Maintenance\PageCache;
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

    /**
     * Same addresses as the functions of the core that the cron job uses.
     */
    public function testSeoUrls(): void
    {
        $connection = $this->connection();
        // The demo data also have addresses of articles that are not in the shop any more
        $delete = "DELETE FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=detail&sArticle=%' OR org_path LIKE 'sViewport=cat&sCategory=%'";
        $connection->executeStatement($delete);
        $this->getContainer()->get('seoindex')->registerShop(1);
        $modules = $this->getContainer()->get('modules');
        $modules->Categories()->baseId = 3;
        $table = $modules->RewriteTable();
        $table->baseSetup();
        $table->sCreateRewriteTableArticles('1900-01-01', 10000);
        $table->sCreateRewriteTableCategories();
        $select = "SELECT org_path, path FROM s_core_rewrite_urls WHERE subshopID = 1 AND main = 1 AND (org_path LIKE 'sViewport=detail&sArticle=%' OR org_path LIKE 'sViewport=cat&sCategory=%') ORDER BY org_path";
        $expected = $connection->fetchAllKeyValue($select);
        static::assertNotSame([], $expected);

        $connection->executeStatement($delete);
        $connection->executeStatement("INSERT INTO s_core_rewrite_urls (org_path, path, main, subshopID) VALUES ('sViewport=detail&sArticle=99999999', 'n5-left-over', 1, 1)");
        $notified = [];
        $this->getContainer()->get('events')->addListener('Shopware_CronJob_RefreshSeoIndex_CreateRewriteTable', static function ($arguments) use (&$notified): void {
            $notified[] = $arguments->get('shopContext')->getShop()->getId();
        });

        $this->signIn();
        $run = $this->finish(MaintenanceKind::SEO, 1);
        static::assertSame($run['total'], $run['done']);
        static::assertSame([1], $notified, 'plugins write their own URLs');
        static::assertSame($expected, $connection->fetchAllKeyValue($select));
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
        $orders = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_order WHERE status >= 0 ORDER BY id LIMIT 2'));
        static::assertCount(2, $orders);
        $connection->executeStatement('UPDATE s_order SET ordertime = NOW() WHERE id IN (?, ?)', $orders);
        foreach ([$articles[0], $articles[1], $articles[1]] as $position => $id) {
            $connection->insert('s_order_details', ['orderID' => $orders[intdiv($position, 2)], 'ordernumber' => 'n5', 'articleID' => $id, 'articleordernumber' => 'n5', 'name' => 'n5', 'quantity' => 1, 'price' => 1, 'modus' => 0]);
            $connection->insert('s_emarketing_lastarticles', ['articleID' => $id, 'sessionID' => 'n5-' . $position % 2, 'time' => '2026-12-01 00:00:00', 'userID' => 0, 'shopID' => 1]);
        }
        $connection->insert('s_order_details', ['orderID' => $orders[0], 'ordernumber' => 'n5', 'articleID' => $articles[2], 'articleordernumber' => 'n5', 'name' => 'n5', 'quantity' => 1, 'price' => 1, 'modus' => 0]);
        $connection->insert('s_emarketing_lastarticles', ['articleID' => $articles[2], 'sessionID' => 'n5-0', 'time' => '2026-12-01 00:00:00', 'userID' => 0, 'shopID' => 1]);

        $connection->executeStatement('DELETE FROM ' . $table);
        $this->getContainer()->get($service)->$method();
        $select = 'SELECT ' . $columns . ' FROM ' . $table . ' ORDER BY ' . $columns;
        $expected = $connection->fetchAllAssociative($select);
        static::assertNotSame([], $expected);

        // A wrong value and one of a deleted article
        $number = $kind === MaintenanceKind::SIMILAR ? 'viewed' : 'sales';
        $connection->executeStatement('UPDATE ' . $table . ' SET ' . $number . ' = 777');
        match ($kind) {
            MaintenanceKind::TOPSELLER => $connection->insert('s_articles_top_seller_ro', ['article_id' => 99999999, 'sales' => 5]),
            MaintenanceKind::SIMILAR => $connection->insert('s_articles_similar_shown_ro', ['article_id' => 99999999, 'related_article_id' => $articles[0], 'viewed' => 5, 'init_date' => '2026-01-01 00:00:00']),
            default => $connection->insert('s_articles_also_bought_ro', ['article_id' => 99999999, 'related_article_id' => $articles[0], 'sales' => 5]),
        };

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
        [$articleId, $categoryId] = [(int) $assigned['articleID'], (int) $assigned['categoryID']];
        $this->signIn();
        $clean = $this->requestJson(200, 'GET', self::RUNS . '/category-check');

        $connection->insert('s_articles_categories', ['articleID' => 99999999, 'categoryID' => $categoryId]);
        $connection->insert('s_articles_categories', ['articleID' => $articleId, 'categoryID' => 99999999]);
        $connection->executeStatement('DELETE FROM s_articles_categories_ro WHERE articleID = ? AND parentCategoryID = ?', [$articleId, $categoryId]);
        $connection->insert('s_articles_categories_ro', ['articleID' => $articleId, 'categoryID' => 99999999, 'parentCategoryID' => 99999999]);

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
        $connection->insert('s_articles_categories', ['articleID' => 99999998, 'categoryID' => $categoryId]);
        $this->work($run['id']);

        $run = $this->requestJson(200, 'GET', self::RUNS . '/' . $run['id']);
        static::assertSame(['done', $orphans], [$run['status'], $run['removed']]);
        static::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = 99999998'));
        $after = $this->requestJson(200, 'GET', self::RUNS . '/category-check');
        static::assertSame(1, $after['orphans']['total']);
        static::assertSame(0, $after['index']['missing']);
        static::assertNotFalse($connection->fetchOne('SELECT 1 FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ? AND parentCategoryID = ?', [$articleId, $categoryId, $categoryId]));
    }

    /**
     * An article missing only above its category and a wrong path are errors as well.
     */
    public function testTheCheckFindsWrongListsAboveTheCategory(): void
    {
        $connection = $this->connection();
        $shown = $connection->fetchAssociative(
            'SELECT ro.id, ro.articleID, ro.parentCategoryID, ro.categoryID, c.path
               FROM s_articles_categories_ro ro
               JOIN s_articles_categories ac ON ac.articleID = ro.articleID AND ac.categoryID = ro.parentCategoryID
               JOIN s_articles a ON a.id = ro.articleID
               JOIN s_categories c ON c.id = ro.parentCategoryID
              WHERE ro.categoryID <> ro.parentCategoryID ORDER BY ro.id LIMIT 1'
        );
        static::assertIsArray($shown);
        $elsewhere = $connection->fetchOne('SELECT id FROM s_categories WHERE parent IS NOT NULL AND id <> ? AND ? NOT LIKE CONCAT(\'%|\', id, \'|%\') ORDER BY id LIMIT 1', [$shown['parentCategoryID'], $shown['path']]);
        static::assertNotFalse($elsewhere);
        $this->signIn();
        $before = $this->requestJson(200, 'GET', self::RUNS . '/category-check')['index'];

        $connection->executeStatement('DELETE FROM s_articles_categories_ro WHERE id = ?', [$shown['id']]);
        $connection->insert('s_articles_categories_ro', ['articleID' => (int) $shown['articleID'], 'categoryID' => (int) $elsewhere, 'parentCategoryID' => (int) $shown['parentCategoryID']]);
        $connection->executeStatement("UPDATE s_categories SET path = '|99999999|' WHERE id = ?", [$shown['parentCategoryID']]);
        $check = $this->requestJson(200, 'GET', self::RUNS . '/category-check');
        static::assertSame([$before['missing'] + 1, $before['superfluous'] + 1, $before['paths'] + 1], [$check['index']['missing'], $check['index']['superfluous'], $check['index']['paths']]);

        $run = $this->requestJson(202, 'POST', self::RUNS, ['kind' => 'categories', 'orphans' => $check['orphans']['total']]);
        $this->work($run['id']);
        static::assertSame(['missing' => 0, 'superfluous' => 0, 'paths' => 0], $this->requestJson(200, 'GET', self::RUNS . '/category-check')['index']);
        static::assertSame($shown['path'], $connection->fetchOne('SELECT path FROM s_categories WHERE id = ?', [$shown['parentCategoryID']]));
    }

    /**
     * Orders and visits write single new values; they are no new calculation.
     */
    public function testLastUpdateIsTheOldestValue(): void
    {
        $connection = $this->connection();
        $articles = array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_articles ORDER BY id LIMIT 2'));
        $connection->executeStatement('DELETE FROM s_articles_top_seller_ro');
        $connection->executeStatement('DELETE FROM s_articles_similar_shown_ro');
        foreach (['2026-01-02 03:04:05', '2026-12-01 00:00:00'] as $index => $time) {
            $connection->insert('s_articles_top_seller_ro', ['article_id' => $articles[$index], 'sales' => 1, 'last_cleared' => $time]);
            $connection->insert('s_articles_similar_shown_ro', ['article_id' => $articles[$index], 'related_article_id' => $articles[1 - $index], 'viewed' => 1, 'init_date' => $time]);
        }
        $this->signIn();
        $dates = array_column($this->requestJson(200, 'GET', self::RUNS)['data'], 'lastUpdate', 'kind');
        static::assertSame(['2026-01-02 03:04:05', '2026-01-02 03:04:05'], [$dates['topseller'], $dates['similar-shown']]);
    }

    public function testACancelledRunCleansUp(): void
    {
        $task = new class() implements MaintenanceTask, MaintenanceCleanup {
            public int $cleaned = 0;

            /**
             * @var (callable(): void)|null
             */
            public $during;

            public function supports(string $kind): bool
            {
                return true;
            }

            public function stages(MaintenanceJob $job): array
            {
                return [new MaintenanceStage('a', 1), new MaintenanceStage('b', 1), new MaintenanceStage('c', 1)];
            }

            public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
            {
                if ($this->during !== null) {
                    ($this->during)();
                }

                return MaintenanceStep::complete();
            }

            public function cleanUp(): void
            {
                ++$this->cleaned;
            }
        };
        $runs = new MaintenanceRuns($this->connection(), [$task]);
        $id = $runs->create(MaintenanceKind::THEME);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $runs->cancel($id);
        $cleaned = [$task->cleaned];

        $id = $runs->create(MaintenanceKind::THEME);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $runs->cancel($id);
        $runs->cancel($id);
        $cleaned[] = $task->cleaned;

        // Cancelled while the first step is at work
        $id = $runs->create(MaintenanceKind::THEME);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $task->during = static fn () => $runs->cancel($id);
        $runs->workStep($id, MaintenanceRuns::OPEN);
        $cleaned[] = $task->cleaned;
        static::assertSame(MaintenanceRuns::CANCELLED, $runs->runStatus($id));
        static::assertSame([0, 1, 2], $cleaned, 'before any work, after a step, during a step');
    }

    public function testTheCacheCountsAsClearedOnlyIfItIs(): void
    {
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = Db::createPDO($config);
        $lock = $other->prepare('SELECT GET_LOCK(' . \sprintf(ShopLock::NAME, '?') . ', 0)');
        $lock->execute(['admin_api_clear_caches']);
        static::assertSame(1, (int) $lock->fetchColumn());
        try {
            PageCache::clear($this->caches());
            static::fail('The step must be repeated');
        } catch (ProblemException $exception) {
            static::assertSame('busy', $exception->toArray()['code'] ?? null);
        } finally {
            $other->query('SELECT RELEASE_ALL_LOCKS()');
        }
        PageCache::clear($this->caches());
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
        foreach ([$paths->getCssFilePath($shop, (string) $after), $paths->getJsFilePath($shop, (string) $after)] as $file) {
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

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
