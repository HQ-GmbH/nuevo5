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
use Nuevo5\AdminApi\Cache\CacheCleaner;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SitemapBundle\ConfigHandler\Database;
use Shopware\Models\Article\Article;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Throwable;

/**
 * Caches, production mode, performance settings and sitemap through the Admin API (docs/admin-api/caches.md).
 */
class CachesApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const SETTINGS = '/v1/performance/settings';

    private const URLS = '/v1/sitemap/custom-urls';

    private const EXCLUSIONS = '/v1/sitemap/exclusions';

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('caches');

        // Several rights open the endpoint for clearing
        $this->requestJson(403, 'POST', '/v1/caches/clear', ['caches' => ['search']]);
        $this->signInWithPrivileges(['performance' => ['read', 'update']]);
        $this->requestJson(403, 'POST', '/v1/caches/clear', ['caches' => ['search']]);
        foreach (CacheCleaner::RIGHTS as [$resource, $privilege]) {
            $this->signInWithPrivileges([$resource => [$privilege]]);
            static::assertSame(['search'], $this->requestJson(200, 'POST', '/v1/caches/clear', ['caches' => ['search']])['cleared']);
        }
    }

    public function testClearKeepsTheRunningRequestAndTheSession(): void
    {
        $this->signIn();
        $result = $this->requestJson(200, 'POST', '/v1/caches/clear', []);
        static::assertSame(['cleared' => CacheCleaner::SHOP, 'failed' => []], $result);
        static::assertSame('demo', $this->requestJson(200, 'GET', '/v1/me')['user']['username']);

        static::assertSame(['router', 'theme', 'http'], $this->requestJson(200, 'POST', '/v1/caches/clear', ['caches' => ['theme', 'router', 'theme']])['cleared']);
        $this->requestJson(200, 'GET', self::SETTINGS);
    }

    public function testClearChecksTheSelection(): void
    {
        $this->signIn();
        foreach ([[[], 'required'], [['config', 'all'], 'option'], ['config', 'type'], [['a' => 'config'], 'type']] as [$caches, $code]) {
            static::assertSame([['field' => 'caches', 'code' => $code]], $this->requestJson(422, 'POST', '/v1/caches/clear', ['caches' => $caches])['errors']);
        }
        $this->requestJson(400, 'POST', '/v1/caches/clear', ['cache' => ['config']]);
    }

    public function testOverviewAndChecks(): void
    {
        $this->signIn();
        $caches = $this->requestJson(200, 'GET', '/v1/caches')['data'];
        static::assertSame(['config', 'http', 'template', 'theme', 'hook-proxies', 'model-proxies', 'opcache'], array_column($caches, 'name'));
        foreach ($caches as $cache) {
            static::assertStringStartsNotWith('/', (string) $cache['directory']);
        }
        static::assertSame(['php', 'opcache', 'apcu'], array_column($this->requestJson(200, 'GET', '/v1/performance/checks')['data'], 'name'));
    }

    public function testProductionMode(): void
    {
        $this->signIn();
        static::assertTrue($this->requestJson(200, 'GET', '/v1/performance/mode')['available']);
        foreach ([true, true, false, true] as $active) {
            static::assertSame($active, $this->requestJson(200, 'PUT', '/v1/performance/mode', ['active' => $active])['active']);
            static::assertSame((int) $active, (int) $this->connection()->fetchOne('SELECT active FROM s_core_plugins WHERE name = ?', ['HttpCache']));
        }
        $this->requestJson(400, 'PUT', '/v1/performance/mode', ['active' => 1]);
        $this->requestJson(400, 'PUT', '/v1/performance/mode', []);
    }

    public function testShownSettingsCanBeSaved(): void
    {
        $this->signIn();
        $before = $this->requestJson(200, 'GET', self::SETTINGS);
        static::assertSame([], array_diff(array_column($before['fields'], 'group'), array_column($before['groups'], 'name')));
        static::assertCount(29, $before['fields'], 'all settings of the page exist');
        $values = array_column($before['fields'], 'value', 'name');
        // Empty until a cache server is entered
        unset($values['proxy']);

        $after = $this->requestJson(200, 'PUT', self::SETTINGS, [
            'changed' => $before['changed'],
            'values' => $values,
            'cacheTimes' => $before['httpCache']['cacheTimes'],
            'cacheExceptions' => $before['httpCache']['cacheExceptions'],
            'refreshPages' => false,
        ]);
        static::assertSame(array_column($before['fields'], 'value', 'name'), array_column($after['fields'], 'value', 'name'));
        static::assertSame($before['httpCache'], $after['httpCache']);
    }

    public function testSettingsAreStoredForTheCore(): void
    {
        $this->signIn();
        $rules = [['page' => 'frontend/detail', 'seconds' => 120], ['page' => 'widgets/lastArticles', 'seconds' => 0]];
        $saved = $this->save(1, [
            'values' => ['routercache' => 7200, 'topSellerRefreshStrategy' => 2, 'articlesperpage' => 24, 'proxy' => '127.0.0.1:8080, https://cache.example', 'minifyHtml' => true],
            'cacheTimes' => $rules,
            'cacheExceptions' => [['page' => 'widgets/checkout', 'tags' => ['checkout', 'slt']]],
        ]);
        static::assertSame($rules, $saved['httpCache']['cacheTimes']);

        static::assertSame('7200', $this->stored('routercache', 1));
        static::assertSame(2, $this->stored('topSellerRefreshStrategy', 1));
        static::assertSame('24', $this->stored('articlesperpage', 1));
        static::assertTrue($this->stored('minifyHtml', 1));
        static::assertSame('http://127.0.0.1:8080,https://cache.example', $this->stored('proxy', 1));
        static::assertSame("frontend/detail 120\nwidgets/lastArticles 0", $this->stored('cacheControllers', 1));
        static::assertSame('widgets/checkout checkout,slt', $this->stored('noCacheControllers', 1));

        // Back to the default: no own value
        $defaults = $saved['httpCache']['defaults'];
        $this->save(1, ['values' => ['routercache' => null], 'cacheTimes' => $defaults['cacheTimes']]);
        static::assertNull($this->stored('routercache', 1));
        static::assertNull($this->stored('cacheControllers', 1));
        static::assertNotNull($this->stored('noCacheControllers', 1));
    }

    public function testValuesOfOtherShopsStay(): void
    {
        $shop = $this->languageShop();
        $this->signIn();
        $this->save($shop, ['values' => ['alsoBoughtShow' => false]]);
        static::assertFalse($this->stored('alsoBoughtShow', $shop));

        $this->save(1, ['values' => ['similarViewedShow' => false, 'topSellerActive' => false]]);
        static::assertFalse($this->stored('alsoBoughtShow', $shop), 'saving the main shop keeps the value of the other shop');

        $fields = array_column($this->requestJson(200, 'GET', self::SETTINGS . '?shopId=' . $shop)['fields'], null, 'name');
        static::assertFalse($fields['alsoBoughtShow']['inherited']);
        static::assertFalse($fields['similarViewedShow']['value'], 'inherited from the main shop');
        static::assertTrue($fields['similarViewedShow']['inherited']);
        static::assertTrue($fields['topSellerActive']['readOnly'], 'applies to all shops');

        $current = $this->requestJson(200, 'GET', self::SETTINGS . '?shopId=' . $shop);
        $errors = $this->requestJson(422, 'PUT', self::SETTINGS . '?shopId=' . $shop, ['changed' => $current['changed'], 'values' => ['topSellerActive' => true], 'cacheTimes' => []])['errors'];
        static::assertSame([['field' => 'topSellerActive', 'code' => 'scope'], ['field' => 'cacheTimes', 'code' => 'scope']], $errors);
        $this->requestJson(400, 'GET', self::SETTINGS . '?shopId=99999');
    }

    public function testInvalidSettingsChangeNothing(): void
    {
        $this->signIn();
        $changed = $this->requestJson(200, 'GET', self::SETTINGS)['changed'];
        $errors = $this->requestJson(422, 'PUT', self::SETTINGS, ['changed' => $changed, 'values' => [
            'topSellerValidationTime' => 400, 'routercache' => 60, 'cachesearch' => 7200, 'topSellerRefreshStrategy' => 9, 'proxy' => 'ftp://x', 'unknown' => 1,
        ]])['errors'];
        static::assertSame(
            ['topSellerValidationTime' => 'max', 'routercache' => 'min', 'topSellerRefreshStrategy' => 'option', 'proxy' => 'invalid', 'unknown' => 'unknown'],
            array_column($errors, 'code', 'field')
        );
        static::assertSame($changed, $this->requestJson(200, 'GET', self::SETTINGS)['changed']);

        $this->save(1, ['values' => ['cachesearch' => 7200]]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::SETTINGS, ['changed' => $changed, 'values' => ['cachesearch' => 3600]])['code']);
        $this->requestJson(200, 'PUT', self::SETTINGS, ['changed' => $changed, 'force' => true, 'values' => ['cachesearch' => 3600], 'refreshPages' => false]);
    }

    public function testCustomUrls(): void
    {
        $this->signIn();
        $list = $this->requestJson(200, 'GET', self::URLS);
        $items = [
            ['url' => 'https://example.org/a', 'priority' => 0.7, 'changeFrequency' => 'weekly', 'lastModified' => null, 'shopId' => null],
            ['url' => 'https://example.org/b', 'priority' => 1, 'changeFrequency' => 'never', 'lastModified' => '2026-01-02 03:04:05', 'shopId' => 1],
        ];
        $saved = $this->requestJson(200, 'PUT', self::URLS, ['changed' => $list['changed'], 'items' => $items]);
        static::assertSame([0.7, 1.0], array_column($saved['items'], 'priority'), 'decimal numbers are kept');
        static::assertNotNull($saved['items'][0]['lastModified']);
        static::assertSame('2026-01-02 03:04:05', $saved['items'][1]['lastModified']);
        static::assertSame([null, 1], array_column($saved['items'], 'shopId'));
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::URLS, ['changed' => $list['changed'], 'items' => []])['code']);

        $bad = [
            ['url' => 'example.org', 'priority' => 5, 'changeFrequency' => 'weekly', 'lastModified' => null, 'shopId' => 99999],
            'text',
            ['url' => 'https://example.org/c', 'priority' => 0.55, 'changeFrequency' => 'sometimes', 'lastModified' => 'today', 'shopId' => null],
            ['url' => 'https://example.org/c', 'priority' => 0.5, 'changeFrequency' => 'daily', 'lastModified' => null, 'shopId' => null],
        ];
        $errors = array_column($this->requestJson(422, 'PUT', self::URLS, ['changed' => $saved['changed'], 'items' => $bad])['errors'], 'code', 'field');
        static::assertSame([
            'items.1' => 'type', 'items.0.url' => 'invalid', 'items.0.shopId' => 'not_found', 'items.0.priority' => 'max',
            'items.2.changeFrequency' => 'option', 'items.2.lastModified' => 'type', 'items.2.priority' => 'decimals', 'items.3.url' => 'duplicate',
        ], $errors);
        static::assertSame($saved, $this->requestJson(200, 'GET', self::URLS));
    }

    public function testExclusions(): void
    {
        $this->signIn();
        $this->connection()->insert('s_sitemap_exclude', ['resource' => 'plugin_page', 'identifier' => '7', 'shop_id' => null]);
        $list = $this->requestJson(200, 'GET', self::EXCLUSIONS);
        $foreign = array_values(array_filter($list['items'], static fn (array $item): bool => $item['type'] === 'other'));
        static::assertTrue($foreign[0]['locked']);

        $saved = $this->requestJson(200, 'PUT', self::EXCLUSIONS, ['changed' => $list['changed'], 'items' => [
            ['type' => 'article', 'all' => false, 'recordIds' => [3, 4], 'shopId' => 1],
            ['type' => 'blog-article', 'all' => true, 'recordIds' => [], 'shopId' => null],
        ]]);
        static::assertSame(['article', 'blog-article', 'other'], array_column($saved['items'], 'type'), 'entries of plugins stay');
        static::assertSame([[3, 4], [], [7]], array_column($saved['items'], 'recordIds'));
        static::assertSame('3,4', $this->connection()->fetchOne('SELECT identifier FROM s_sitemap_exclude WHERE resource = ?', [Article::class]));

        $errors = $this->requestJson(422, 'PUT', self::EXCLUSIONS, ['changed' => $saved['changed'], 'items' => [
            ['type' => 'article', 'all' => false, 'recordIds' => [], 'shopId' => null],
            ['type' => 'other', 'all' => true, 'recordIds' => [], 'shopId' => null],
            ['type' => 'category', 'all' => true, 'recordIds' => [1], 'shopId' => null],
        ]])['errors'];
        static::assertSame(['items.0.recordIds' => 'required', 'items.1.type' => 'option', 'items.2.recordIds' => 'invalid'], array_column($errors, 'code', 'field'));
    }

    /**
     * The classic module stores one row per record, so a long list has more rows than the API takes entries.
     */
    public function testRowsOfTheClassicModuleAreOneEntry(): void
    {
        $this->signIn();
        $ids = range(1, 1100);
        $rows = array_map(static fn (int $id): array => ['resource' => Article::class, 'identifier' => (string) $id, 'shopId' => null], $ids);
        $rows[] = ['resource' => Article::class, 'identifier' => '3', 'shopId' => 1];
        $rows[] = ['resource' => Article::class, 'identifier' => null, 'shopId' => 1];
        (new Database($this->connection()))->saveExcludedUrls($rows);

        $list = $this->requestJson(200, 'GET', self::EXCLUSIONS);
        static::assertSame([500, 500, 100, 1, 0], array_map(count(...), array_column($list['items'], 'recordIds')));
        static::assertSame([null, null, null, 1, 1], array_column($list['items'], 'shopId'));
        static::assertSame([false, false, false, false, true], array_column($list['items'], 'all'));

        $items = array_map(static fn (array $item): array => array_intersect_key($item, array_flip(['type', 'all', 'recordIds', 'shopId'])), $list['items']);
        $saved = $this->requestJson(200, 'PUT', self::EXCLUSIONS, ['changed' => $list['changed'], 'items' => $items]);
        static::assertSame($list['items'], $saved['items']);
        static::assertSame($ids, array_merge(...array_column(\array_slice($saved['items'], 0, 3), 'recordIds')));
    }

    /**
     * The classic module saves through the same handler: an invalid row must not empty the list.
     */
    public function testFailedSavingKeepsTheList(): void
    {
        $handler = new Database($this->connection());
        $row = ['url' => 'https://example.org/keep', 'priority' => 0.5, 'changeFreq' => 'weekly', 'lastMod' => null, 'shopId' => null];
        $handler->saveCustomUrls([$row]);
        try {
            $handler->saveCustomUrls([['shopId' => 999999] + $row]);
            static::fail('A shop that does not exist must be refused.');
        } catch (Throwable $exception) {
            static::assertStringContainsString('foreign key', $exception->getMessage());
        }
        static::assertSame(['https://example.org/keep'], $this->connection()->fetchFirstColumn('SELECT url FROM s_sitemap_custom'));
    }

    public function testSitemapOfTheShops(): void
    {
        $this->signIn();
        $shops = $this->requestJson(200, 'GET', '/v1/sitemap/shops')['data'];
        static::assertSame(1, $shops[0]['shopId']);
        static::assertStringEndsWith('/sitemap_index.xml', (string) $shops[0]['url']);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function save(int $shopId, array $body): array
    {
        $path = self::SETTINGS . '?shopId=' . $shopId;

        return $this->requestJson(200, 'PUT', $path, $body + ['changed' => $this->requestJson(200, 'GET', $path)['changed'], 'refreshPages' => false]);
    }

    private function stored(string $name, int $shopId): mixed
    {
        $value = $this->connection()->fetchOne('SELECT v.value FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ? AND v.shop_id = ?', [$name, $shopId]);

        return \is_string($value) ? unserialize($value, ['allowed_classes' => false]) : null;
    }

    private function languageShop(): int
    {
        $row = $this->connection()->fetchAssociative('SELECT * FROM s_core_shops WHERE id = 1');
        static::assertIsArray($row);
        unset($row['id']);
        $columns = implode('`, `', array_keys($row));
        $this->connection()->executeStatement(
            sprintf('INSERT INTO s_core_shops (`%s`) VALUES (%s)', $columns, implode(', ', array_fill(0, \count($row), '?'))),
            array_values(array_replace($row, ['main_id' => 1, 'name' => 'N5 Sprachshop', 'default' => 0]))
        );

        return (int) $this->connection()->lastInsertId();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
