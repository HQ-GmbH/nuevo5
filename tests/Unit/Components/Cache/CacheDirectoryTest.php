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

namespace Shopware\Tests\Unit\Components\Cache;

use Nuevo5\Components\Cache\CacheDirectory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class CacheDirectoryTest extends TestCase
{
    private string $parent;

    private string $directory;

    protected function setUp(): void
    {
        $this->parent = sys_get_temp_dir() . '/cache_directory_' . bin2hex(random_bytes(6));
        $this->directory = $this->parent . '/production';
        mkdir($this->directory . '/templates/deep', 0777, true);
        file_put_contents($this->directory . '/templates/deep/file.php', 'x');
    }

    protected function tearDown(): void
    {
        chmod($this->parent, 0777);
        (new Filesystem())->remove($this->parent);
    }

    public function testClearLeavesAnEmptyDirectoryWithSubdirectories(): void
    {
        CacheDirectory::clear($this->directory . '/', ['proxies', 'doctrine/attributes']);

        static::assertSame(['doctrine', 'proxies'], $this->names($this->directory));
        static::assertDirectoryExists($this->directory . '/doctrine/attributes');
        static::assertSame(['production'], $this->names($this->parent));
    }

    public function testClearKeepsThePermissions(): void
    {
        chmod($this->directory, 0750);
        chmod($this->directory . '/templates', 0700);

        CacheDirectory::clear($this->directory, ['templates']);
        clearstatcache();

        static::assertSame(0750, fileperms($this->directory) & 07777);
        static::assertSame(0700, fileperms($this->directory . '/templates') & 07777);
    }

    public function testClearDeletesWhatAnInterruptedCallLeftBehind(): void
    {
        mkdir($this->parent . '/production_1.sw_bak/old', 0777, true);
        touch($this->parent . '/production_1.sw_bak', time() - 3600);
        mkdir($this->parent . '/production_2.new.sw_bak');
        touch($this->parent . '/production_2.new.sw_bak', time() - 3600);
        mkdir($this->parent . '/production_3.new.sw_bak');
        mkdir($this->parent . '/production_4.sw_bak');

        CacheDirectory::clear($this->directory);

        // The last ones can belong to a call that is running right now
        static::assertSame(['production', 'production_3.new.sw_bak', 'production_4.sw_bak'], $this->names($this->parent));
    }

    public function testClearKeepsALink(): void
    {
        rename($this->directory, $this->parent . '/target');
        symlink($this->parent . '/target', $this->directory);
        chmod($this->parent . '/target', 0770);

        CacheDirectory::clear($this->directory, ['proxies']);
        clearstatcache();

        static::assertTrue(is_link($this->directory));
        static::assertSame(['proxies'], $this->names($this->parent . '/target'));
        static::assertSame(0770, fileperms($this->parent . '/target/proxies') & 07777);
    }

    public function testClearDoesNotFollowLinksInTheDirectory(): void
    {
        mkdir($this->parent . '/other');
        touch($this->parent . '/other/file');
        symlink($this->parent . '/other', $this->directory . '/link');

        CacheDirectory::clear($this->directory);

        static::assertSame([], $this->names($this->directory));
        static::assertFileExists($this->parent . '/other/file');
    }

    public function testClearWithoutPermissionForTheParentDirectory(): void
    {
        chmod($this->parent, 0555);

        CacheDirectory::clear($this->directory, ['proxies']);

        static::assertSame(['proxies'], $this->names($this->directory));
    }

    public function testClearIgnoresAMissingDirectory(): void
    {
        CacheDirectory::clear($this->parent . '/missing', ['proxies']);

        static::assertSame(['production'], $this->names($this->parent));
    }

    public function testEnsure(): void
    {
        static::assertTrue(CacheDirectory::ensure($this->directory . '/a/b/c'));
        static::assertTrue(CacheDirectory::ensure($this->directory . '/a/b/c'));
        static::assertTrue(CacheDirectory::isWritable($this->directory . '/a/b/c'));
        static::assertFalse(CacheDirectory::ensure($this->directory . '/templates/deep/file.php/x'));
    }

    /**
     * @return list<string>
     */
    private function names(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }
}
