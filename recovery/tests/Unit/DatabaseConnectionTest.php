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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\Utils;

class DatabaseConnectionTest extends TestCase
{
    /**
     * @param array<string, string|int|null> $config
     */
    #[DataProvider('configurations')]
    public function testTheUpdaterUsesTheDatabaseServerOfTheShop(array $config, string $expected): void
    {
        static::assertSame($expected, Utils::getDsn($config + ['dbname' => 'shop']));
    }

    /**
     * @return iterable<string, array{array<string, string|int|null>, string}>
     */
    public static function configurations(): iterable
    {
        yield 'only the name' => [[], 'mysql:host=localhost;dbname=shop'];
        yield 'host and port' => [['host' => 'db', 'port' => 3307], 'mysql:host=db;dbname=shop;port=3307'];
        yield 'socket as written by the installer' => [['socket' => '/run/a.sock'], 'mysql:host=localhost;dbname=shop;unix_socket=/run/a.sock'];
        yield 'empty socket' => [['socket' => ''], 'mysql:host=localhost;dbname=shop'];
        yield 'spelling the updater knew before' => [['unix_socket' => '/run/b.sock'], 'mysql:host=localhost;dbname=shop;unix_socket=/run/b.sock'];
        yield 'the shop reads only "socket"' => [['socket' => '/run/a.sock', 'unix_socket' => '/run/b.sock'], 'mysql:host=localhost;dbname=shop;unix_socket=/run/a.sock'];
    }
}
