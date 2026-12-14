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

use Doctrine\ORM\Repository\DefaultRepositoryFactory;
use FilesystemIterator;
use Nuevo5\Components\Cache\CacheFingerprint;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Components\DependencyInjection\Bridge\Cache as CacheBridge;
use Shopware\Components\Model\Configuration;
use Shopware\Components\ShopwareReleaseStruct;
use Zend_Cache_Backend_BlackHole;
use Zend_Cache_Core;

/**
 * Namespaces of the shared caches (APCu, Redis) must change after an update of the Composer packages or the core
 * models; otherwise PHP-FPM keeps reading the Doctrine metadata of the previous code state from APCu (HTTP 500 on
 * every page after the update from Doctrine ORM 2 to ORM 3).
 */
class CacheFingerprintTest extends TestCase
{
    private const RELEASE = ['version' => '___VERSION___', 'version_text' => '___VERSION_TEXT___', 'revision' => '___REVISION___'];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nuevo5-cache-fingerprint-' . bin2hex(random_bytes(6));
        $this->writeFile(CacheFingerprint::INSTALLED_PACKAGES_FILE, $this->installedPackages('3.8.0', 'aaa'));
        $this->writeFile('engine/Shopware/Models/Article/Article.php', '<?php class Article { public $id; }');
        $this->writeFile('engine/Shopware/Models/Order/Order.php', '<?php class Order { public $id; }');
        $this->writeFile('engine/Shopware/Components/Model/ModelEntity.php', '<?php abstract class ModelEntity {}');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->root);
    }

    public function testFingerprintIsStableForTheSameCode(): void
    {
        $fingerprint = CacheFingerprint::create($this->root, self::RELEASE);

        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $fingerprint);
        static::assertSame($fingerprint, CacheFingerprint::create($this->root . '/', self::RELEASE));
    }

    public function testFingerprintChangesWithTheDoctrineVersion(): void
    {
        $before = CacheFingerprint::create($this->root, self::RELEASE);

        $this->writeFile(CacheFingerprint::INSTALLED_PACKAGES_FILE, $this->installedPackages('3.8.1', 'bbb'));

        static::assertNotSame($before, CacheFingerprint::create($this->root, self::RELEASE));
    }

    public function testFingerprintChangesWithTheRootReference(): void
    {
        $before = CacheFingerprint::create($this->root, self::RELEASE);

        $this->writeFile(CacheFingerprint::INSTALLED_PACKAGES_FILE, $this->installedPackages('3.8.0', 'aaa', 'other-commit'));

        static::assertNotSame($before, CacheFingerprint::create($this->root, self::RELEASE));
    }

    public function testFingerprintChangesWithAModelFile(): void
    {
        $before = CacheFingerprint::create($this->root, self::RELEASE);

        $this->writeFile('engine/Shopware/Models/Article/Article.php', '<?php class Article { public $id; public $name; }');
        $changed = CacheFingerprint::create($this->root, self::RELEASE);
        static::assertNotSame($before, $changed);

        $this->writeFile('engine/Nuevo5/Components/Model/ModelMappingDriver.php', '<?php class ModelMappingDriver {}');
        static::assertNotSame($changed, CacheFingerprint::create($this->root, self::RELEASE));
    }

    public function testFingerprintIgnoresFilesOutsideTheModelDirectories(): void
    {
        $before = CacheFingerprint::create($this->root, self::RELEASE);

        $this->writeFile('engine/Shopware/Controllers/Frontend/Index.php', '<?php class Index {}');
        $this->writeFile('engine/Shopware/Models/README.txt', 'no PHP file');

        static::assertSame($before, CacheFingerprint::create($this->root, self::RELEASE));
    }

    public function testFingerprintChangesWithTheRelease(): void
    {
        $before = CacheFingerprint::create($this->root, self::RELEASE);

        static::assertNotSame($before, CacheFingerprint::create($this->root, ['revision' => '202612141200'] + self::RELEASE));
        static::assertNotSame($before, CacheFingerprint::create($this->root, ['version' => '1.0.0'] + self::RELEASE));
    }

    public function testFingerprintWithoutComposerMetadata(): void
    {
        unlink($this->root . '/' . CacheFingerprint::INSTALLED_PACKAGES_FILE);

        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', CacheFingerprint::create($this->root, self::RELEASE));
    }

    public function testDoctrinePackagesFingerprint(): void
    {
        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', CacheFingerprint::forDoctrinePackages());
        static::assertSame(CacheFingerprint::forDoctrinePackages(), CacheFingerprint::forDoctrinePackages());
    }

    public function testDoctrineNamespaceChangesWithTheFingerprint(): void
    {
        $first = $this->createConfiguration([], 'fingerprint-orm-2');
        $second = $this->createConfiguration([], 'fingerprint-orm-3');

        static::assertNotSame($first->getCacheNamespace(), $second->getCacheNamespace());
        static::assertSame($first->getCacheNamespace(), $this->createConfiguration([], 'fingerprint-orm-2')->getCacheNamespace());

        $cache = $second->getDoctrineCache();
        static::assertNotNull($cache);
        static::assertSame('dc2_' . $second->getCacheNamespace() . '_', $cache->getNamespace());
    }

    public function testDoctrineNamespaceWithoutKernelFingerprintUsesTheDoctrineVersions(): void
    {
        $withoutFingerprint = $this->createConfiguration([], '');

        static::assertSame(
            $this->createConfiguration([], CacheFingerprint::forDoctrinePackages())->getCacheNamespace(),
            $withoutFingerprint->getCacheNamespace()
        );
    }

    public function testCustomDoctrineNamespaceTakesPrecedence(): void
    {
        $first = $this->createConfiguration(['cacheNamespace' => 'my_shop'], 'fingerprint-orm-2');
        $second = $this->createConfiguration(['cacheNamespace' => 'my_shop'], 'fingerprint-orm-3');

        static::assertSame('my_shop', $first->getCacheNamespace());
        static::assertSame('my_shop', $second->getCacheNamespace());

        $cache = $second->getDoctrineCache();
        static::assertNotNull($cache);
        static::assertSame('dc2_my_shop_', $cache->getNamespace());
    }

    public function testZendCachePrefixChangesWithTheFingerprint(): void
    {
        $options = ['automatic_serialization' => true, 'cache_id_prefix' => md5('/var/cache/production____REVISION___')];

        $first = CacheBridge::applyCacheFingerprint($options, 'fingerprint-orm-2');
        $second = CacheBridge::applyCacheFingerprint($options, 'fingerprint-orm-3');

        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first['cache_id_prefix']);
        static::assertNotSame($options['cache_id_prefix'], $first['cache_id_prefix']);
        static::assertNotSame($first['cache_id_prefix'], $second['cache_id_prefix']);
        static::assertTrue($first['automatic_serialization']);
        static::assertSame($options, CacheBridge::applyCacheFingerprint($options, ''));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createConfiguration(array $options, string $fingerprint): Configuration
    {
        $cacheDir = $this->root . '/var/cache';
        $zendCache = new Zend_Cache_Core(['automatic_serialization' => true]);
        $zendCache->setBackend(new Zend_Cache_Backend_BlackHole());

        return new Configuration(
            $options + [
                'proxyDir' => $cacheDir . '/doctrine/proxies',
                'proxyNamespace' => 'Shopware\Proxies',
                'attributeDir' => $cacheDir . '/doctrine/attributes',
            ],
            $zendCache,
            new DefaultRepositoryFactory(),
            new ShopwareReleaseStruct('___VERSION___', '___VERSION_TEXT___', '___REVISION___'),
            $fingerprint
        );
    }

    private function installedPackages(string $ormVersion, string $ormReference, string $rootReference = 'root-commit'): string
    {
        return '<?php return ' . var_export([
            'root' => ['name' => 'hq-gmbh/nuevo5', 'reference' => $rootReference],
            'versions' => ['doctrine/orm' => ['pretty_version' => $ormVersion, 'reference' => $ormReference]],
        ], true) . ';';
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $path = $this->root . '/' . $relativePath;
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
