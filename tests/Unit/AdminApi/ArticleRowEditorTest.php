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

use Nuevo5\AdminApi\Article\ArticleRowEditor;
use Nuevo5\AdminApi\Article\MassEditOperation;
use Nuevo5\AdminApi\Controller\ArticleController;
use Nuevo5\AdminApi\Listing\ListColumn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Row editing of the article overview and free text fields as columns (C3c13): checking the values of a row.
 */
class ArticleRowEditorTest extends TestCase
{
    private const ATTRIBUTES = [
        ['name' => 'attr1', 'type' => 'text', 'label' => 'Note', 'maxLength' => 20],
        ['name' => 'attr2', 'type' => 'integer', 'label' => 'Pieces'],
        ['name' => 'attr3', 'type' => 'boolean', 'label' => 'Bulky'],
        ['name' => 'attr4', 'type' => 'text', 'label' => 'Locked', 'readOnly' => true],
        ['name' => 'nuevo5_gpsr_warnings', 'type' => 'textarea', 'label' => 'Warnings'],
        ['name' => 'attr5', 'type' => 'media', 'label' => 'Unknown type'],
    ];

    public function testValidValues(): void
    {
        $result = ArticleRowEditor::operations([
            'name' => 'Shirt',
            'number' => 'SW10001',
            'ean' => null,
            'active' => false,
            'inStock' => -3,
            'releaseDate' => null,
            'price' => 11.9,
            'pseudoPrice' => null,
            'attr.attr1' => 'blue',
            'attr.attr2' => null,
        ], self::ATTRIBUTES, true, 19.0);
        static::assertSame([], $result['errors']);
        $byField = [];
        foreach ($result['operations'] as $operation) {
            $byField[$operation->field] = $operation;
        }
        static::assertSame(['name', 'number', 'ean', 'active', 'inStock', 'releaseDate', 'price', 'pseudoPrice', 'attr.attr1', 'attr.attr2'], array_keys($byField));
        static::assertSame('article', $byField['name']->scope);
        static::assertSame('variant', $byField['number']->scope);
        static::assertSame('clear', $byField['ean']->operator);
        static::assertSame('clear', $byField['releaseDate']->operator);
        static::assertSame(-3, $byField['inStock']->value);
        static::assertSame('EK', $byField['price']->customerGroup);
        static::assertSame(11.9, $byField['price']->value);
        // "no pseudo price" is stored as 0
        static::assertSame(['field' => 'pseudoPrice', 'operator' => 'set', 'value' => 0.0, 'customerGroup' => 'EK'], $byField['pseudoPrice']->toArray());
        static::assertSame('attr1', $byField['attr.attr1']->column());
        static::assertSame('clear', $byField['attr.attr2']->operator);
        static::assertContainsOnlyInstancesOf(MassEditOperation::class, $result['operations']);
    }

    public function testNetPricesForCustomerGroupWithoutTaxInput(): void
    {
        $result = ArticleRowEditor::operations(['price' => 11.9], self::ATTRIBUTES, false, 19.0);
        static::assertSame([], $result['errors']);
        static::assertSame(10.0, $result['operations'][0]->value);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidValues(mixed $values, array $errors): void
    {
        $result = ArticleRowEditor::operations($values, self::ATTRIBUTES, true, 19.0);
        static::assertSame($errors, $result['errors']);
        static::assertSame([], $result['operations']);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: list<array{field: string, code: string}>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'no object' => [['a', 'b'], [['field' => 'values', 'code' => 'type']]];
        yield 'empty' => [[], [['field' => 'values', 'code' => 'required']]];
        yield 'unknown field' => [['supplier' => 3], [['field' => 'supplier', 'code' => 'unknown']]];
        yield 'empty name' => [['name' => null], [['field' => 'name', 'code' => 'required']]];
        yield 'number not text' => [['number' => 5], [['field' => 'number', 'code' => 'type']]];
        yield 'empty stock' => [['inStock' => null], [['field' => 'inStock', 'code' => 'required']]];
        yield 'stock not a number' => [['inStock' => '5'], [['field' => 'inStock', 'code' => 'type']]];
        yield 'negative minimum stock' => [['stockMin' => -1], [['field' => 'stockMin', 'code' => 'min']]];
        yield 'price zero' => [['price' => 0], [['field' => 'price', 'code' => 'min']]];
        yield 'empty price' => [['price' => null], [['field' => 'price', 'code' => 'required']]];
        yield 'date' => [['releaseDate' => '31.12.2026'], [['field' => 'releaseDate', 'code' => 'type']]];
        yield 'read-only free text field' => [['attr.attr4' => 'x'], [['field' => 'attr.attr4', 'code' => 'unknown']]];
        yield 'legal free text field' => [['attr.nuevo5_gpsr_warnings' => 'x'], [['field' => 'attr.nuevo5_gpsr_warnings', 'code' => 'unknown']]];
        yield 'unknown free text field' => [['attr.attr9' => 'x'], [['field' => 'attr.attr9', 'code' => 'unknown']]];
        yield 'empty yes/no field' => [['attr.attr3' => null], [['field' => 'attr.attr3', 'code' => 'required']]];
        yield 'too long free text' => [['attr.attr1' => str_repeat('x', 21)], [['field' => 'attr.attr1', 'code' => 'length']]];
        yield 'several' => [['name' => null, 'active' => 'yes'], [['field' => 'name', 'code' => 'required'], ['field' => 'active', 'code' => 'type']]];
    }

    public function testChangedOfTheList(): void
    {
        static::assertSame('2026-12-20 10:15:00', ArticleRowEditor::changed('2026-12-20T10:15:00+01:00'));
        static::assertSame('2026-12-20 10:15:00', ArticleRowEditor::changed('2026-12-20 10:15:00'));
        static::assertNull(ArticleRowEditor::changed(null));
        static::assertSame(5, ArticleRowEditor::changed(5));
    }

    public function testFreeTextFieldsAsColumns(): void
    {
        $columns = ArticleController::attributeColumns(array_merge(self::ATTRIBUTES, [['name' => 'bad-name', 'type' => 'text']]));
        static::assertSame(['attr.attr1', 'attr.attr2', 'attr.attr3', 'attr.attr4', 'attr.nuevo5_gpsr_warnings'], array_keys($columns));

        $schema = array_column(ArticleController::definition(array_values($columns))->describe()['columns'], null, 'name');
        static::assertSame(['eq', 'contains'], $schema['attr.attr1']['filters']);
        static::assertTrue($schema['attr.attr1']['sortable']);
        static::assertSame(ListColumn::TYPE_INTEGER, $schema['attr.attr2']['type']);
        static::assertSame(['eq'], $schema['attr.attr3']['filters']);
        static::assertSame(['contains'], $schema['attr.nuevo5_gpsr_warnings']['filters']);
        static::assertArrayNotHasKey('attr.attr5', $schema);
    }
}
