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
use PHPUnit\Framework\TestCase;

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

    private function register(Connection $connection, string $name): void
    {
        Connection::runAfterCommit($connection, function () use ($name): void {
            $this->calls[] = $name;
        });
    }

    private function createConnection(): Connection
    {
        $driver = static::createStub(Driver::class);
        $driver->method('connect')->willReturn(static::createStub(Driver\Connection::class));
        $driver->method('getDatabasePlatform')->willReturn(new MySQLPlatform());

        // DriverManager only takes the name of a driver class, not a stub
        // @phpstan-ignore method.internal
        return new Connection([], $driver);
    }
}
