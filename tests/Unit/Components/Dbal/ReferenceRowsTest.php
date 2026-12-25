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
use Nuevo5\Components\Dbal\ReferenceRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which statements end the memory for reference data
 */
class ReferenceRowsTest extends TestCase
{
    private int $loaded = 0;

    private Connection $connection;

    protected function setUp(): void
    {
        $driver = static::createStub(Driver::class);
        $driver->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $driver->method('connect')->willReturn(static::createStub(Driver\Connection::class));
        // DriverManager only takes the name of a driver class, not a stub
        // @phpstan-ignore method.internal
        $this->connection = new Connection([], $driver);
    }

    public function testLoadsOnce(): void
    {
        static::assertSame(1, $this->countries());
        static::assertSame(1, $this->countries());
        static::assertSame(2, $this->countries('other key'));
    }

    #[DataProvider('statements')]
    public function testStatement(string $sql, bool $kept): void
    {
        $this->countries();
        $this->connection->referenceRows()->executing($sql);

        static::assertSame($kept ? 1 : 2, $this->countries());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statements(): iterable
    {
        yield 'read' => ['SELECT * FROM s_core_countries', true];
        yield 'read with a bracket' => [' ( SELECT 1 FROM s_core_countries) UNION (SELECT 2)', true];
        yield 'read with a lock' => ["SELECT * FROM s_core_countries WHERE id = 2\nFOR UPDATE", false];
        yield 'lock by name' => ["SELECT GET_LOCK('countries', 5)", false];
        yield 'write to another table' => ['UPDATE s_order_basket SET quantity = 2', true];
        yield 'write behind another statement' => ['SET foreign_key_checks = 0; UPDATE s_core_countries SET active = 0', false];
        yield 'write with a common table expression' => ['WITH old AS (SELECT 1 AS id) DELETE c FROM s_core_countries c JOIN old ON old.id = c.id', false];
        yield 'read with a semicolon at the end' => ['SELECT * FROM s_core_countries;', true];
        yield 'write' => ['UPDATE `s_core_countries` SET active = 0', false];
        yield 'write in capitals' => ['DELETE FROM S_CORE_COUNTRIES', false];
        yield 'write to several tables' => ['UPDATE s_user u JOIN s_core_countries c ON c.id = 1 SET c.active = 0', false];
        yield 'structure' => ['TRUNCATE TABLE s_core_countries', false];
        yield 'rollback' => ['ROLLBACK', false];
        yield 'procedure' => ['CALL anything()', false];
    }

    public function testTransactionBeginsAndEndsWithoutMemory(): void
    {
        $this->countries();
        $this->connection->beginTransaction();
        static::assertSame(2, $this->countries());
        $this->connection->rollBack();
        static::assertSame(3, $this->countries());
        $this->connection->close();
        static::assertSame(4, $this->countries());
    }

    public function testNothingIsRememberedWhileAPreparedStatementCanWriteTheTable(): void
    {
        $this->connection->referenceRows()->preparing('SELECT * FROM s_core_countries WHERE id = ?');
        static::assertSame(1, $this->countries());
        static::assertSame(1, $this->countries());

        $this->connection->referenceRows()->preparing('UPDATE s_core_countries SET active = 1 WHERE id = ?');
        static::assertSame(2, $this->countries());
        static::assertSame(3, $this->countries());
    }

    public function testLargeResultsAreNotKept(): void
    {
        $loaded = 0;
        $read = function (int $rows, string $key = 'addresses') use (&$loaded): void {
            ReferenceRows::remember($this->connection, $key, ['s_core_rewrite_urls'], static function () use ($rows, &$loaded): array {
                ++$loaded;

                return array_fill(0, $rows, ['path' => 'a']);
            });
        };
        $read(1001);
        $read(1001);
        static::assertSame(2, $loaded);

        // The key contains all values that were asked for
        $read(1, str_repeat('a', 70000));
        $read(1, str_repeat('a', 70000));
        static::assertSame(4, $loaded);

        $read(1000);
        $read(1000);
        static::assertSame(5, $loaded);
    }

    private function countries(string $key = 'countries'): int
    {
        return ReferenceRows::remember($this->connection, $key, ['s_core_countries'], fn (): int => ++$this->loaded);
    }
}
