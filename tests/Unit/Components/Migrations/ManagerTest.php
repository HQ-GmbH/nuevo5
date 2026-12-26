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

namespace Shopware\Tests\Unit\Components\Migrations;

use Exception;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Components\Migrations\Manager;

class ManagerTest extends TestCase
{
    /**
     * @param string|false|null $earlier message of an unfinished attempt, false without one
     */
    #[DataProvider('attempts')]
    public function testOnlyAnInterruptedMigrationGoesOn(string|false|null $earlier, int $error, string $sql, bool $goesOn): void
    {
        $executed = [];
        $connection = static::createStub(PDO::class);
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($earlier);
        $connection->method('prepare')->willReturn($statement);
        $connection->method('exec')->willReturnCallback(static function (string $text) use (&$executed, $error): int {
            $executed[] = $text;
            if (\count($executed) === 1) {
                $exception = new PDOException('Duplicate');
                $exception->errorInfo = ['42S21', $error, 'Duplicate'];
                throw $exception;
            }

            return 0;
        });
        $migration = static::createStub(AbstractMigration::class);
        $migration->method('getSql')->willReturn([$sql, 'second']);

        try {
            (new Manager($connection, ''))->apply($migration);
        } catch (Exception $e) {
            static::assertStringContainsString('Could not apply migration', $e->getMessage());
        }

        static::assertSame($goesOn ? [$sql, 'second'] : [$sql], $executed);
    }

    /**
     * @return iterable<string, array{string|false|null, int, string, bool}>
     */
    public static function attempts(): iterable
    {
        $sql = 'ALTER TABLE a ADD b INT;';
        yield 'PHP was stopped' => [null, 1060, $sql, true];
        yield 'another error came in between' => ['SQLSTATE[HY000]: 1205 Lock wait timeout exceeded', 1050, $sql, true];
        yield 'first attempt' => [false, 1060, $sql, false];
        yield 'the column is not from the migration' => ['SQLSTATE[42S21]: Column already exists: 1060 Duplicate column', 1060, $sql, false];
        yield 'another error' => [null, 1062, $sql, false];
        yield 'several statements in one text' => [null, 1060, $sql . ' ALTER TABLE a ADD c INT;', false];
    }
}
