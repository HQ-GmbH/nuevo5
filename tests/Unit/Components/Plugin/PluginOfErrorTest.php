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

namespace Shopware\Tests\Unit\Components\Plugin;

use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Plugin;
use Enlight_Plugin_Namespace;
use Error;
use Nuevo5\Components\Plugin\PluginNotLoadableError;
use Nuevo5\Components\Plugin\PluginOfError;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The plugin an error comes from (docs/backend/plugin-management.md, "Notfall-Zugang").
 */
class PluginOfErrorTest extends TestCase
{
    private const DIRECTORIES = [
        'Default' => '/shop/engine/Shopware/Plugins/Default/',
        'Community' => '/shop/engine/Shopware/Plugins/Community/',
        'ShopwarePlugins' => '/shop/custom/plugins/',
    ];

    public function testPluginsAreKnownByTheirDirectory(): void
    {
        $finder = new PluginOfError(self::DIRECTORIES);

        static::assertSame('Old', $finder->ofFile('/shop/engine/Shopware/Plugins/Community/Frontend/Old/Bootstrap.php'));
        static::assertSame('Fresh', $finder->ofFile('/shop/custom/plugins/Fresh/Subscriber/Page.php'));
        foreach (['/shop/engine/Shopware/Plugins/Default/Core/Cron/Bootstrap.php', '/shop/engine/Shopware/Kernel.php', '/shop/custom/plugins/index.php', '/shop/engine/Shopware/Plugins/Community/Frontend/index.php', '/other/custom/plugins/Fresh/Fresh.php'] as $file) {
            static::assertNull($finder->ofFile($file), $file);
        }
    }

    public function testCallersCountOnlyOnRequest(): void
    {
        $directory = sys_get_temp_dir() . '/nuevo5_caller_' . bin2hex(random_bytes(6));
        $files = new Filesystem();
        $files->dumpFile($directory . '/shop.php', '<?php return static function (): void { throw new Error("n5"); };');
        $files->dumpFile($directory . '/plugins/Caller/Caller.php', '<?php (require __DIR__ . "/../../shop.php")();');
        $finder = new PluginOfError(['ShopwarePlugins' => $directory . '/plugins/']);

        try {
            require $directory . '/plugins/Caller/Caller.php';
            static::fail('No error');
        } catch (Error $error) {
            static::assertNull($finder->find($error, false));
            static::assertSame('Caller', $finder->find($error, true));
        } finally {
            $files->remove($directory);
        }
    }

    public function testListenerOfAPluginWithoutFilesNamesThePlugin(): void
    {
        $handler = new Enlight_Event_Handler_Plugin('n5', self::namespaceWithout(), null, 'onEvent');
        $handler->setPlugin('N5Gone');

        try {
            $handler->execute(new Enlight_Event_EventArgs());
            static::fail('The missing plugin was passed over');
        } catch (PluginNotLoadableError $error) {
            static::assertStringContainsString('"N5Gone"', $error->getMessage());
            static::assertSame('N5Gone', (new PluginOfError([]))->find($error, false));
        }
    }

    private static function namespaceWithout(): Enlight_Plugin_Namespace
    {
        $namespace = static::createStub(Enlight_Plugin_Namespace::class);
        $namespace->method('get')->willReturn(null);

        return $namespace;
    }
}
