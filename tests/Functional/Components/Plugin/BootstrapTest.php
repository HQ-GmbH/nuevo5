<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-26; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Plugin;

use Enlight_Config;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Components\Plugin\fixtures\TestPlugin;
use Shopware_Components_Plugin_Bootstrap;

class BootstrapTest extends TestCase
{
    public function testInstantiation(): void
    {
        $expectedPluginName = 'Test';
        $pluginInstance = new TestPlugin($expectedPluginName);
        $pluginName = $pluginInstance->getName();
        static::assertSame($expectedPluginName, $pluginName);
    }

    /**
     * A plugin found for the first time comes with its place only, as in LegacyPluginInstaller::refreshPluginList().
     */
    public function testNewPluginHasNoUpdate(): void
    {
        $messages = [];
        set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        });
        try {
            $new = self::plugin(['source' => 'Community', 'path' => '/n5/']);
            $older = self::plugin(['source' => 'Community', 'version' => '1.9.0']);
            $unversioned = self::plugin(['source' => 'Community', 'version' => '']);
            $same = self::plugin(['source' => 'Community', 'version' => '2.0.0']);
        } finally {
            restore_error_handler();
        }

        static::assertSame([], $messages);
        static::assertSame(['2.0.0', null], [$new->Info()->get('version'), $new->Info()->get('updateVersion')]);
        static::assertSame(['1.9.0', '2.0.0'], [$older->Info()->get('version'), $older->Info()->get('updateVersion')]);
        static::assertSame('2.0.0', $unversioned->Info()->get('updateVersion'), 'known, but without a version so far');
        static::assertNull($same->Info()->get('updateVersion'));
    }

    /**
     * @param array<string, string> $info
     */
    private static function plugin(array $info): Shopware_Components_Plugin_Bootstrap
    {
        return new class('N5New', new Enlight_Config($info)) extends Shopware_Components_Plugin_Bootstrap {
            public function getInfo()
            {
                return ['version' => '2.0.0'];
            }
        };
    }
}
