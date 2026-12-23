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

namespace Shopware\Tests\Functional\Components\Plugin;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\Plugin\PluginRescue;
use Nuevo5\AdminApi\Plugin\PluginUpdateRecovery;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Commands\PluginUpdateCommand;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Models\Plugin\Plugin;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The console updates a plugin whose new files are in place already, and the shop does not start with them.
 */
class PluginUpdateRecoveryTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PLUGIN = 'N5Recovery';

    private const BROKEN = ['state' => 'failed', 'message' => 'Class "X" not found'];

    private PluginWorld $world;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->insert('s_core_plugins', [
            'name' => self::PLUGIN, 'label' => self::PLUGIN, 'namespace' => 'ShopwarePlugins', 'source' => '', 'active' => 1,
            'added' => '2026-12-22 10:00:00', 'installation_date' => '2026-12-22 10:00:00', 'version' => '1.0.0', 'update_version' => '1.1.0',
            'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1, 'capability_secure_uninstall' => 1,
        ]);
        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(self::PLUGIN, '1.0.0'));
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testKeptFilesComeBackAndThePluginStaysActive(): void
    {
        $this->upload('1.0.0');

        static::assertSame(PluginUpdateRecovery::RESTORED, $this->recovery(['state' => 'passed'])->recover(self::PLUGIN, self::failure()));

        static::assertSame(['active' => 1, 'version' => '1.0.0', 'update_version' => null], $this->row());
        static::assertStringContainsString('<version>1.0.0<', $this->manifest());
        static::assertCount(1, (array) glob($this->world->root . '/work/withdrawn/' . self::PLUGIN . '-*'), 'the new files are kept');
    }

    public function testWithoutFormerFilesThePluginIsSwitchedOff(): void
    {
        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(self::PLUGIN, '1.1.0'));

        static::assertSame(PluginUpdateRecovery::SWITCHED_OFF, $this->recovery(['state' => 'passed'])->recover(self::PLUGIN, self::failure()));

        static::assertSame(['active' => 0, 'version' => '1.0.0', 'update_version' => '1.1.0'], $this->row());
        static::assertStringContainsString('<version>1.1.0<', $this->manifest());
    }

    public function testFilesOfAnotherVersionAreNoWayBack(): void
    {
        $this->upload('0.9.0');

        static::assertSame(PluginUpdateRecovery::SWITCHED_OFF, $this->recovery(['state' => 'passed'])->recover(self::PLUGIN, self::failure()));
        static::assertStringContainsString('<version>1.1.0<', $this->manifest());
    }

    public function testFormerFilesTheShopDoesNotStartWithEither(): void
    {
        $this->upload('1.0.0');

        static::assertSame(PluginUpdateRecovery::SWITCHED_OFF, $this->recovery(self::BROKEN)->recover(self::PLUGIN, self::failure()));
        static::assertSame(['active' => 0, 'version' => '1.0.0', 'update_version' => null], $this->row(), 'the new files are gone, there is nothing to update to');
        static::assertStringContainsString('<version>1.0.0<', $this->manifest());
    }

    public function testAfterTheUpdateRanTheNewFilesStay(): void
    {
        $this->upload('1.0.0');

        $exception = new PluginLoadException(self::PLUGIN, PluginLoadException::ACTIVATE, 'Class "X" not found');
        static::assertSame(PluginUpdateRecovery::SWITCHED_OFF, $this->recovery(['state' => 'passed'])->recover(self::PLUGIN, $exception));
        static::assertStringContainsString('<version>1.1.0<', $this->manifest());
    }

    public function testAnInactivePluginIsLeftAlone(): void
    {
        $this->connection->update('s_core_plugins', ['active' => 0], ['name' => self::PLUGIN]);

        static::assertNull($this->recovery(['state' => 'passed'])->recover(self::PLUGIN, self::failure()));
        static::assertSame(['active' => 0, 'version' => '1.0.0', 'update_version' => '1.1.0'], $this->row());
    }

    public function testConsoleSaysWhatBecameOfThePlugin(): void
    {
        $plugin = static::createStub(Plugin::class);
        $plugin->method('getName')->willReturn(self::PLUGIN);
        $plugin->method('getActive')->willReturn(true);
        $plugin->method('getVersion')->willReturn('1.0.0');
        $plugin->method('getUpdateVersion')->willReturn('1.1.0');
        $installer = static::createStub(InstallerService::class);
        $installer->method('getPluginByName')->willReturn($plugin);
        $installer->method('updatePlugin')->willThrowException(self::failure());
        $container = static::createStub(Container::class);
        $container->method('get')->willReturnMap([
            [InstallerService::class, 1, $installer],
            [PluginUpdateRecovery::class, 1, $this->recovery(['state' => 'passed'])],
        ]);
        $command = new PluginUpdateCommand();
        $command->setContainer($container);
        $tester = new CommandTester($command);

        $this->upload('1.0.0');
        static::assertSame(1, $tester->execute(['plugin' => [self::PLUGIN], '--no-refresh' => true]));
        static::assertStringContainsString('Class "X" not found', $tester->getDisplay());
        static::assertStringContainsString('stays switched on in version 1.0.0', $tester->getDisplay());
        static::assertSame(1, $this->row()['active']);

        // No files are kept any more
        static::assertSame(1, $tester->execute(['plugin' => [self::PLUGIN], '--no-refresh' => true]));
        static::assertStringContainsString('is now switched off', $tester->getDisplay());
        static::assertStringContainsString('sw:plugin:activate ' . self::PLUGIN, $tester->getDisplay());
        static::assertSame(0, $this->row()['active']);
    }

    public function testTheShopHasTheService(): void
    {
        static::assertInstanceOf(PluginUpdateRecovery::class, $this->getContainer()->get(PluginUpdateRecovery::class));
    }

    /**
     * New files replace the present ones, which are kept as those of $formerVersion.
     */
    private function upload(string $formerVersion): void
    {
        $this->world->addPlugin('new', PluginWorld::files(self::PLUGIN, '1.1.0'));
        $this->world->directories()->replace($this->world->root . '/new', 'ShopwarePlugins', '', self::PLUGIN, $formerVersion);
    }

    /**
     * @param array<string, mixed> $report of the start with the former files
     */
    private function recovery(array $report): PluginUpdateRecovery
    {
        $records = new PluginRecords($this->connection);
        $directories = $this->world->directories();

        return new PluginUpdateRecovery(
            $records,
            $directories,
            new PluginRescue($records, $directories, $this->getContainer()->get(CacheCleaner::class)),
            $this->world->loadCheck($report),
            new NullLogger()
        );
    }

    private static function failure(): PluginLoadException
    {
        return new PluginLoadException(self::PLUGIN, PluginLoadException::UPDATE, 'Class "X" not found');
    }

    private function manifest(): string
    {
        return (string) file_get_contents($this->world->root . '/plugins/' . self::PLUGIN . '/plugin.xml');
    }

    /**
     * @return array{active: int, version: string|null, update_version: string|null}
     */
    private function row(): array
    {
        $row = $this->connection->fetchAssociative('SELECT active, version, update_version FROM s_core_plugins WHERE name = ?', [self::PLUGIN]);
        static::assertIsArray($row);

        return ['active' => (int) $row['active'], 'version' => $row['version'], 'update_version' => $row['update_version']];
    }
}
