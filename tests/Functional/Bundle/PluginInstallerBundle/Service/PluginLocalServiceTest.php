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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Bundle\PluginInstallerBundle\Service;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Bundle\PluginInstallerBundle\Context\BaseRequest;
use Shopware\Bundle\PluginInstallerBundle\Context\ListingRequest;
use Shopware\Bundle\PluginInstallerBundle\Context\PluginsByTechnicalNameRequest;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginLocalService;
use Shopware\Bundle\PluginInstallerBundle\Struct\PluginStruct;
use Shopware\Bundle\PluginInstallerBundle\Struct\StructHydrator;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class PluginLocalServiceTest extends TestCase
{
    use ContainerTrait;

    public function testGetPlugins(): void
    {
        $installerService = static::createStub(InstallerService::class);
        $installerService->method('getPluginPath')->willReturn('plugin/path');
        $pluginLocalService = new PluginLocalService(
            $this->getContainer()->get(Connection::class),
            $this->getContainer()->get(StructHydrator::class),
            $this->getContainer()->getParameter('shopware.app.rootDir'),
            $installerService,
            $this->getContainer()->get('front')
        );

        $iteratePluginsMethod = (new ReflectionClass(PluginLocalService::class))->getMethod('iteratePlugins');

        $pluginData = [
            [
                'name' => 'SwagTest',
                'changes' => json_encode([
                    '1.1.0' => [
                        'de' => [
                            0 => '',
                        ],
                        'en' => [
                            0 => '',
                        ],
                    ],
                    '1.0.0' => [
                        'de' => [
                            0 => 'Erstveröffentlichung',
                        ],
                        'en' => [
                            0 => 'First release',
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
            ],
        ];

        $context = new BaseRequest('en', '5.7.3');
        $pluginStructs = $iteratePluginsMethod->invoke($pluginLocalService, $pluginData, $context);

        $pluginStruct = $pluginStructs['swagtest'];
        static::assertInstanceOf(PluginStruct::class, $pluginStruct);

        $changelog = $pluginStruct->getChangelog();
        static::assertSame('1.1.0', $changelog[0]['version']);
        static::assertSame('', $changelog[0]['text']);
        static::assertSame('1.0.0', $changelog[1]['version']);
        static::assertStringContainsString('First release', $changelog[1]['text']);
    }

    public function testGetExistingPlugin(): void
    {
        $pluginLocalService = $this->getContainer()->get(PluginLocalService::class);
        $context = new PluginsByTechnicalNameRequest('', '', ['SwagUpdate']);

        $plugin = $pluginLocalService->getPlugin($context);
        static::assertInstanceOf(PluginStruct::class, $plugin);
    }

    public function testGetNonExistingPlugin(): void
    {
        $pluginLocalService = $this->getContainer()->get(PluginLocalService::class);
        $context = new PluginsByTechnicalNameRequest('', '', ['FooBar']);

        $plugin = $pluginLocalService->getPlugin($context);
        static::assertNull($plugin);
    }

    public function testListingIsSortedByKnownColumns(): void
    {
        $labels = array_map(static fn (PluginStruct $plugin): string => $plugin->getTechnicalName(), $this->getListing([['property' => 'technical_name', 'direction' => 'DESC']]));
        $expected = $this->getContainer()->get(Connection::class)->fetchFirstColumn('SELECT name FROM s_core_plugins ORDER BY name DESC');
        static::assertGreaterThan(1, \count($labels));
        static::assertSame(array_values(array_intersect($expected, $labels)), array_values($labels));
    }

    public function testInstalledPluginsComeFirst(): void
    {
        $plugins = array_values($this->getListing([
            ['property' => 'installation_date IS NULL', 'direction' => 'ASC'],
            ['property' => 'name', 'direction' => 'ASC'],
        ]));
        $installed = array_map(static fn (PluginStruct $plugin): bool => $plugin->getInstallationDate() !== null, $plugins);
        $expected = $installed;
        rsort($expected);

        static::assertContains(true, $installed);
        static::assertSame($expected, $installed);
    }

    public function testListingIgnoresUnknownSortings(): void
    {
        $sortings = [
            ['property' => 'unknown', 'direction' => 'ASC'],
            ['property' => 'plugin.name, 1', 'direction' => 'ASC'],
            ['property' => ['name'], 'direction' => 'ASC'],
            ['direction' => 'ASC'],
        ];

        static::assertSame(
            array_keys($this->getListing([['property' => 'name', 'direction' => 'ASC']])),
            array_keys($this->getListing([...$sortings, ['property' => 'name', 'direction' => 'ASC, 1']]))
        );
    }

    /**
     * @param array<mixed> $sortings
     *
     * @return array<PluginStruct>
     */
    private function getListing(array $sortings): array
    {
        return $this->getContainer()->get(PluginLocalService::class)->getListing(new ListingRequest('en_GB', '5.7.20', 0, 500, [], $sortings))->getPlugins();
    }
}
