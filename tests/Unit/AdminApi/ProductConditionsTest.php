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

use Nuevo5\AdminApi\Form\ProductConditions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition as C;

class ProductConditionsTest extends TestCase
{
    private const NS = 'Shopware\Bundle\SearchBundle\Condition\\';
    private const COLUMNS = ['attr1' => 'string', 'size' => 'integer', 'since' => 'date', 'at' => 'datetime', 'vegan' => 'boolean'];

    /**
     * One of each type, as the API takes it and as the Ext JS backend stores it.
     *
     * @return iterable<string, array{array<string, mixed>, string, mixed}>
     */
    public static function conditions(): iterable
    {
        yield 'price' => [['type' => 'price', 'minPrice' => 10.5, 'maxPrice' => null], 'PriceCondition', ['minPrice' => 10.5, 'maxPrice' => null]];
        yield 'pseudo price' => [['type' => 'hasPseudoPrice'], 'HasPseudoPriceCondition', 1];
        yield 'manufacturer' => [['type' => 'manufacturer', 'manufacturerIds' => [3, 1]], 'ManufacturerCondition', ['manufacturerIds' => [3, 1]]];
        yield 'category' => [['type' => 'category', 'categoryIds' => [5]], 'CategoryCondition', ['categoryIds' => [5]]];
        yield 'property' => [['type' => 'property', 'groupId' => 7, 'valueIds' => [21, 22]], 'PropertyCondition|7', ['groupId' => 7, 'valueIds' => [21, 22], 'groupName' => 'Farbe']];
        yield 'text field' => [['type' => 'productAttribute', 'field' => 'attr1', 'operator' => 'IN', 'value' => ['a', 'b']], 'ProductAttributeCondition|attr1', ['field' => 'attr1', 'operator' => 'IN', 'value' => ['a', 'b'], 'type' => 'string']];
        yield 'number field' => [['type' => 'productAttribute', 'field' => 'size', 'operator' => 'BETWEEN', 'value' => ['min' => 3, 'max' => null]], 'ProductAttributeCondition|size', ['field' => 'size', 'operator' => 'BETWEEN', 'value' => ['min' => 3, 'max' => null], 'type' => 'integer']];
        yield 'date field' => [['type' => 'productAttribute', 'field' => 'since', 'operator' => '>=', 'value' => '2026-01-05'], 'ProductAttributeCondition|since', ['field' => 'since', 'operator' => '>=', 'value' => '2026-01-05T00:00:00', 'type' => 'date']];
        yield 'date and time field' => [['type' => 'productAttribute', 'field' => 'at', 'operator' => '<', 'value' => '2026-01-05 08:30:00'], 'ProductAttributeCondition|at', ['field' => 'at', 'operator' => '<', 'value' => '2026-01-05T08:30:00', 'type' => 'datetime']];
        yield 'yes or no field' => [['type' => 'productAttribute', 'field' => 'vegan', 'operator' => '=', 'value' => 1], 'ProductAttributeCondition|vegan', ['field' => 'vegan', 'operator' => '=', 'value' => 1, 'type' => 'boolean']];
        yield 'search term' => [['type' => 'searchTerm', 'term' => 'Shirt'], 'SearchTermCondition', ['term' => 'Shirt']];
        yield 'immediate delivery' => [['type' => 'immediateDelivery'], 'ImmediateDeliveryCondition', 1];
        yield 'closeout' => [['type' => 'closeout'], 'CloseoutCondition', 1];
        yield 'new' => [['type' => 'isNew'], 'IsNewCondition', 1];
        yield 'created' => [['type' => 'createDate', 'days' => 30], 'CreateDateCondition', ['days' => 30]];
        yield 'release' => [['type' => 'releaseDate', 'direction' => 'future', 'days' => 14], 'ReleaseDateCondition', ['direction' => 'future', 'days' => 14]];
        yield 'sales' => [['type' => 'sales', 'minSales' => 5], 'SalesCondition', ['minSales' => 5]];
        yield 'votes' => [['type' => 'voteAverage', 'average' => 3.5], 'VoteAverageCondition', ['average' => 3.5]];
        yield 'weight' => [['type' => 'weight', 'minWeight' => null, 'maxWeight' => 1.25], 'WeightCondition', ['minWeight' => null, 'maxWeight' => 1.25]];
        yield 'height' => [['type' => 'height', 'minHeight' => 1.5, 'maxHeight' => 2.5], 'HeightCondition', ['minHeight' => 1.5, 'maxHeight' => 2.5]];
        yield 'width' => [['type' => 'width', 'minWidth' => 1.5, 'maxWidth' => null], 'WidthCondition', ['minWidth' => 1.5, 'maxWidth' => null]];
        yield 'length' => [['type' => 'length', 'minLength' => 1.5, 'maxLength' => null], 'LengthCondition', ['minLength' => 1.5, 'maxLength' => null]];
    }

    /**
     * @param array<string, mixed> $condition
     */
    #[DataProvider('conditions')]
    public function testStoresAndReadsTheFormatOfTheExtJsBackend(array $condition, string $key, mixed $arguments): void
    {
        $conditions = new ProductConditions(self::COLUMNS);
        $checked = $conditions->check([$condition]);
        static::assertSame([], $checked['errors']);
        static::assertSame([$condition], $checked['conditions']);

        $json = $conditions->toStored($checked['conditions'], [], [7 => 'Farbe']);
        static::assertSame([self::NS . $key => $arguments], json_decode((string) $json, true));
        static::assertSame(['conditions' => [$condition], 'unsupported' => []], $conditions->fromStored($json));

        $objects = ProductConditions::create($checked['conditions']);
        static::assertCount(1, $objects);
        static::assertSame(self::NS . explode('|', $key)[0], $objects[0]::class);
    }

    public function testEveryTypeIsCovered(): void
    {
        $covered = array_unique(array_map(static fn (array $set): string => $set[0]['type'], array_values(iterator_to_array(self::conditions()))));
        $types = array_column(ProductConditions::describe(), 'type');
        sort($covered);
        sort($types);
        static::assertSame($types, $covered);
    }

    public function testChecksEachCondition(): void
    {
        $result = (new ProductConditions(self::COLUMNS))->check([
            ['type' => 'price', 'minPrice' => 0, 'maxPrice' => null],
            ['type' => 'weight', 'minWeight' => 5, 'maxWeight' => 2],
            ['type' => 'Shopware\Components\Foo'],
            ['type' => 'isNew', 'extra' => 1],
            ['type' => 'manufacturer', 'manufacturerIds' => []],
            ['type' => 'category', 'categoryIds' => ['1']],
            ['type' => 'voteAverage', 'average' => 6],
            ['type' => 'createDate', 'days' => 0],
            ['type' => 'productAttribute', 'field' => 'password', 'operator' => '=', 'value' => 'x'],
            ['type' => 'productAttribute', 'field' => 'attr1', 'operator' => '=', 'value' => null],
            ['type' => 'productAttribute', 'field' => 'attr1', 'operator' => 'CONTAINS', 'value' => ''],
            ['type' => 'productAttribute', 'field' => 'size', 'operator' => '>', 'value' => 'groß'],
            ['type' => 'productAttribute', 'field' => 'size', 'operator' => 'BETWEEN', 'value' => ['min' => 5, 'max' => 2]],
            ['type' => 'productAttribute', 'field' => 'since', 'operator' => '>', 'value' => '2026-02-30'],
            ['type' => 'productAttribute', 'field' => 'attr1', 'operator' => '=', 'value' => ''],
            ['type' => 'productAttribute', 'field' => 'attr1', 'operator' => '!=', 'value' => 'x'],
            ['type' => 'property', 'groupId' => 1, 'valueIds' => [1]],
            ['type' => 'property', 'groupId' => 2, 'valueIds' => [2]],
            ['type' => 'sales', 'minSales' => 2],
            ['type' => 'sales', 'minSales' => 3],
            ['type' => 'productAttribute', 'field' => 'at', 'operator' => '=', 'value' => ''],
        ]);

        static::assertSame([
            ['field' => 'conditions.0.minPrice', 'code' => 'required'],
            ['field' => 'conditions.1.maxWeight', 'code' => 'range'],
            ['field' => 'conditions.2.type', 'code' => 'option'],
            ['field' => 'conditions.3.extra', 'code' => 'unknown'],
            ['field' => 'conditions.4.manufacturerIds', 'code' => 'required'],
            ['field' => 'conditions.5.categoryIds', 'code' => 'type'],
            ['field' => 'conditions.6.average', 'code' => 'max'],
            ['field' => 'conditions.7.days', 'code' => 'min'],
            ['field' => 'conditions.8.field', 'code' => 'option'],
            ['field' => 'conditions.9.value', 'code' => 'required'],
            ['field' => 'conditions.10.value', 'code' => 'required'],
            ['field' => 'conditions.11.value', 'code' => 'type'],
            ['field' => 'conditions.12.value', 'code' => 'range'],
            ['field' => 'conditions.13.value', 'code' => 'type'],
            ['field' => 'conditions.15.field', 'code' => 'duplicate'],
            ['field' => 'conditions.19.type', 'code' => 'duplicate'],
            ['field' => 'conditions.20.value', 'code' => 'required'],
        ], $result['errors']);
        static::assertSame(['productAttribute', 'property', 'property', 'sales'], array_column($result['conditions'], 'type'));
    }

    public function testReadsWhatOlderVersionsStored(): void
    {
        $read = (new ProductConditions(self::COLUMNS))->fromStored((string) json_encode([
            C\PriceCondition::class => ['minPrice' => 0, 'maxPrice' => '19.99'],
            C\PropertyCondition::class . '|4' => ['valueIds' => ['21', 22], 'groupId' => '4', 'groupName' => 'Farbe'],
            C\ProductAttributeCondition::class . '|undefined' => ['field' => 'size', 'operator' => '>', 'value' => '3'],
            C\ProductAttributeCondition::class . '|size' => ['field' => 'size', 'operator' => '<', 'value' => '9', 'type' => 'integer'],
            C\ProductAttributeCondition::class . '|gone' => ['field' => 'gone', 'operator' => '=', 'value' => 'x'],
            C\CloseoutCondition::class => [],
            C\SalesCondition::class => null,
            C\ShippingFreeCondition::class => 1,
            'Acme\VipCondition' => ['level' => 3],
        ]));

        static::assertSame([
            ['type' => 'price', 'minPrice' => null, 'maxPrice' => 19.99],
            ['type' => 'property', 'groupId' => 4, 'valueIds' => [21, 22]],
            ['type' => 'productAttribute', 'field' => 'size', 'operator' => '>', 'value' => 3],
            ['type' => 'closeout'],
        ], $read['conditions']);
        static::assertSame([
            C\ProductAttributeCondition::class . '|size',
            C\ProductAttributeCondition::class . '|gone',
            C\SalesCondition::class,
            C\ShippingFreeCondition::class,
            'Acme\VipCondition',
        ], array_keys($read['unsupported']));
        static::assertSame(['conditions' => [], 'unsupported' => []], (new ProductConditions())->fromStored(null));
        static::assertSame(['conditions' => [], 'unsupported' => []], (new ProductConditions())->fromStored('no JSON'));
    }

    public function testKeepsUnsupportedConditions(): void
    {
        $conditions = new ProductConditions();
        $json = $conditions->toStored([['type' => 'isNew']], ['Acme\VipCondition' => ['level' => 3]]);
        static::assertSame([C\IsNewCondition::class => 1, 'Acme\VipCondition' => ['level' => 3]], json_decode((string) $json, true));
        static::assertNull($conditions->toStored([]));
        static::assertSame([['field' => 'conditions', 'code' => 'type']], $conditions->check(null)['errors']);
        static::assertSame([['field' => 'x', 'code' => 'too_many']], $conditions->check(array_fill(0, 51, []), 'x')['errors']);
    }
}
