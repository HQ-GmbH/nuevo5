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

namespace Shopware\Tests\Unit\Components\Cache;

use Nuevo5\Components\Cache\CacheMark;
use Nuevo5\Components\Cache\GeneralCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\CacheManager;
use Shopware\Components\DependencyInjection\Bridge\Cache;
use Shopware\Components\ShopwareReleaseStruct;
use Symfony\Component\Filesystem\Filesystem;
use Zend_Cache;
use Zend_Cache_Backend_BlackHole;
use Zend_Db_Table_Abstract;
use Zend_Locale_Data;

class CacheMarkTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-cache-mark-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testMarkStaysUntilItIsRenewed(): void
    {
        $mark = CacheMark::read($this->directory);
        static::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $mark);
        static::assertSame($mark, CacheMark::read($this->directory));

        $renewed = CacheMark::renew($this->directory);
        static::assertNotSame($mark, $renewed);
        static::assertSame($renewed, CacheMark::forApcu($this->directory));
        static::assertCount(1, glob($this->directory . '/*') ?: []);
    }

    public function testDeletedOrDamagedMarkIsReplaced(): void
    {
        $mark = CacheMark::read($this->directory);
        (new Filesystem())->remove($this->directory);
        $second = CacheMark::read($this->directory);
        static::assertNotSame($mark, $second);

        file_put_contents($this->directory . '/cache-mark', '../x');
        static::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', CacheMark::read($this->directory));
    }

    public function testNoDirectory(): void
    {
        static::assertSame('', CacheMark::read(''));
        static::assertSame('', CacheMark::renew(''));
        static::assertFalse(CacheMark::isNewForConsole(''));
    }

    public function testConsoleSeesEveryChangeOnce(): void
    {
        static::assertTrue(CacheMark::isNewForConsole($this->directory));
        static::assertFalse(CacheMark::isNewForConsole($this->directory));
        CacheMark::renew($this->directory);
        static::assertTrue(CacheMark::isNewForConsole($this->directory));
        static::assertFalse(CacheMark::isNewForConsole($this->directory));
    }

    /**
     * @param list<string> $tags
     */
    #[DataProvider('cleaning')]
    public function testClearingTheSettingsRenewsTheMark(string $mode, array $tags, bool $renewed): void
    {
        $cache = new GeneralCache([], $this->directory);
        $cache->setBackend(new Zend_Cache_Backend_BlackHole());
        $mark = CacheMark::read($this->directory);

        $cache->clean($mode, $tags);

        static::assertSame($renewed, CacheMark::read($this->directory) !== $mark);
    }

    /**
     * @return array<string, array{string, list<string>, bool}>
     */
    public static function cleaning(): array
    {
        return [
            'all' => [Zend_Cache::CLEANING_MODE_ALL, [], true],
            'settings' => [Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, [CacheManager::ITEM_TAG_CONFIG, CacheManager::ITEM_TAG_PLUGIN], true],
            'other entries' => [Zend_Cache::CLEANING_MODE_MATCHING_TAG, [CacheManager::ITEM_TAG_SEARCH], false],
            'expired' => [Zend_Cache::CLEANING_MODE_OLD, [], false],
        ];
    }

    /**
     * The web server with APCu has changed a setting: the command line must not use its copy in the files.
     */
    public function testConsoleForgetsOldSettings(): void
    {
        try {
            $cache = $this->createCache('File');
            $cache->save('old', 'setting', [CacheManager::ITEM_TAG_CONFIG]);
            $cache->save('kept', 'other', ['other']);
            static::assertSame('old', $this->createCache('File')->load('setting'));

            CacheMark::renew($this->directory);

            static::assertFalse($this->createCache('File')->load('setting'));
            static::assertSame('kept', $this->createCache('File')->load('other'));
        } finally {
            Zend_Locale_Data::removeCache();
            Zend_Db_Table_Abstract::setDefaultMetadataCache();
        }
    }

    public function testOnlyApcuHasTheMarkInItsIds(): void
    {
        if (!\extension_loaded('apcu')) {
            static::markTestSkipped('Needs the extension APCu.');
        }
        try {
            $plain = $this->createCache('File')->getOption('cache_id_prefix');
            static::assertSame($plain . '_' . CacheMark::read($this->directory) . '_', $this->createCache('Apcu')->getOption('cache_id_prefix'));
        } finally {
            Zend_Locale_Data::removeCache();
            Zend_Db_Table_Abstract::setDefaultMetadataCache();
        }
    }

    private function createCache(string $backend): GeneralCache
    {
        $cache = (new Cache())->factory(
            $backend,
            ['automatic_serialization' => true, 'cache_id_prefix' => 'test'],
            $backend === 'File' ? ['cache_dir' => $this->directory . '/general'] : [],
            new ShopwareReleaseStruct('', '', ''),
            'fingerprint',
            $this->directory
        );
        static::assertInstanceOf(GeneralCache::class, $cache);

        return $cache;
    }
}
