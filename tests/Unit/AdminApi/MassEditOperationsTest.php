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

use Nuevo5\AdminApi\Article\MassEditOperation;
use Nuevo5\AdminApi\Article\MassEditOperations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Mass editing of articles (C3c12): checking the changes and computing new values and price rows.
 */
class MassEditOperationsTest extends TestCase
{
    private const ATTRIBUTES = [
        ['name' => 'attr1', 'type' => 'text', 'label' => 'Note', 'maxLength' => 20],
        ['name' => 'attr2', 'type' => 'integer', 'label' => 'Pieces'],
        ['name' => 'attr3', 'type' => 'select', 'label' => 'Colour', 'options' => [['value' => 'red', 'label' => 'Red']]],
        ['name' => 'attr4', 'type' => 'text', 'label' => 'Locked', 'readOnly' => true],
        ['name' => 'nuevo5_gpsr_warnings', 'type' => 'textarea', 'label' => 'Warnings'],
        ['name' => 'attr5', 'type' => 'media', 'label' => 'Unknown type'],
        ['name' => 'nuevo5_perishable_notice', 'type' => 'text', 'label' => 'Perishable notice', 'maxLength' => 500],
    ];

    public function testDescribe(): void
    {
        $fields = MassEditOperations::describe(self::ATTRIBUTES);
        $names = array_column($fields, 'name');
        static::assertContains('price', $names);
        static::assertSame(['attr.attr1', 'attr.attr2', 'attr.attr3', 'attr.nuevo5_perishable_notice'], \array_slice($names, \count(MassEditOperations::FIELDS)));
        $attribute = $fields[\count(MassEditOperations::FIELDS)];
        static::assertSame(['name' => 'attr.attr1', 'scope' => 'attribute', 'type' => 'text', 'operators' => ['set', 'clear'], 'label' => 'Note', 'maxLength' => 20], $attribute);
        static::assertSame(255, $fields[\count(MassEditOperations::FIELDS) + 3]['maxLength']);
    }

    public function testValidOperations(): void
    {
        $result = MassEditOperations::check([
            ['field' => 'active', 'operator' => 'set', 'value' => false],
            ['field' => 'categories', 'operator' => 'add', 'value' => [3, 3, 4]],
            ['field' => 'categories', 'operator' => 'remove', 'value' => [5]],
            ['field' => 'inStock', 'operator' => 'set', 'value' => -5],
            ['field' => 'price', 'operator' => 'percent', 'value' => -10, 'customerGroup' => 'EK'],
            ['field' => 'price', 'operator' => 'set', 'value' => 9.99, 'customerGroup' => 'H'],
            ['field' => 'pseudoPrice', 'operator' => 'clear', 'customerGroup' => 'EK'],
            ['field' => 'shippingTime', 'operator' => 'set', 'value' => '3–5 ✓'],
            ['field' => 'attr.attr2', 'operator' => 'add', 'value' => 2],
            ['field' => 'attr.attr3', 'operator' => 'set', 'value' => 'red'],
            ['field' => 'attr.nuevo5_perishable_notice', 'operator' => 'set', 'value' => 'Reduziert wegen kurzer Haltbarkeit'],
        ], self::ATTRIBUTES, ['EK', 'H']);
        static::assertSame([], $result['errors']);
        static::assertCount(11, $result['operations']);
        static::assertSame('nuevo5_perishable_notice', $result['operations'][10]->column());
        static::assertSame([3, 4], $result['operations'][1]->value);
        static::assertSame(-10.0, $result['operations'][4]->value);
        static::assertSame('EK', $result['operations'][4]->customerGroup);
        static::assertSame('price', $result['operations'][4]->scope);
        static::assertSame('attribute', $result['operations'][8]->scope);
        static::assertSame('attr2', $result['operations'][8]->column());
        static::assertSame(['field' => 'pseudoPrice', 'operator' => 'clear', 'value' => null, 'customerGroup' => 'EK'], $result['operations'][6]->toArray());
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidOperations(mixed $input, array $errors): void
    {
        $result = MassEditOperations::check($input, self::ATTRIBUTES, ['EK', 'H']);
        static::assertSame([], $result['operations']);
        static::assertSame($errors, $result['errors']);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: list<array{field: string, code: string}>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'none' => [[], [['field' => 'operations', 'code' => 'required']]];
        yield 'object' => [['field' => 'active'], [['field' => 'operations', 'code' => 'type']]];
        yield 'too many' => [array_fill(0, MassEditOperations::MAX_OPERATIONS + 1, ['field' => 'active', 'operator' => 'set', 'value' => true]), [['field' => 'operations', 'code' => 'length']]];
        yield 'unknown field' => [[['field' => 'name', 'operator' => 'set', 'value' => 'x']], [['field' => 'operations.0.field', 'code' => 'unknown']]];
        yield 'read-only free text field' => [[['field' => 'attr.attr4', 'operator' => 'set', 'value' => 'x']], [['field' => 'operations.0.field', 'code' => 'unknown']]];
        yield 'legal free text field' => [[['field' => 'attr.nuevo5_gpsr_warnings', 'operator' => 'set', 'value' => 'x']], [['field' => 'operations.0.field', 'code' => 'unknown']]];
        yield 'unknown key' => [[['field' => 'active', 'operator' => 'set', 'value' => true, 'sql' => '1']], [['field' => 'operations.0.sql', 'code' => 'unknown']]];
        yield 'operator' => [[['field' => 'active', 'operator' => 'add', 'value' => true]], [['field' => 'operations.0.operator', 'code' => 'option']]];
        yield 'customer group missing' => [[['field' => 'price', 'operator' => 'set', 'value' => 1]], [['field' => 'operations.0.customerGroup', 'code' => 'option']]];
        yield 'customer group unknown' => [[['field' => 'price', 'operator' => 'set', 'value' => 1, 'customerGroup' => 'X']], [['field' => 'operations.0.customerGroup', 'code' => 'option']]];
        yield 'customer group not used' => [[['field' => 'inStock', 'operator' => 'set', 'value' => 1, 'customerGroup' => 'EK']], [['field' => 'operations.0.customerGroup', 'code' => 'unknown']]];
        yield 'twice' => [
            [['field' => 'inStock', 'operator' => 'set', 'value' => 1], ['field' => 'inStock', 'operator' => 'add', 'value' => 1]],
            [['field' => 'operations.1.field', 'code' => 'duplicate']],
        ];
        yield 'price of zero' => [[['field' => 'price', 'operator' => 'set', 'value' => 0, 'customerGroup' => 'EK']], [['field' => 'operations.0.value', 'code' => 'min']]];
        yield 'percent' => [[['field' => 'price', 'operator' => 'percent', 'value' => -100, 'customerGroup' => 'EK']], [['field' => 'operations.0.value', 'code' => 'min']]];
        yield 'negative addition' => [[['field' => 'stockMin', 'operator' => 'add', 'value' => -1]], [['field' => 'operations.0.value', 'code' => 'min']]];
        yield 'number as text' => [[['field' => 'weight', 'operator' => 'set', 'value' => '1.5']], [['field' => 'operations.0.value', 'code' => 'type']]];
        yield 'value with clear' => [[['field' => 'weight', 'operator' => 'clear', 'value' => 1]], [['field' => 'operations.0.value', 'code' => 'type']]];
        yield 'missing value' => [[['field' => 'highlight', 'operator' => 'set']], [['field' => 'operations.0.value', 'code' => 'required']]];
        yield 'long text' => [[['field' => 'shippingTime', 'operator' => 'set', 'value' => '123456789012']], [['field' => 'operations.0.value', 'code' => 'length']]];
        yield 'blank text' => [[['field' => 'shippingTime', 'operator' => 'set', 'value' => '  ']], [['field' => 'operations.0.value', 'code' => 'required']]];
        yield 'emoji' => [[['field' => 'shippingTime', 'operator' => 'set', 'value' => '2 Tage 🚚']], [['field' => 'operations.0.value', 'code' => 'characters']]];
        yield 'emoji in a free text field' => [[['field' => 'attr.attr1', 'operator' => 'set', 'value' => 'Neu 🎉']], [['field' => 'operations.0.value', 'code' => 'characters']]];
        yield 'date' => [[['field' => 'releaseDate', 'operator' => 'set', 'value' => '19.12.2026']], [['field' => 'operations.0.value', 'code' => 'type']]];
        yield 'category id' => [[['field' => 'categories', 'operator' => 'add', 'value' => [1, '2']]], [['field' => 'operations.0.value.1', 'code' => 'type']]];
        yield 'free text option' => [[['field' => 'attr.attr3', 'operator' => 'set', 'value' => 'blue']], [['field' => 'operations.0.value', 'code' => 'option']]];
        yield 'perishable notice length' => [[['field' => 'attr.nuevo5_perishable_notice', 'operator' => 'set', 'value' => str_repeat('x', 256)]], [['field' => 'operations.0.value', 'code' => 'length']]];
        yield 'free text length' => [[['field' => 'attr.attr1', 'operator' => 'set', 'value' => str_repeat('x', 21)]], [['field' => 'operations.0.value', 'code' => 'length']]];
    }

    /**
     * @param list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}> $rows
     * @param list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}> $expected
     */
    #[DataProvider('priceProvider')]
    public function testPrices(array $rows, string $field, string $operator, ?float $value, array $expected): void
    {
        $operation = new MassEditOperation($field, $operator, $value, 'EK', MassEditOperations::SCOPE_PRICE, 'number');
        static::assertSame($expected, MassEditOperations::prices($rows, $operation));
    }

    /**
     * @return iterable<string, array{0: list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>, 1: string, 2: string, 3: float|null, 4: list<array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}>}>
     */
    public static function priceProvider(): iterable
    {
        $rows = [self::row(1, 10.0, 12.0), self::row(10, 9.0, null)];
        yield 'set changes the first step' => [$rows, 'price', 'set', 11.5, [self::row(1, 11.5, 12.0), self::row(10, 9.0, null)]];
        yield 'set creates a price' => [[], 'price', 'set', 4.999, [self::row(1, 5.0, null)]];
        yield 'percent on all steps' => [$rows, 'price', 'percent', -10.0, [self::row(1, 9.0, 12.0), self::row(10, 8.1, null)]];
        yield 'add on all steps' => [$rows, 'price', 'add', 0.5, [self::row(1, 10.5, 12.0), self::row(10, 9.5, null)]];
        yield 'pseudo price on the first step' => [$rows, 'pseudoPrice', 'set', 15.0, [self::row(1, 10.0, 15.0), self::row(10, 9.0, null)]];
        yield 'no pseudo price without price' => [[], 'pseudoPrice', 'set', 15.0, []];
        yield 'pseudo price only where set' => [$rows, 'pseudoPrice', 'percent', 50.0, [self::row(1, 10.0, 18.0), self::row(10, 9.0, null)]];
        yield 'clear pseudo prices' => [$rows, 'pseudoPrice', 'clear', null, [self::row(1, 10.0, null), self::row(10, 9.0, null)]];
    }

    public function testNumbers(): void
    {
        static::assertSame(1.5, MassEditOperations::number('set', 3.0, 1.5, 3));
        static::assertSame(4.5, MassEditOperations::number('add', 3.0, 1.5, 3));
        static::assertSame(1.5, MassEditOperations::number('add', null, 1.5, 3));
        static::assertSame(3.3, MassEditOperations::number('percent', 3.0, 10.0, 2));
        static::assertNull(MassEditOperations::number('clear', 3.0, 0.0, 2));
        static::assertSame(-2, MassEditOperations::integer('subtract', 3, 5));
        static::assertSame(2147483647, MassEditOperations::integer('add', 2147483647, 5));
        static::assertNull(MassEditOperations::integer('clear', 3, 0));
    }

    /**
     * @return array{from: int, price: float, pseudoPrice: float|null, percent: float|null, regulationPrice: float|null}
     */
    private static function row(int $from, float $price, ?float $pseudoPrice): array
    {
        return ['from' => $from, 'price' => $price, 'pseudoPrice' => $pseudoPrice, 'percent' => null, 'regulationPrice' => null];
    }
}
