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

namespace Shopware\Tests\Unit\Components\DependencyInjection;

use Nuevo5\Components\DependencyInjection\ContainerCache;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\ReflectionClassResource;
use Symfony\Component\Filesystem\Filesystem;

class ContainerCacheTest extends TestCase
{
    private string $directory;

    private string $source;

    private ContainerCache $cache;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/container-cache-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        $this->source = $this->directory . '/services.xml';
        file_put_contents($this->source, 'source');
        touch($this->source, time() - 100);
        $this->cache = new ContainerCache($this->directory . '/Container.php', true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testFreshWithoutReadingTheDescription(): void
    {
        static::assertFalse($this->cache->isFresh());
        $this->write();
        file_put_contents($this->directory . '/Container.php.meta', 'broken');

        static::assertTrue($this->cache->isFresh());
        $list = include $this->directory . '/Container.php.files.php';
        static::assertSame([$this->source], $list['files']);
        static::assertContains(__FILE__, $list['classes']);
        static::assertContains((new ReflectionClass(TestCase::class))->getFileName(), $list['classes'], 'parent class');
    }

    public function testNewerFileIsDecidedBySymfony(): void
    {
        $this->write();
        touch($this->source, time() + 100);
        clearstatcache();

        static::assertFalse($this->cache->isFresh());
    }

    public function testMissingClassFileIsNotFresh(): void
    {
        $this->write();
        $class = $this->directory . '/Removed.php';
        file_put_contents($this->directory . '/Container.php.files.php', '<?php return ' . var_export(['files' => [$this->source], 'classes' => [$class]], true) . ';');
        file_put_contents($this->directory . '/Container.php.meta', serialize([new FileResource($this->source), new FileResource(__FILE__)]));
        touch($this->directory . '/Container.php', filemtime(__FILE__) - 100);
        touch($this->source, filemtime(__FILE__) - 200);
        clearstatcache();

        static::assertFalse($this->cache->isFresh());
    }

    public function testClassFilesAreCheckedEveryTwoSeconds(): void
    {
        if (!\function_exists('apcu_enabled') || !apcu_enabled()) {
            static::markTestSkipped('Without APCu every request checks all files');
        }
        $this->write();
        touch($this->directory . '/Container.php', filemtime(__FILE__) + 100);
        clearstatcache();
        static::assertTrue($this->cache->isFresh());
        $key = 'nuevo5-container-' . filemtime($this->directory . '/Container.php') . '-' . $this->directory . '/Container.php';
        static::assertTrue(apcu_exists($key));
        static::assertSame(2, apcu_key_info($key)['ttl'] ?? null);
        apcu_delete($key);
    }

    public function testNewerClassFileWithTheSameSignatureStaysFresh(): void
    {
        $this->write();
        touch($this->directory . '/Container.php', filemtime(__FILE__) - 100);
        touch($this->source, filemtime(__FILE__) - 200);
        clearstatcache();

        static::assertTrue($this->cache->isFresh());
    }

    public function testMissingFileIsNotFresh(): void
    {
        $this->write();
        unlink($this->source);
        clearstatcache();

        static::assertFalse($this->cache->isFresh());
    }

    /**
     * E.g. the extension.json that many plugins do not have.
     */
    public function testExistenceOfFilesIsPartOfTheList(): void
    {
        $missing = $this->directory . '/missing';
        $present = $this->directory . '/present';
        touch($present);
        $write = function () use ($missing, $present): void {
            $this->cache->write('<?php', [new FileResource($this->source), new FileExistenceResource($missing), new FileExistenceResource($present)]);
            clearstatcache();
        };

        $write();
        $list = include $this->directory . '/Container.php.files.php';
        static::assertSame([$missing => false, $present => true], $list['existence']);
        $description = (string) file_get_contents($this->directory . '/Container.php.meta');
        file_put_contents($this->directory . '/Container.php.meta', 'broken');
        static::assertTrue($this->cache->isFresh(), 'without reading the description');
        file_put_contents($this->directory . '/Container.php.meta', $description);

        touch($missing);
        // Symfony remembers its answers for the time of the cache
        touch($this->directory . '/Container.php', time() + 5);
        clearstatcache();
        static::assertFalse($this->cache->isFresh(), 'a file has appeared');

        unlink($missing);
        $write();
        static::assertTrue($this->cache->isFresh());
        unlink($present);
        touch($this->directory . '/Container.php', time() + 10);
        clearstatcache();
        static::assertFalse($this->cache->isFresh(), 'a file is gone');
    }

    public function testOtherResourcesAreLeftToSymfony(): void
    {
        $this->write();
        $folder = $this->directory . '/folder';
        mkdir($folder);
        touch($folder, time() - 100);
        $this->cache->write('<?php', [new FileResource($this->source), new DirectoryResource($folder)]);
        static::assertFileDoesNotExist($this->directory . '/Container.php.files.php');
        static::assertTrue($this->cache->isFresh());

        touch($folder . '/appears', time() + 100);
        // Symfony remembers its answers for the time of the cache
        touch($this->directory . '/Container.php', time() + 5);
        clearstatcache();
        static::assertFalse($this->cache->isFresh());
    }

    private function write(): void
    {
        $this->cache->write('<?php', [new FileResource($this->source), new ReflectionClassResource(new ReflectionClass(self::class))]);
        clearstatcache();
    }
}
