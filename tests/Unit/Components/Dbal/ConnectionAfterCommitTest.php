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

namespace Shopware\Tests\Unit\Components\Dbal;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Nuevo5\Components\Dbal\Connection;
use Nuevo5\PluginSdk\Internal\TransactionObserver;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ConnectionAfterCommitTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $calls = [];

    public function testRunsAtOnceWithoutTransaction(): void
    {
        $connection = $this->createConnection();
        $this->register($connection, 'a');

        static::assertSame(['a'], $this->calls);
    }

    public function testRunsOnceAfterTheOutermostCommit(): void
    {
        $connection = $this->createConnection();
        $connection->beginTransaction();
        $connection->beginTransaction();
        $this->register($connection, 'a');
        $connection->commit();
        $this->register($connection, 'b');
        static::assertSame([], $this->calls);

        $connection->commit();
        static::assertSame(['a', 'b'], $this->calls);

        $connection->beginTransaction();
        $connection->commit();
        static::assertSame(['a', 'b'], $this->calls);
    }

    public function testIsDroppedAfterARollback(): void
    {
        $connection = $this->createConnection();
        $connection->beginTransaction();
        $this->register($connection, 'a');
        $connection->rollBack();
        $connection->beginTransaction();
        $connection->commit();

        static::assertSame([], $this->calls);
    }

    public function testIsDroppedAfterARollbackOfAnInnerTransaction(): void
    {
        $connection = $this->createConnection();
        $connection->beginTransaction();
        $this->register($connection, 'outer');
        $connection->beginTransaction();
        $this->register($connection, 'lost');
        $connection->beginTransaction();
        $this->register($connection, 'committed in the lost one');
        $connection->commit();
        $connection->rollBack();
        $connection->beginTransaction();
        $this->register($connection, 'inner');
        $connection->commit();
        $connection->beginTransaction();
        $connection->rollBack();
        $connection->commit();

        static::assertSame(['outer', 'inner'], $this->calls);
    }

    public function testIsDroppedWhenTheConnectionIsClosed(): void
    {
        $connection = $this->createConnection();
        $connection->beginTransaction();
        $this->register($connection, 'a');
        $connection->close();
        $connection->beginTransaction();
        $connection->commit();

        static::assertSame([], $this->calls);
    }

    public function testIsDroppedWhenTheCommitFails(): void
    {
        $driverConnection = static::createStub(Driver\Connection::class);
        $answers = [static fn () => throw new RuntimeException('connection lost')];
        $driverConnection->method('commit')->willReturnCallback(static function () use (&$answers): void {
            $answer = array_shift($answers);
            if ($answer !== null) {
                $answer();
            }
        });
        $connection = $this->createConnection($driverConnection);
        $connection->beginTransaction();
        $this->register($connection, 'a');
        try {
            $connection->commit();
            static::fail('The commit has to fail');
        } catch (RuntimeException $exception) {
            static::assertSame('connection lost', $exception->getMessage());
        }
        $connection->beginTransaction();
        $connection->commit();

        static::assertSame([], $this->calls);
    }

    public function testTheObserverOfThePluginSdkHearsOfTheCommitFirst(): void
    {
        $observer = static::createStub(TransactionObserver::class);
        $observer->method('transactionCommitted')->willReturnCallback(function (): void {
            $this->calls[] = 'observer';
        });
        $connection = $this->createConnection();
        $connection->observeTransactions($observer);
        $connection->beginTransaction();
        $this->register($connection, 'a');
        $connection->commit();

        static::assertSame(['observer', 'a'], $this->calls);
    }

    private function register(Connection $connection, string $name): void
    {
        Connection::runAfterCommit($connection, function () use ($name): void {
            $this->calls[] = $name;
        });
    }

    private function createConnection(?Driver\Connection $driverConnection = null): Connection
    {
        $driver = static::createStub(Driver::class);
        $driver->method('connect')->willReturn($driverConnection ?? static::createStub(Driver\Connection::class));
        $driver->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

        // DriverManager only takes the name of a driver class, not a stub
        // @phpstan-ignore method.internal
        return new Connection([], $driver);
    }
}
