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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Plugin\PluginDependencies;
use Nuevo5\AdminApi\Plugin\PluginDirectories;
use Nuevo5\AdminApi\Plugin\PluginRecords;
use Nuevo5\AdminApi\SystemCheck\Check\PluginControllers;
use Nuevo5\AdminApi\SystemCheck\Check\PluginFindings;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Check of the plugins (docs/backend/system-check.md), with plugins in a directory of its own.
 */
class PluginFindingsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5-plugins-' . bin2hex(random_bytes(6));
        // The other plugins of the database have no files here
        $this->getContainer()->get(Connection::class)->executeStatement("DELETE FROM s_core_plugins WHERE source <> 'Default'");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testFindsPluginsThatCannotWork(): void
    {
        $this->plugin('N5Gone', files: false);
        $this->plugin('N5GoneOff', active: 0, files: false);
        $this->plugin('N5NotInstalled', active: 0, installedAt: null, files: false);
        $this->plugin('N5Safe', safeMode: 1);
        $this->plugin('N5Update', updateVersion: '1.1.0');
        $this->plugin('N5Off', active: 0);
        // HttpCache belongs to the shop and cannot be switched on or off in the plugin manager
        $this->getContainer()->get(Connection::class)->update('s_core_plugins', ['active' => 1], ['name' => 'HttpCache']);
        $this->plugin('N5Needs', requires: ['N5Fine', 'HttpCache', 'N5Off', 'N5Absent']);
        $this->plugin('N5Fine');

        $connection = $this->getContainer()->get(Connection::class);
        $records = new PluginRecords($connection);
        $directories = new PluginDirectories(['ShopwarePlugins' => $this->directory], $this->directory . '/.work');
        $found = [];
        foreach ((new PluginFindings($records, $directories, new PluginDependencies($records, $directories)))->findings() as $finding) {
            $found[] = $finding->severity->value . ' ' . $finding->code . ' ' . $finding->label;
        }
        static::assertEqualsCanonicalizing([
            'error files_missing N5Gone',
            'hint files_missing_inactive N5GoneOff',
            'warning safe_mode N5Safe',
            'hint update_open N5Update',
            'warning required_inactive N5Needs → N5Off',
            'warning required_missing N5Needs → N5Absent',
        ], $found);
    }

    public function testNamesControllersWithoutARight(): void
    {
        foreach (['N5Open' => 1, 'N5OpenOff' => 0] as $name => $active) {
            $this->plugin($name, active: $active);
            foreach (['Controllers/Backend', 'vendor/acme'] as $directory) {
                (new Filesystem())->dumpFile(
                    $this->directory . '/' . $name . '/' . $directory . '/N5OpenList.php',
                    '<?php throw new RuntimeException("executed"); class Shopware_Controllers_Backend_' . ($directory === 'vendor/acme' ? 'N5Vendor' : 'N5OpenList') . ' extends Shopware_Controllers_Backend_ExtJs { public function saveAction() { $this->a(); } }'
                );
            }
        }
        $connection = $this->getContainer()->get(Connection::class);
        $check = new PluginControllers(new PluginRecords($connection), new PluginDirectories(['ShopwarePlugins' => $this->directory], $this->directory . '/.work'), $connection);
        $labels = static fn (): array => array_map(static fn (CheckFinding $finding): string => $finding->severity->value . ' ' . $finding->code . ' ' . $finding->label, [...$check->findings()]);

        static::assertSame(['warning backend N5Open → N5OpenList'], $labels());
        $connection->insert('s_core_acl_resources', ['name' => 'n5openlist']);
        static::assertSame([], $labels());
    }

    /**
     * @param list<string> $requires
     */
    private function plugin(string $name, int $active = 1, ?string $installedAt = '2026-01-01 00:00:00', int $safeMode = 0, ?string $updateVersion = null, bool $files = true, array $requires = []): void
    {
        $this->getContainer()->get(Connection::class)->insert('s_core_plugins', [
            'namespace' => 'ShopwarePlugins', 'name' => $name, 'label' => $name, 'source' => '', 'active' => $active, 'added' => '2026-01-01 00:00:00',
            'installation_date' => $installedAt, 'version' => '1.0.0', 'update_version' => $updateVersion, 'in_safe_mode' => $safeMode, 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1,
        ]);
        if (!$files) {
            return;
        }
        $filesystem = new Filesystem();
        // Would fail if the check loaded it
        $filesystem->dumpFile($this->directory . '/' . $name . '/' . $name . '.php', "<?php throw new RuntimeException('executed');\n");
        $required = implode('', array_map(static fn (string $other): string => '<requiredPlugin pluginName="' . $other . '"/>', $requires));
        $filesystem->dumpFile($this->directory . '/' . $name . '/plugin.xml', '<?xml version="1.0" encoding="utf-8"?><plugin><label>' . $name . '</label><version>1.0.0</version>'
            . ($required !== '' ? '<requiredPlugins>' . $required . '</requiredPlugins>' : '') . '</plugin>');
    }
}
