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

namespace Shopware\Tests\Unit\Plugin\Backend\SwagUpdate\Components\Checks;

use Doctrine\DBAL\Connection;
use Enlight_Components_Snippet_Namespace;
use Generator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ShopwarePlugins\SwagUpdate\Components\Checks\MySQLVersionCheck;
use ShopwarePlugins\SwagUpdate\Components\Validation;

class MySQLVersionCheckTest extends TestCase
{
    /**
     * @param string|array<string, string> $minimum
     */
    #[DataProvider('requirements')]
    public function testCheck(string $server, string|array $minimum, bool $valid, string $message): void
    {
        static::assertSame([
            'type' => MySQLVersionCheck::CHECK_TYPE,
            'errorLevel' => $valid ? Validation::REQUIREMENT_VALID : Validation::REQUIREMENT_CRITICAL,
            'message' => $message,
        ], $this->check($server, $minimum));
    }

    /**
     * @return Generator<string, array{string, string|array<string, string>, bool, string}>
     */
    public static function requirements(): Generator
    {
        $both = ['mysql' => '8.0', 'mariadb' => '10.6'];

        yield 'MySQL too old' => ['5.7.44-log', $both, false, 'too old: MySQL 8.0, MySQL 5.7.44'];
        yield 'MySQL' => ['8.0.35-0ubuntu0.22.04.1', $both, true, 'ok: MySQL 8.0, MySQL 8.0.35'];
        yield 'MySQL, value as string' => ['8.0.35', '8.4', false, 'too old: MySQL 8.4, MySQL 8.0.35'];
        yield 'MariaDB too old' => ['10.5.29-MariaDB', $both, false, 'too old: MariaDB 10.6, MariaDB 10.5.29'];
        yield 'MariaDB with prefix' => ['5.5.5-10.6.12-MariaDB', $both, true, 'ok: MariaDB 10.6, MariaDB 10.6.12'];
        yield 'MariaDB, only a MySQL value: minimum of System.xml' => ['10.5.29-MariaDB', '8.0', false, 'too old: MariaDB 10.6, MariaDB 10.5.29'];
        yield 'MariaDB with prefix, only a MySQL value' => ['5.5.5-10.11.6-MariaDB', '8.0', true, 'ok: MariaDB 10.6, MariaDB 10.11.6'];
    }

    public function testInvalidValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->check('8.0.35', ['mariadb' => '10.6']);
    }

    /**
     * @param string|array<string, string> $minimum
     *
     * @return array{type: string, errorLevel: int, message: string}|null
     */
    private function check(string $server, string|array $minimum): ?array
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturn($server);

        $namespace = static::createStub(Enlight_Components_Snippet_Namespace::class);
        $namespace->method('get')->willReturnCallback(static function (string $name): string {
            return $name === 'controller/check_mysqlversion_success' ? 'ok: %s, %s' : 'too old: %s, %s';
        });

        return (new MySQLVersionCheck($namespace, $connection))->check([
            'type' => MySQLVersionCheck::CHECK_TYPE,
            'value' => $minimum,
            'level' => Validation::REQUIREMENT_CRITICAL,
        ]);
    }
}
