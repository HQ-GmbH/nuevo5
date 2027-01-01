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

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Files of plugins: replacing, keeping the previous files, moving away and deleting (docs/backend/plugin-management.md).
 */
class PluginDirectoriesTest extends TestCase
{
    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testPathsAreBuiltFromKnownDirectoriesAndPlainNamesOnly(): void
    {
        $directories = $this->world->directories();

        static::assertSame($this->world->root . '/plugins/N5World', $directories->path('ShopwarePlugins', '', 'N5World'));
        static::assertSame($this->world->root . '/Community/Core/N5World', $directories->path('Core', 'Community', 'N5World'));
        static::assertNull($directories->path('Core', 'Unknown', 'N5World'));
        static::assertNull($directories->path('../Core', 'Community', 'N5World'));
        static::assertNull($directories->path('ShopwarePlugins', '', '../N5World'));
        static::assertNull($directories->path('ShopwarePlugins', '', "N5World\n"));
    }

    public function testReplacingKeepsThePreviousFilesAndRestoreBringsThemBack(): void
    {
        $directories = $this->world->directories();
        $this->world->addPlugin('plugins/N5World', ['N5World.php' => 'old', 'only-old.txt' => 'x']);
        $this->world->addPlugin('package', ['N5World.php' => 'new']);

        $directories->replace($this->world->root . '/package', 'ShopwarePlugins', '', 'N5World', '1.0.0');

        static::assertStringEqualsFile($this->world->root . '/plugins/N5World/N5World.php', 'new');
        static::assertFileDoesNotExist($this->world->root . '/plugins/N5World/only-old.txt');
        static::assertSame('1.0.0', $directories->previousVersion('ShopwarePlugins', '', 'N5World'));
        static::assertNull($directories->previousVersion('ProjectPlugins', '', 'N5World'));
        static::assertFileExists($this->world->root . '/work/.htaccess');
        static::assertSame([], glob($this->world->root . '/plugins/.nuevo5-*'), 'no temporary directory stays');

        $directories->restore('ShopwarePlugins', '', 'N5World');

        static::assertStringEqualsFile($this->world->root . '/plugins/N5World/N5World.php', 'old');
        static::assertFileExists($this->world->root . '/plugins/N5World/only-old.txt');
        static::assertNull($directories->previousVersion('ShopwarePlugins', '', 'N5World'));
    }

    public function testFilesKeepTheirPermissions(): void
    {
        $permissions = fn (string $file): int => (int) fileperms($this->world->root . '/plugins/N5World/' . $file) & 0777;
        $this->world->addPlugin('plugins/N5World', ['N5World.php' => 'old', 'bin/tool' => 'x', 'private.key' => 'x']);
        chmod($this->world->root . '/plugins/N5World/bin/tool', 0755);
        chmod($this->world->root . '/plugins/N5World/private.key', 0600);
        $this->world->addPlugin('package', ['N5World.php' => 'new']);

        $this->world->directories()->replace($this->world->root . '/package', 'ShopwarePlugins', '', 'N5World', '1.0.0');
        $this->world->directories()->restore('ShopwarePlugins', '', 'N5World');

        static::assertSame([0755 & ~umask(), 0600], [$permissions('bin/tool'), $permissions('private.key')]);
    }

    public function testNewLegacyPluginGetsItsDirectory(): void
    {
        $this->world->addPlugin('package', ['Bootstrap.php' => 'new']);
        $this->world->directories()->replace($this->world->root . '/package', 'Backend', 'Community', 'N5World', null);

        static::assertStringEqualsFile($this->world->root . '/Community/Backend/N5World/Bootstrap.php', 'new');
        static::assertNull($this->world->directories()->previousVersion('Backend', 'Community', 'N5World'));
    }

    public function testDeletingALinkedPluginKeepsTheTargetOfTheLink(): void
    {
        $this->world->write('elsewhere/N5World.php', 'x');
        symlink($this->world->root . '/elsewhere', $this->world->root . '/plugins/N5World');

        $this->world->directories()->remove('ShopwarePlugins', '', 'N5World');

        static::assertFalse(is_link($this->world->root . '/plugins/N5World'));
        static::assertFileExists($this->world->root . '/elsewhere/N5World.php');
    }

    public function testLinksInsideAPluginAreNotFollowed(): void
    {
        $this->world->write('elsewhere/file.txt', 'x');
        $this->world->addPlugin('plugins/N5World', ['N5World.php' => 'x']);
        symlink($this->world->root . '/elsewhere', $this->world->root . '/plugins/N5World/link');

        $this->world->directories()->remove('ShopwarePlugins', '', 'N5World');

        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/N5World');
        static::assertFileExists($this->world->root . '/elsewhere/file.txt');
    }

    public function testPluginsOfTheShopCannotBeDeleted(): void
    {
        $this->expectException(RuntimeException::class);
        try {
            $this->world->directories()->remove('Core', 'Default', 'Cron');
        } finally {
            static::assertFileExists($this->world->root . '/Default/Core/Cron/Bootstrap.php');
        }
    }

    public function testWithdrawMovesTheFilesOutOfThePluginDirectory(): void
    {
        $this->world->addPlugin('plugins/N5World', ['N5World.php' => 'x']);

        $target = $this->world->directories()->withdraw('ShopwarePlugins', '', 'N5World');

        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/N5World');
        static::assertFileExists($this->world->root . '/work/withdrawn/' . $target . '/N5World.php');
    }

    public function testUnknownPluginsAreThoseWithAMainFileOnly(): void
    {
        $this->world->addPlugin('plugins/N5World', ['N5World.php' => 'x']);
        $this->world->addPlugin('plugins/N5Known', ['N5Known.php' => 'x']);
        $this->world->addPlugin('plugins/NoPlugin', ['readme.txt' => 'x']);
        $this->world->addPlugin('plugins/.nuevo5-new-1', ['x.php' => 'x']);

        static::assertSame(['N5World'], array_column($this->world->directories()->unknown(['n5known']), 'name'));
        static::assertSame('N5World', $this->world->directories()->find('n5world')[0]['name']);
    }
}
