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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Error;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Throwable;

/**
 * Deleting and uploading plugins in the classic plugin manager, with plugin directories of its own.
 */
class PluginInstallerTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PLUGIN = 'N5ClassicDelete';

    private PluginWorld $world;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->world = new PluginWorld();
        $this->useDirectories($this->world->directories());
        $this->connection->insert('s_core_plugins', [
            'name' => self::PLUGIN, 'label' => self::PLUGIN, 'namespace' => 'ShopwarePlugins', 'source' => '', 'active' => 0,
            'added' => '2026-12-22 10:00:00', 'version' => '1.0.0', 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1,
            'capability_secure_uninstall' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        $this->useDirectories(null);
        $this->getContainer()->get('models')->clear();
        $this->world->remove();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth(false);
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl(false);
        parent::tearDown();
    }

    public function testDeletesTheFilesAndTheEntry(): void
    {
        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(self::PLUGIN));

        static::assertTrue($this->delete());

        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/' . self::PLUGIN);
        static::assertSame(0, $this->entries());
    }

    public function testFilesBehindALinkStay(): void
    {
        $this->world->write('elsewhere/' . self::PLUGIN . '.php', '<?php');
        symlink($this->world->root . '/elsewhere', $this->world->root . '/plugins/' . self::PLUGIN);

        static::assertTrue($this->delete());

        static::assertFalse(is_link($this->world->root . '/plugins/' . self::PLUGIN));
        static::assertFileExists($this->world->root . '/elsewhere/' . self::PLUGIN . '.php');
        static::assertSame(0, $this->entries());
    }

    public function testLinksInsideThePluginAreNotFollowed(): void
    {
        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(self::PLUGIN));
        $this->world->write('elsewhere/kept.txt', 'x');
        symlink($this->world->root . '/elsewhere', $this->world->root . '/plugins/' . self::PLUGIN . '/data');

        static::assertTrue($this->delete());

        static::assertFileExists($this->world->root . '/elsewhere/kept.txt');
        static::assertDirectoryDoesNotExist($this->world->root . '/plugins/' . self::PLUGIN);
    }

    public function testAnEntryWithoutAPluginDirectoryCanBeDeleted(): void
    {
        $this->connection->update('s_core_plugins', ['namespace' => 'Frontend', 'source' => 'Former'], ['name' => self::PLUGIN]);

        static::assertTrue($this->delete());

        static::assertSame(0, $this->entries());
    }

    public function testAnInstalledPluginKeepsEverything(): void
    {
        $this->world->addPlugin('plugins/' . self::PLUGIN, PluginWorld::files(self::PLUGIN));
        $this->connection->update('s_core_plugins', ['installation_date' => '2026-12-22 10:00:00'], ['name' => self::PLUGIN]);
        $this->connection->insert('s_core_licenses', ['module' => self::PLUGIN, 'host' => 'example.org', 'label' => 'Test', 'license' => 'x', 'version' => '1', 'type' => 1, 'source' => 0, 'added' => '2026-12-22', 'active' => 1]);

        static::assertFalse($this->delete());

        static::assertDirectoryExists($this->world->root . '/plugins/' . self::PLUGIN);
        static::assertSame(1, $this->entries());
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_licenses WHERE module = ?', [self::PLUGIN]));
    }

    public function testFailedUpdateLeavesThePluginAsActiveAsBefore(): void
    {
        $this->connection->update('s_core_plugins', ['installation_date' => '2026-12-22 10:00:00', 'active' => 1, 'update_version' => '1.1.0'], ['name' => self::PLUGIN]);
        $active = fn (): int => (int) $this->connection->fetchOne('SELECT active FROM s_core_plugins WHERE name = ?', [self::PLUGIN]);

        static::assertSame('No update', $this->update(new RuntimeException('No update')));
        static::assertSame(1, $active());

        // An error in the code of the plugin is not hidden
        $buffers = ob_get_level();
        try {
            $this->update(new Error('Call to undefined function'));
            static::fail('The error must reach the error handler.');
        } catch (Error $error) {
            static::assertSame('Call to undefined function', $error->getMessage());
        }
        while (ob_get_level() > $buffers) {
            ob_end_clean();
        }
        static::assertSame(1, $active());

        // The shop does not start with the new files: off, and the message says so
        $message = $this->update(new PluginLoadException(self::PLUGIN, PluginLoadException::UPDATE, 'Class "X" not found'));
        static::assertStringContainsString('Class "X" not found', $message);
        static::assertStringContainsString((string) $this->getContainer()->get('snippets')->getNamespace('backend/plugin_manager/translation')->get('update_switched_off'), $message);
        static::assertSame(0, $active());

        static::assertSame('No update', $this->update(new RuntimeException('No update')));
        static::assertSame(0, $active(), 'never switched on by a failure');
    }

    public function testTheUploadRefersToTheNewBackend(): void
    {
        $this->dispatch('backend/PluginInstaller/upload');

        static::assertFalse($this->View()->getAssign('success'));
        static::assertStringContainsString('/plugin-upload', $this->View()->getAssign('message'));
    }

    private function delete(): bool
    {
        $this->Request()->setParam('technicalName', self::PLUGIN);
        $this->dispatch('backend/PluginInstaller/deletePlugin');

        return $this->View()->getAssign('success');
    }

    private function update(Throwable $failure): string
    {
        $container = $this->getContainer();
        $container->get('models')->clear();
        $shop = $container->get(InstallerService::class);
        $installer = static::createStub(InstallerService::class);
        $installer->method('updatePlugin')->willThrowException($failure);
        $container->set(InstallerService::class, $installer);
        try {
            $this->resetRequest()->resetResponse();
            $this->Request()->setParam('technicalName', self::PLUGIN);
            $this->dispatch('backend/PluginInstaller/update');
        } finally {
            $container->set(InstallerService::class, $shop);
        }
        static::assertFalse($this->View()->getAssign('success'));

        return (string) $this->View()->getAssign('message');
    }

    private function entries(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_plugins WHERE name = ?', [self::PLUGIN]);
    }

    /**
     * @param PluginDirectories|null $directories null: those of the shop again
     */
    private function useDirectories(?PluginDirectories $directories): void
    {
        $container = $this->getContainer();
        $container->reset(PluginDirectories::class);
        if ($directories !== null) {
            $container->set(PluginDirectories::class, $directories);
        }
    }
}
