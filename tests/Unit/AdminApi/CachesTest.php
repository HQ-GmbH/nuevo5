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

namespace Shopware\Tests\Unit\AdminApi;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Cache\CacheOverview;
use Nuevo5\AdminApi\Cache\TaggedCache;
use Nuevo5\AdminApi\Cache\ThemeFiles;
use Nuevo5\AdminApi\Performance\HttpCacheRules;
use Nuevo5\AdminApi\Performance\PerformanceFields;
use Nuevo5\AdminApi\Performance\PerformanceSettings;
use Nuevo5\AdminApi\Performance\SystemChecks;
use Nuevo5\Components\HttpCache\CacheServers;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\SitemapBundle\Struct\Url;
use Shopware\Components\CacheManager;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\TimestampPersistor;
use Zend_Cache;
use Zend_Cache_Backend;
use Zend_Cache_Backend_ExtendedInterface;
use Zend_Cache_Core;

/**
 * Caches, performance settings and sitemap (docs/backend/caches.md): rules without the database.
 */
class CachesTest extends TestCase
{
    public function testClearsInAFixedOrderAndGeneratedClassesLast(): void
    {
        $calls = [];
        $cleaner = $this->cleaner($this->cacheManager($calls));

        static::assertSame(['cleared' => ['config', 'template', 'http', 'proxy'], 'failed' => []], $cleaner->clear(['proxy', 'http', 'template', 'config']));
        static::assertSame(['clearConfigCache', 'clearTemplateCache', 'clearHttpCache', 'clearProxyCache', 'clearOpCache'], $calls);
    }

    public function testDefaultClearsWhatTheClassicMenuClears(): void
    {
        $calls = [];
        static::assertSame(['config', 'search', 'template', 'http', 'proxy'], $this->cleaner($this->cacheManager($calls))->clear()['cleared'] ?? null);
        static::assertNotContains('clearRewriteCache', $calls);
    }

    public function testOneFailedCacheDoesNotStopTheOthers(): void
    {
        $calls = [];
        $cleaner = $this->cleaner($this->cacheManager($calls, 'clearTemplateCache'));

        static::assertSame(['cleared' => ['config', 'http'], 'failed' => ['template']], $cleaner->clear(['config', 'template', 'http']));
    }

    public function testPagesKeptByACacheServerAreReported(): void
    {
        $calls = [];
        $cacheServers = static::createStub(CacheServers::class);
        $cacheServers->method('addresses')->willReturn(['http://127.0.0.1:6081']);
        $cacheServers->method('clearFailed')->willReturn(true);
        $cleaner = $this->cleaner($this->cacheManager($calls), true, $cacheServers);

        static::assertSame(['cleared' => ['config', 'proxy'], 'failed' => ['http']], $cleaner->clear(['config', 'http', 'proxy']));
    }

    public function testClearingAtTheSameTimeIsRefused(): void
    {
        $calls = [];
        static::assertNull($this->cleaner($this->cacheManager($calls), false)->clear());
        static::assertSame([], $calls);
    }

    public function testEmptySelectionClearsNothing(): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        $this->cleaner($this->cacheManager($calls))->clear([]);
    }

    public function testStorageWithoutTagsIsClearedCompletely(): void
    {
        foreach ([[false, []], [true, [Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, ['Shopware_Config']]]] as [$tags, $arguments]) {
            $backend = static::createStub(CacheBackendWithTags::class);
            $backend->method('getCapabilities')->willReturn(['tags' => $tags]);
            $calls = [];
            $cache = static::createStub(Zend_Cache_Core::class);
            $cache->method('getBackend')->willReturn($backend);
            $cache->method('clean')->willReturnCallback(static function (mixed ...$given) use (&$calls): bool {
                $calls[] = $given;

                return true;
            });

            TaggedCache::clean($cache, ['Shopware_Config']);

            // Without an argument, clean() removes everything; a stub also receives the defaults
            static::assertSame([$arguments === [] ? ['all', []] : $arguments], $calls);
        }
    }

    public function testAddressesInTheSitemapAreValidXml(): void
    {
        $url = static fn (string $address): string => (string) new Url($address, new DateTimeImmutable('2026-01-02'), 'weekly', 'custom', null, 0.7);

        $xml = simplexml_load_string($url('https://example.org/?a=1&b=2'));
        static::assertNotFalse($xml);
        static::assertSame('https://example.org/?a=1&b=2', (string) $xml->loc);
        static::assertSame('0.7', (string) $xml->priority);
        static::assertStringContainsString('?a=1&amp;b=2<', $url('https://example.org/?a=1&amp;b=2'), 'not escaped twice');
    }

    public function testThemeFilesInUseStayUntilTheNextTime(): void
    {
        $directory = sys_get_temp_dir() . '/n5_theme_' . bin2hex(random_bytes(6));
        mkdir($directory);
        $names = ['1700000000_' . md5('a') . '.css', '1700000000_' . md5('a') . '.js', '1600000000_' . md5('b') . '.css', '1600000000_' . md5('b') . '.js.tmp', '.gitkeep', 'config_1.json'];
        foreach ($names as $name) {
            file_put_contents($directory . '/' . $name, 'x');
        }
        $connection = static::createStub(Connection::class);
        $connection->method('fetchFirstColumn')->willReturn(['1']);
        $timestamps = $this->createMock(TimestampPersistor::class);
        $timestamps->method('getCurrentTimestamp')->willReturn('1700000000');
        $timestamps->expects(static::once())->method('updateTimestamp')->with(1, static::greaterThan(1700000000));
        $paths = static::createStub(PathResolver::class);
        $paths->method('getCacheDirectory')->willReturn($directory);

        (new ThemeFiles($connection, $timestamps, $paths))->renew();

        $left = array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
        foreach ($names as $name) {
            @unlink($directory . '/' . $name);
        }
        rmdir($directory);
        static::assertEqualsCanonicalizing(['.gitkeep', 'config_1.json', $names[0], $names[1]], $left);
    }

    public function testSizesInBytes(): void
    {
        static::assertSame(0, CacheOverview::bytes('0 B'));
        static::assertSame(1536, CacheOverview::bytes('1.5 KB'));
        static::assertSame(13107200, CacheOverview::bytes('12.5 MB'));
        static::assertNull(CacheOverview::bytes('many'));
        static::assertNull(CacheOverview::bytes(null));
    }

    public function testRulesOfTheHttpCache(): void
    {
        $stored = "frontend/listing 3600\r\nfrontend/detail  60\n\n widgets/index \nfrontend/listing/layout 0";
        $times = HttpCacheRules::readTimes($stored);
        static::assertSame([3600, 60, null, 0], array_column($times, 'seconds'), 'a broken line is shown, not dropped');
        static::assertSame([['page' => 'widgets/checkout', 'tags' => ['checkout', 'slt']]], HttpCacheRules::readExceptions('widgets/checkout checkout, slt'));
        static::assertSame([], HttpCacheRules::readTimes(null));

        $rows = [['page' => 'frontend/detail', 'seconds' => 60], ['page' => 'widgets/lastArticles', 'seconds' => 0]];
        static::assertSame(['value' => "frontend/detail 60\nwidgets/lastArticles 0", 'errors' => []], HttpCacheRules::writeTimes($rows, 'cacheTimes'));
        static::assertSame($rows, HttpCacheRules::readTimes(HttpCacheRules::writeTimes($rows, 'cacheTimes')['value']));

        $errors = HttpCacheRules::writeTimes([
            ['page' => 'detail', 'seconds' => 60],
            ['page' => 'frontend/detail', 'seconds' => -1],
            ['page' => 'Frontend/Detail', 'seconds' => 60],
            ['page' => "frontend/index\nfrontend/x", 'seconds' => 60],
            ['page' => 'frontend/blog', 'seconds' => null],
            'text',
        ], 'cacheTimes')['errors'];
        static::assertSame([
            ['field' => 'cacheTimes.0.page', 'code' => 'invalid'],
            ['field' => 'cacheTimes.1.seconds', 'code' => 'invalid'],
            ['field' => 'cacheTimes.2.page', 'code' => 'duplicate'],
            ['field' => 'cacheTimes.3.page', 'code' => 'invalid'],
            ['field' => 'cacheTimes.4.seconds', 'code' => 'invalid'],
            ['field' => 'cacheTimes.5', 'code' => 'type'],
        ], $errors);
        static::assertSame('cacheExceptions.0.tags', HttpCacheRules::writeExceptions([['page' => 'frontend/index', 'tags' => ['a b']]], 'cacheExceptions')['errors'][0]['field'] ?? null);
    }

    public function testAddressesOfTheCacheServer(): void
    {
        static::assertSame('', PerformanceSettings::proxyAddresses('  '));
        static::assertSame('http://127.0.0.1:8080,https://cache.example', PerformanceSettings::proxyAddresses('127.0.0.1:8080, https://cache.example,'));
        static::assertNull(PerformanceSettings::proxyAddresses('ftp://cache.example'));
        static::assertNull(PerformanceSettings::proxyAddresses('http://two words'));
    }

    public function testEveryFieldHasAKnownGroupAndTextsInBothLanguages(): void
    {
        $groups = array_column(PerformanceFields::groups('de_DE'), 'name');
        foreach (array_diff(PerformanceFields::names(), [PerformanceFields::HTTP_CACHE_TIMES, PerformanceFields::HTTP_CACHE_EXCEPTIONS]) as $name) {
            $german = PerformanceFields::describe($name, 'de_DE');
            $english = PerformanceFields::describe($name, 'en_GB');
            static::assertContains($german['group'], $groups, $name);
            static::assertIsString($german['label'], $name);
            static::assertIsString($english['label'], $name);
            static::assertNotSame($german['label'], $english['label'], $name);
            static::assertSame(\is_string($german['help'] ?? null), \is_string($english['help'] ?? null), $name);
        }
    }

    public function testPhpVersions(): void
    {
        static::assertSame(SystemChecks::ERROR, SystemChecks::phpStatus(80230));
        static::assertSame(SystemChecks::WARNING, SystemChecks::phpStatus(80300));
        static::assertSame(SystemChecks::OK, SystemChecks::phpStatus(80500));
    }

    /**
     * @param list<string> $calls names of the methods called, in their order
     */
    private function cacheManager(array &$calls, ?string $failing = null): CacheManager
    {
        $manager = static::createStub(CacheManager::class);
        foreach (['clearConfigCache', 'clearSearchCache', 'clearRewriteCache', 'clearTemplateCache', 'clearHttpCache', 'clearProxyCache', 'clearOpCache'] as $method) {
            $manager->method($method)->willReturnCallback(static function () use (&$calls, $method, $failing): void {
                $calls[] = $method;
                if ($method === $failing) {
                    throw new RuntimeException('/secret/path');
                }
            });
        }

        return $manager;
    }

    private function cleaner(CacheManager $manager, bool $free = true, ?CacheServers $cacheServers = null): CacheCleaner
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($free ? '1' : '0');
        $backend = static::createStub(CacheBackendWithTags::class);
        $backend->method('getCapabilities')->willReturn(['tags' => true]);
        $cache = static::createStub(Zend_Cache_Core::class);
        $cache->method('getBackend')->willReturn($backend);

        return new CacheCleaner(
            $connection,
            $manager,
            $cache,
            new ThemeFiles($connection, static::createStub(TimestampPersistor::class), static::createStub(PathResolver::class)),
            new NullLogger(),
            $cacheServers ?? static::createStub(CacheServers::class)
        );
    }
}

abstract class CacheBackendWithTags extends Zend_Cache_Backend implements Zend_Cache_Backend_ExtendedInterface
{
}
