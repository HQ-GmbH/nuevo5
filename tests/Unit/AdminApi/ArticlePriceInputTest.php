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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Form\ArticlePriceInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prices of the article page (C3c3): check of the graduated prices and merge with the stored rows.
 */
class ArticlePriceInputTest extends TestCase
{
    private const GROUPS = ['EK' => true, 'H' => false];

    public function testValidRowsAreGroupedByCustomerGroup(): void
    {
        $result = ArticlePriceInput::check([
            ['customerGroupKey' => 'EK', 'from' => 1, 'to' => 9, 'price' => 19.99, 'pseudoPrice' => 24.99],
            ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 17, 'percent' => 15],
            ['customerGroupKey' => 'H', 'from' => 1, 'price' => 12.5, 'regulationPrice' => null],
        ], self::GROUPS, ['EK']);

        static::assertSame([], $result['errors']);
        static::assertSame([
            'EK' => [
                ['from' => 1, 'price' => 19.99, 'pseudoPrice' => 24.99, 'percent' => null, 'regulationPrice' => null],
                ['from' => 10, 'price' => 17.0, 'pseudoPrice' => null, 'percent' => 15.0, 'regulationPrice' => null],
            ],
            'H' => [
                ['from' => 1, 'price' => 12.5, 'pseudoPrice' => null, 'percent' => null, 'regulationPrice' => null],
            ],
        ], $result['rows']);
    }

    /**
     * @param list<array<string, mixed>>|string $input
     */
    #[DataProvider('invalidRows')]
    public function testInvalidRows(mixed $input, string $field, string $code): void
    {
        $errors = ArticlePriceInput::check($input, self::GROUPS, ['EK'])['errors'];

        static::assertContains(['field' => $field, 'code' => $code], $errors);
    }

    /**
     * @return iterable<string, array{mixed, string, string}>
     */
    public static function invalidRows(): iterable
    {
        $base = ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 10];

        yield 'not a list' => ['EK', 'prices', 'type'];
        yield 'row not an object' => [[[1, 2]], 'prices.0', 'type'];
        yield 'unknown field' => [[$base + ['net' => true]], 'prices.0.net', 'unknown'];
        yield 'unknown customer group' => [[['customerGroupKey' => 'XX'] + $base], 'prices.0.customerGroupKey', 'option'];
        yield 'first row not from 1' => [[['from' => 2] + $base], 'prices.0.from', 'first'];
        yield 'from not a whole number' => [[['from' => '1'] + $base], 'prices.0.from', 'type'];
        yield 'quantities not rising' => [[$base, ['from' => 5] + $base, ['from' => 5] + $base], 'prices.2.from', 'order'];
        yield 'quantities falling' => [[$base, ['from' => 5] + $base, ['from' => 3] + $base], 'prices.2.from', 'order'];
        yield 'price missing' => [[['customerGroupKey' => 'EK', 'from' => 1]], 'prices.0.price', 'required'];
        yield 'price zero' => [[['price' => 0] + $base], 'prices.0.price', 'min'];
        yield 'price negative' => [[['price' => -1] + $base], 'prices.0.price', 'min'];
        yield 'price as text' => [[['price' => '10,00'] + $base], 'prices.0.price', 'type'];
        yield 'price too high' => [[['price' => 1e12] + $base], 'prices.0.price', 'max'];
        yield 'percent over 100' => [[$base + ['percent' => 101]], 'prices.0.percent', 'max'];
        yield 'pseudo price negative' => [[$base + ['pseudoPrice' => -5]], 'prices.0.pseudoPrice', 'min'];
        yield 'required group without prices' => [[['customerGroupKey' => 'H'] + $base], 'prices.EK', 'required'];
        yield 'empty list' => [[], 'prices.EK', 'required'];
    }

    public function testTooManyRows(): void
    {
        $rows = [];
        for ($from = 1; $from <= ArticlePriceInput::MAX_ROWS + 1; ++$from) {
            $rows[] = ['customerGroupKey' => 'EK', 'from' => $from, 'price' => 10];
        }

        static::assertContains(['field' => 'prices.EK', 'code' => 'length'], ArticlePriceInput::check($rows, self::GROUPS, [])['errors']);
    }

    public function testMergeComputesToFromTheNextRow(): void
    {
        $rows = ArticlePriceInput::check([
            ['customerGroupKey' => 'H', 'from' => 1, 'price' => 10],
            ['customerGroupKey' => 'H', 'from' => 5, 'price' => 9],
            ['customerGroupKey' => 'H', 'from' => 20, 'price' => 8, 'pseudoPrice' => 9.5],
        ], self::GROUPS, [])['rows'];

        $result = ArticlePriceInput::merge($rows, [], self::GROUPS, 19.0);

        static::assertSame([
            ['customerGroupKey' => 'H', 'from' => 1, 'to' => 4, 'price' => 10.0],
            ['customerGroupKey' => 'H', 'from' => 5, 'to' => 19, 'price' => 9.0],
            ['customerGroupKey' => 'H', 'from' => 20, 'to' => 0, 'price' => 8.0, 'pseudoPrice' => 9.5],
        ], $result['prices']);
        static::assertSame([], $result['remove']);
    }

    public function testMergeKeepsUnchangedStoredRows(): void
    {
        // Gross 19.99 with 19 % tax, stored net
        $stored = [
            self::stored(7, 'EK', 1, '9', 19.99 / 1.19),
            self::stored(8, 'EK', 10, 'beliebig', 17.0 / 1.19),
        ];
        $rows = ArticlePriceInput::check([
            ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 19.99],
            ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 17],
        ], self::GROUPS, [])['rows'];

        $result = ArticlePriceInput::merge($rows, $stored, self::GROUPS, 19.0);

        // Same amounts as shown: only id, key and "from" are sent, the stored net prices stay as they are
        static::assertSame([
            ['id' => 7, 'customerGroupKey' => 'EK', 'from' => 1],
            ['id' => 8, 'customerGroupKey' => 'EK', 'from' => 10],
        ], $result['prices']);
        static::assertSame([], $result['remove']);
    }

    public function testMergeChangesAndRemovesRows(): void
    {
        $stored = [
            self::stored(7, 'H', 1, '9', 10.0, 12.0),
            self::stored(8, 'H', 10, '49', 9.0),
            self::stored(9, 'H', 50, 'beliebig', 8.0),
        ];
        $rows = ArticlePriceInput::check([
            ['customerGroupKey' => 'H', 'from' => 1, 'price' => 10, 'pseudoPrice' => null],
            ['customerGroupKey' => 'H', 'from' => 10, 'price' => 8.5],
        ], self::GROUPS, [])['rows'];

        $result = ArticlePriceInput::merge($rows, $stored, self::GROUPS, 19.0);

        static::assertSame([
            // crossed-out price removed: stored as 0 as in the Ext JS backend
            ['id' => 7, 'customerGroupKey' => 'H', 'from' => 1, 'pseudoPrice' => 0.0],
            ['id' => 8, 'customerGroupKey' => 'H', 'from' => 10, 'to' => 0, 'price' => 8.5],
        ], $result['prices']);
        static::assertSame([9], $result['remove']);
    }

    public function testMergeRemovesCustomerGroupsNotSent(): void
    {
        $stored = [self::stored(7, 'EK', 1, 'beliebig', 10.0), self::stored(8, 'H', 1, 'beliebig', 9.0)];
        $rows = ArticlePriceInput::check([['customerGroupKey' => 'EK', 'from' => 1, 'price' => 11.9]], self::GROUPS, [])['rows'];

        $result = ArticlePriceInput::merge($rows, $stored, self::GROUPS, 19.0);

        static::assertSame([['id' => 7, 'customerGroupKey' => 'EK', 'from' => 1]], $result['prices']);
        static::assertSame([8], $result['remove']);
    }

    public function testWarningsForStepsNotLowerThanTheStepBefore(): void
    {
        $warnings = ArticlePriceInput::warnings([
            ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 20.0],
            ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 20.0],
            ['customerGroupKey' => 'EK', 'from' => 50, 'price' => 18.0],
            ['customerGroupKey' => 'H', 'from' => 1, 'price' => 10.0],
            ['customerGroupKey' => 'H', 'from' => 5, 'price' => 12.0],
        ]);

        static::assertSame([
            ['customerGroupKey' => 'EK', 'from' => 10, 'previousFrom' => 1, 'code' => 'not_lower'],
            ['customerGroupKey' => 'H', 'from' => 5, 'previousFrom' => 1, 'code' => 'not_lower'],
        ], $warnings);
        static::assertSame([], ArticlePriceInput::warnings([
            ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 20.0],
            ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 19.99],
        ]));
    }

    public function testShown(): void
    {
        static::assertEqualsWithDelta(11.9, ArticlePriceInput::shown(10.0, true, 19.0), 0.000001);
        static::assertSame(10.0, ArticlePriceInput::shown(10.0, false, 19.0));
    }

    /**
     * @return array{id: int, customerGroupKey: string, from: int, to: string, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}
     */
    private static function stored(int $id, string $group, int $from, string $to, float $price, ?float $pseudoPrice = null): array
    {
        return [
            'id' => $id,
            'customerGroupKey' => $group,
            'from' => $from,
            'to' => $to,
            'price' => $price,
            'pseudoPrice' => $pseudoPrice,
            'percent' => null,
            'regulationPrice' => null,
        ];
    }
}
