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

namespace Shopware\Tests\Functional\Components\Dbal;

use Doctrine\DBAL\Connection;
use FilesystemIterator;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\Components\Dbal\ShopLock;
use PDO;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use SplFileInfo;

/**
 * Named locks belong to one shop, although the database server knows them for all databases.
 */
class ShopLockTest extends TestCase
{
    use ContainerTrait;

    private const NAME = 'nuevo5_shop_lock_test';

    public function testLockOfAnotherShopOnTheSameServerDoesNotMatter(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $other = $this->otherSession();
        // As the same shop software in another database: same name, other database part
        $foreign = "CONCAT('" . self::NAME . "', '@', LEFT(SHA1('another_shop'), 12))";
        static::assertSame(1, $this->number($other, 'SELECT GET_LOCK(' . $foreign . ', 0)'));
        // Without the part, as before
        static::assertSame(1, $this->number($other, "SELECT GET_LOCK('" . self::NAME . "', 0)"));

        static::assertTrue(ShopLock::acquire($connection, self::NAME));
        ShopLock::release($connection, self::NAME);
    }

    public function testLockOfTheSameShopIsRespectedAndReleased(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $other = $this->otherSession();
        $name = \sprintf(ShopLock::NAME, "'" . self::NAME . "'");
        static::assertSame(1, $this->number($other, 'SELECT GET_LOCK(' . $name . ', 0)'));
        static::assertFalse(ShopLock::acquire($connection, self::NAME));

        static::assertSame(1, $this->number($other, 'SELECT RELEASE_LOCK(' . $name . ')'));
        static::assertTrue(ShopLock::acquire($connection, self::NAME));
        static::assertSame(0, $this->number($other, 'SELECT GET_LOCK(' . $name . ', 0)'));
        ShopLock::release($connection, self::NAME);
        static::assertSame(1, $this->number($other, 'SELECT GET_LOCK(' . $name . ', 0)'));
    }

    public function testBackgroundRunsWorkWhileAnotherShopWorks(): void
    {
        $other = $this->otherSession();
        static::assertSame(1, $this->number($other, "SELECT GET_LOCK('" . BackgroundRuns::LOCK . "', 0)"));

        static::assertFalse($this->getContainer()->get(BackgroundRuns::class)->work(0.0, 'test')['busy']);
    }

    /**
     * New code has to use {@see ShopLock}; GET_LOCK() with a bare name works in tests and fails on shared servers.
     */
    public function testNoOtherClassUsesNamedLocksDirectly(): void
    {
        $root = \dirname(__DIR__, 4) . '/engine/Nuevo5';
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && $file->getFilename() !== 'ShopLock.php'
                && preg_match('/\b(?:GET_LOCK|RELEASE_LOCK)\(/', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getPathname();
            }
        }

        static::assertSame([], $found);
    }

    private function otherSession(): PDO
    {
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);

        return Db::createPDO($config);
    }

    private function number(PDO $connection, string $sql): int
    {
        $statement = $connection->query($sql);
        static::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }
}
