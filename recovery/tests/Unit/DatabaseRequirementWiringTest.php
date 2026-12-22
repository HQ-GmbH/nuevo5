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

namespace Shopware\Recovery\Tests\Unit;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Pimple\Container as PimpleContainer;
use Shopware\Recovery\Common\DatabaseRequirement;
use Shopware\Recovery\Common\UnsupportedDatabaseVersionException;
use Shopware\Recovery\Install\DatabaseFactory;
use Shopware\Recovery\Install\Struct\DatabaseConnectionInformation;
use Shopware\Recovery\Update\Command\UpdateCommand;
use Shopware\Recovery\Update\DependencyInjection\Container;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Installer and updater really use the minimum database version, and the updater the one of the new package.
 */
class DatabaseRequirementWiringTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-database-requirement-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/files' . \dirname(DatabaseRequirement::SYSTEM_XML), 0777, true);
        file_put_contents(
            $this->directory . '/files' . DatabaseRequirement::SYSTEM_XML,
            '<requirements><requirement><name>database</name><mysql>98.1</mysql><mariadb>99.1</mariadb></requirement></requirements>'
        );
    }

    protected function tearDown(): void
    {
        $path = $this->directory . '/files' . DatabaseRequirement::SYSTEM_XML;
        if (is_file($path)) {
            unlink($path);
        }
        for ($path = \dirname($path); \strlen($path) >= \strlen($this->directory); $path = \dirname($path)) {
            rmdir($path);
        }
    }

    public function testInstallerAcceptsSupportedServer(): void
    {
        $connection = $this->connection('8.0.35');

        static::assertSame($connection, $this->databaseFactory($connection)->createPDOConnection(new DatabaseConnectionInformation()));
    }

    public function testInstallerRejectsOldServer(): void
    {
        $this->expectException(UnsupportedDatabaseVersionException::class);
        $this->expectExceptionMessage('MariaDB 10.5.29');
        $this->databaseFactory($this->connection('5.5.5-10.5.29-MariaDB'))->createPDOConnection(new DatabaseConnectionInformation());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUpdaterUsesTheRequirementsOfTheNewPackage(): void
    {
        $this->definePaths();

        // Would be accepted by the System.xml of the shop
        $tester = $this->runUpdate('8.4.3');
        static::assertSame(1, $tester->getStatusCode());
        static::assertStringContainsString('MySQL 8.4.3', $tester->getDisplay());
        static::assertStringContainsString('MySQL 98.1 or MariaDB 99.1', $tester->getDisplay());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUpdaterUsesTheShopDirectoryWithoutPackage(): void
    {
        $this->definePaths();
        unlink($this->directory . '/files' . DatabaseRequirement::SYSTEM_XML);

        $tester = $this->runUpdate('5.7.44-log');
        static::assertSame(1, $tester->getStatusCode());
        static::assertStringContainsString('MySQL 5.7.44', $tester->getDisplay());
        static::assertStringContainsString('MySQL 8.0 or MariaDB 10.6', $tester->getDisplay());
    }

    private function definePaths(): void
    {
        \define('UPDATE_FILES_PATH', $this->directory . '/files');
        \define('UPDATE_ASSET_PATH', $this->directory . '/update-assets');
    }

    /**
     * The services that change files or tables are missing on purpose: the command must stop before it needs them.
     */
    private function runUpdate(string $version): CommandTester
    {
        $container = new Container(new PimpleContainer(), []);
        $container->set('db', $this->connection($version));
        foreach (['shopware.version', 'path.builder', 'filesystem.factory', 'shopware.update.update_htaccess', 'migration.manager'] as $service) {
            $container->set($service, static function () use ($service): void {
                static::fail($service . ' must not be used');
            });
        }

        $application = new class($container) extends Application {
            public function __construct(private readonly Container $container)
            {
                parent::__construct();
            }

            public function getContainer(): Container
            {
                return $this->container;
            }
        };

        $command = new UpdateCommand();
        $command->setApplication($application);
        $tester = new CommandTester($command);
        $tester->execute([], ['interactive' => false]);

        return $tester;
    }

    private function databaseFactory(PDO $connection): DatabaseFactory
    {
        return new class($connection) extends DatabaseFactory {
            public function __construct(private readonly PDO $connection)
            {
            }

            protected function connect(DatabaseConnectionInformation $info): PDO
            {
                return $this->connection;
            }
        };
    }

    private function connection(string $version): PDO
    {
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturnCallback(static function (string $sql) use ($version): PDOStatement {
            $statement = static::createStub(PDOStatement::class);
            $statement->method('fetchColumn')->willReturn($sql === 'SELECT VERSION()' ? $version : '');
            $statement->method('fetchAll')->willReturn([['Engine' => 'InnoDB', 'Support' => 'DEFAULT']]);

            return $statement;
        });

        return $connection;
    }
}
