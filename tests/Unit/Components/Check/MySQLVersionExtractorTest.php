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

namespace Shopware\Tests\Unit\Components\Check;

use Generator;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Components\Check\MySQLVersionExtractor;
use Shopware\Components\Check\Requirements;
use Shopware_Components_Snippet_Manager;

/**
 * Version strings of MySQL and MariaDB against the minimum versions of the system requirements (System.xml).
 */
class MySQLVersionExtractorTest extends TestCase
{
    private const SYSTEM_XML = __DIR__ . '/../../../../engine/Shopware/Components/Check/Data/System.xml';

    #[DataProvider('versions')]
    public function testExtract(string $raw, string $platform, string $version, bool $supported): void
    {
        static::assertSame([$platform, $version], MySQLVersionExtractor::extract($raw));
    }

    #[DataProvider('versions')]
    public function testSystemRequirements(string $raw, string $platform, string $version, bool $supported): void
    {
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($raw);
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturn($statement);

        $checks = (new Requirements(self::SYSTEM_XML, $connection, static::createStub(Shopware_Components_Snippet_Manager::class)))->toArray()['checks'];
        $database = array_values(array_filter($checks, static function (array $check): bool {
            return \in_array($check['name'], ['mysql', 'mariadb'], true);
        }));

        static::assertCount(1, $database);
        static::assertSame($platform, $database[0]['name']);
        static::assertSame($version, $database[0]['version']);
        static::assertSame($platform === 'mysql' ? '8.0' : '10.6', $database[0]['required']);
        static::assertSame($supported, $database[0]['status'] === 'ok');
    }

    /**
     * @return Generator<string, array{string, string, string, bool}>
     */
    public static function versions(): Generator
    {
        // raw, platform, version, supported (MySQL from 8.0, MariaDB from 10.6)
        yield 'MySQL 5.7' => ['5.7.44-log', 'mysql', '5.7.44', false];
        yield 'MySQL 8.0' => ['8.0.35-0ubuntu0.22.04.1', 'mysql', '8.0.35', true];
        yield 'MySQL 8.0, first release' => ['8.0.11', 'mysql', '8.0.11', true];
        yield 'MySQL 8.4' => ['8.4.3', 'mysql', '8.4.3', true];
        yield 'Percona Server' => ['8.0.36-28', 'mysql', '8.0.36', true];
        yield 'Amazon Aurora' => ['8.0.mysql_aurora.3.05.2', 'mysql', '8.0', true];
        yield 'MariaDB 10.4' => ['10.4.34-MariaDB-1:10.4.34+maria~ubu2004', 'mariadb', '10.4.34', false];
        yield 'MariaDB 10.5 with prefix' => ['5.5.5-10.5.29-MariaDB-log', 'mariadb', '10.5.29', false];
        yield 'MariaDB 10.6' => ['10.6.0-MariaDB', 'mariadb', '10.6.0', true];
        yield 'MariaDB 10.6 with prefix' => ['5.5.5-10.6.12-MariaDB-0ubuntu0.22.04.1', 'mariadb', '10.6.12', true];
        yield 'MariaDB 10.11 with prefix, without suffix' => ['5.5.5-10.11.6-log', 'mariadb', '10.11.6', true];
        yield 'MariaDB 11.4' => ['11.4.2-MariaDB-ubu2404', 'mariadb', '11.4.2', true];
        yield 'MariaDB with name in front' => ['mariadb-10.6.5', 'mariadb', '10.6.5', true];
        yield 'MariaDB without patch level' => ['5.5.5-10.6-MariaDB', 'mariadb', '10.6', true];
        yield 'MariaDB 5.5.5 itself' => ['5.5.5-MariaDB', 'mariadb', '5.5.5', false];
    }

    public function testInvalidMariaDbVersion(): void
    {
        $this->expectException(RuntimeException::class);
        MySQLVersionExtractor::extract('MariaDB');
    }
}
