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

namespace Shopware\Tests\Unit\Components\Payment;

use Nuevo5\Components\Payment\PaymentTable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PaymentTableTest extends TestCase
{
    #[DataProvider('tables')]
    public function testQuoted(mixed $table, ?string $expected): void
    {
        static::assertSame($expected, PaymentTable::quoted($table));
    }

    #[DataProvider('loggedTables')]
    public function testUnusableNamesAreLogged(mixed $table, ?string $logged): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($logged === null ? static::never() : static::once())
            ->method('error')
            ->willReturnCallback(static function (string $message, array $context) use ($logged): void {
                static::assertSame(['table' => $logged], $context);
            });

        PaymentTable::quoted($table, $logger);
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function loggedTables(): iterable
    {
        yield 'table' => ['s_user_debit', null];
        yield 'missing' => [null, null];
        yield 'none' => ['', null];
        yield 'zero' => ['0', null];
        yield 'two words' => ['no table', 'no table'];
        yield 'list' => [['s_user_debit'], 'array'];
        yield 'long name' => [str_repeat('no table ', 100), mb_strimwidth(str_repeat('no table ', 100), 0, 100, '...')];
    }

    /**
     * @return iterable<string, array{mixed, ?string}>
     */
    public static function tables(): iterable
    {
        yield 'table of the shop' => ['s_user_debit', '`s_user_debit`'];
        yield 'table of a plugin' => ['Acme_Payment2', '`Acme_Payment2`'];
        yield 'table of another database' => ['acme_shop.acme_payment', '`acme_shop`.`acme_payment`'];
        yield 'spaces around the name' => [' s_user_debit ', '`s_user_debit`'];
        yield 'only spaces' => ['  ', null];
        yield 'part without a name' => ['acme_shop.', null];
        yield 'three parts' => ['a.b.c', null];
        yield 'space beside the dot' => ['acme_shop .acme_payment', null];
        yield 'none' => ['', null];
        yield 'missing' => [null, null];
        yield 'zero' => ['0', null];
        yield 'list' => [['s_user_debit'], null];
        yield 'two words' => ['no table', null];
        yield 'quote' => ['no`table', null];
        yield 'line break at the end' => ["s_user_debit\n", null];
    }
}
