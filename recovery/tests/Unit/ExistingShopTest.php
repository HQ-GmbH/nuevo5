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
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Common\SystemLocker;
use Shopware\Recovery\Install\Service\ExistingShop;
use Shopware\Recovery\Update\Utils;

/**
 * State of the shop directory as the recovery applications see it.
 */
class ExistingShopTest extends TestCase
{
    private const CONFIG = "<?php return ['db' => ['username' => 'shop', 'password' => 'secret', 'dbname' => 'shop', 'host' => 'localhost']];";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nuevo5-existing-shop-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        Utils::cleanPath($this->root);
    }

    public function testNewDirectoryHasNoShop(): void
    {
        static::assertFalse($this->shop($this->root, 1)->exists());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function configurationsWithoutDatabase(): iterable
    {
        yield 'template' => [(string) file_get_contents(__DIR__ . '/../../../config.php.dist')];
        yield 'empty' => ['<?php return [];'];
        yield 'empty values' => ["<?php return ['db' => ['username' => '', 'dbname' => '']];"];
    }

    #[DataProvider('configurationsWithoutDatabase')]
    public function testConfigurationWithoutDatabase(string $config): void
    {
        file_put_contents($this->root . '/config.php', $config);

        static::assertFalse($this->shop($this->root, 1)->exists());
    }

    /**
     * @return iterable<string, array{int|PDOException, bool, bool}> users or error, result, result during an update
     */
    public static function databases(): iterable
    {
        yield 'with users' => [2, true, true];
        yield 'imported, without users' => [0, false, false];
        yield 'without tables' => [self::error(1146), false, true];
        yield 'missing database' => [self::error(1049), false, true];
        yield 'server does not answer' => [self::error(2002), true, true];
        yield 'wrong password' => [self::error(1045), true, true];
    }

    #[DataProvider('databases')]
    public function testDatabase(int|PDOException $users, bool $expected, bool $expectedDuringUpdate): void
    {
        file_put_contents($this->root . '/config.php', self::CONFIG);
        static::assertSame($expected, $this->shop($this->root, $users)->exists());

        mkdir($this->root . '/update-assets');
        static::assertSame($expectedDuringUpdate, $this->shop($this->root, $users)->exists());
        rmdir($this->root . '/update-assets');

        mkdir($this->root . '/files/update', 0777, true);
        file_put_contents($this->root . '/files/update/update.json', '{}');
        static::assertSame($expectedDuringUpdate, $this->shop($this->root, $users)->exists());
    }

    public function testConfigurationThatNeedsTheShop(): void
    {
        file_put_contents($this->root . '/config.php', '<?php return [\'db\' => [\'dbname\' => $this->App()]];');

        static::assertTrue($this->shop($this->root, 0)->exists());
    }

    public function testConfigurationOfTheEnvironment(): void
    {
        file_put_contents($this->root . '/config_production.php', self::CONFIG);
        static::assertTrue($this->shop($this->root, 1)->exists());
        static::assertFalse($this->shop($this->root, 0)->exists());
    }

    public function testDirectories(): void
    {
        foreach (['files/update/files', 'files/backup/auto_update', 'files/backup/auto_update_20261223_120000_abcdef', 'files/shop'] as $directory) {
            mkdir($this->root . '/' . $directory, 0777, true);
        }
        static::assertFalse($this->shop($this->root . '/files/update/files', 0)->exists());

        file_put_contents($this->root . '/shopware.php', '');
        static::assertTrue($this->shop($this->root . '/files/update/files', 0)->exists());
        static::assertTrue($this->shop($this->root . '/files/backup/auto_update', 0)->exists());
        static::assertTrue($this->shop($this->root . '/files/backup/auto_update_20261223_120000_abcdef', 0)->exists());
        static::assertFalse($this->shop($this->root . '/files/shop', 0)->exists());
    }

    public function testLocker(): void
    {
        $file = $this->root . '/recovery/install/data/install.lock';
        $locker = new SystemLocker($file);
        $locker->ensure();
        static::assertFileExists($file);

        file_put_contents($file, 'first');
        $locker->ensure();
        static::assertStringEqualsFile($file, 'first');
    }

    public function testUpdaterState(): void
    {
        $files = $this->root . '/files/update/files';
        mkdir($files . '/recovery/install', 0777, true);
        static::assertFalse(Utils::needsInstallerLock($this->root, $files));

        file_put_contents($this->root . '/config.php', self::CONFIG);
        static::assertTrue(Utils::needsInstallerLock($this->root, $files));
        static::assertFalse(Utils::needsInstallerLock($this->root, ''));

        mkdir($this->root . '/recovery/install', 0777, true);
        static::assertTrue(Utils::needsInstallerLock($this->root, ''));
    }

    private static function error(int $code): PDOException
    {
        $exception = new PDOException('Error ' . $code);
        $exception->errorInfo = ['HY000', $code, 'Error'];

        return $exception;
    }

    private function shop(string $path, int|PDOException $users): ExistingShop
    {
        $connection = static::createStub(PDO::class);
        if ($users instanceof PDOException) {
            $connection->method('query')->willThrowException($users);
        } else {
            $statement = static::createStub(PDOStatement::class);
            $statement->method('fetchColumn')->willReturn($users);
            $connection->method('query')->willReturn($statement);
        }

        return new class($path, $connection) extends ExistingShop {
            public function __construct(string $path, private readonly PDO $connection)
            {
                parent::__construct($path);
            }

            protected function connect(array $config): PDO
            {
                return $this->connection;
            }
        };
    }
}
