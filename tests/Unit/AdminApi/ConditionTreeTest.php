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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use InvalidArgumentException;
use Nuevo5\AdminApi\Filter\ConditionGroup;
use Nuevo5\AdminApi\Filter\ConditionTree;
use Nuevo5\AdminApi\Filter\FilterField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Filter builder (C3c12): checking condition trees and translating them to SQL with bound parameters.
 */
class ConditionTreeTest extends TestCase
{
    public function testDescribe(): void
    {
        $fields = self::tree()->describe();
        static::assertSame(['active', 'stock', 'name', 'released', 'supplier', 'group', 'category', 'price'], array_column($fields, 'name'));
        static::assertSame(['eq'], $fields[0]['operators']);
        static::assertSame('id', $fields[4]['optionType']);
        static::assertSame('suppliers', $fields[4]['optionSource']);
        static::assertSame(['name' => 'customerGroup', 'options' => [['value' => 'EK', 'label' => 'Shop'], ['value' => 'H', 'label' => 'Dealer']]], $fields[7]['parameter']);
    }

    public function testFieldDefinitionsAreChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilterField('price', FilterField::TYPE_NUMBER, 'p.price', 'FROM p WHERE p.group = {parameter}');
    }

    public function testFieldsMustBeUnique(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ConditionTree([new FilterField('a', FilterField::TYPE_TEXT, 'a.a'), new FilterField('a', FilterField::TYPE_TEXT, 'a.b')]);
    }

    public function testEmptyTree(): void
    {
        $result = self::tree()->parse([]);
        static::assertSame([], $result['errors']);
        static::assertNotNull($result['group']);
        static::assertTrue($result['group']->isEmpty());
        static::assertNull(self::tree()->compile(self::builder(), $result['group']));
    }

    public function testCompileNestedTree(): void
    {
        $tree = self::tree();
        $result = $tree->parse([
            'match' => 'all',
            'conditions' => [
                ['field' => 'active', 'operator' => 'eq', 'value' => true],
                ['match' => 'any', 'conditions' => [
                    ['field' => 'stock', 'operator' => 'lte', 'value' => 0],
                    ['field' => 'name', 'operator' => 'contains', 'value' => '50%_off'],
                ]],
            ],
        ]);
        static::assertSame([], $result['errors']);
        static::assertNotNull($result['group']);
        static::assertSame(3, $result['group']->count());

        $builder = self::builder();
        static::assertSame(
            '((COALESCE(a.active, 0) = 1) AND ((d.instock <= :dcValue1) OR (a.name LIKE :dcValue2)))',
            $tree->compile($builder, $result['group'])
        );
        static::assertSame(['dcValue1' => 0, 'dcValue2' => '%50\%\_off%'], $builder->getParameters());
    }

    /**
     * @param array<string, mixed> $condition
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('conditionProvider')]
    public function testCompileCondition(array $condition, string $sql, array $parameters): void
    {
        $tree = self::tree();
        $result = $tree->parse(['conditions' => [$condition]]);
        static::assertSame([], $result['errors']);
        static::assertNotNull($result['group']);
        $builder = self::builder();
        static::assertSame('(' . $sql . ')', $tree->compile($builder, $result['group']));
        static::assertSame($parameters, $builder->getParameters());
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: array<string, mixed>}>
     */
    public static function conditionProvider(): iterable
    {
        yield 'inactive also matches NULL' => [['field' => 'active', 'operator' => 'eq', 'value' => false], '((COALESCE(a.active, 0) = 1) IS NOT TRUE)', []];
        yield 'not equal also matches NULL' => [['field' => 'name', 'operator' => 'ne', 'value' => 'Shirt'], '((a.name = :dcValue1) IS NOT TRUE)', ['dcValue1' => 'Shirt']];
        yield 'starts with' => [['field' => 'name', 'operator' => 'startsWith', 'value' => 'SW'], '(a.name LIKE :dcValue1)', ['dcValue1' => 'SW%']];
        yield 'empty text' => [['field' => 'name', 'operator' => 'empty'], "((a.name IS NOT NULL AND a.name <> '') IS NOT TRUE)", []];
        yield 'date' => [['field' => 'released', 'operator' => 'gte', 'value' => '2026-12-01'], '(d.releasedate >= :dcValue1)', ['dcValue1' => '2026-12-01']];
        yield 'options' => [['field' => 'supplier', 'operator' => 'notIn', 'value' => [3, 2, 3]], '((s.id IN (:dcValue1)) IS NOT TRUE)', ['dcValue1' => [3, 2]]];
        yield 'option without value' => [['field' => 'supplier', 'operator' => 'empty'], '((COALESCE(s.id, 0) > 0) IS NOT TRUE)', []];
        yield 'key options' => [['field' => 'group', 'operator' => 'in', 'value' => ['EK']], '(a.pricegroup IN (:dcValue1))', ['dcValue1' => ['EK']]];
        yield 'linked rows' => [['field' => 'category', 'operator' => 'in', 'value' => [5]], 'EXISTS (SELECT 1 FROM s_articles_categories_ro c WHERE c.articleID = a.id AND c.categoryID IN (:dcValue1))', ['dcValue1' => [5]]];
        yield 'no linked rows' => [['field' => 'category', 'operator' => 'notIn', 'value' => [5]], 'NOT EXISTS (SELECT 1 FROM s_articles_categories_ro c WHERE c.articleID = a.id AND c.categoryID IN (:dcValue1))', ['dcValue1' => [5]]];
        yield 'parameter' => [
            ['field' => 'price', 'operator' => 'gt', 'value' => 9.5, 'parameter' => 'H'],
            'EXISTS (SELECT 1 FROM s_articles_prices p WHERE p.articledetailsID = d.id AND p.pricegroup = :dcValue1 AND p.price > :dcValue2)',
            ['dcValue1' => 'H', 'dcValue2' => '9.5'],
        ];
        yield 'whole number as decimal' => [
            ['field' => 'price', 'operator' => 'eq', 'value' => 10.0, 'parameter' => 'EK'],
            'EXISTS (SELECT 1 FROM s_articles_prices p WHERE p.articledetailsID = d.id AND p.pricegroup = :dcValue1 AND p.price = :dcValue2)',
            ['dcValue1' => 'EK', 'dcValue2' => '10'],
        ];
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('invalidProvider')]
    public function testInvalidTrees(mixed $input, array $errors): void
    {
        $result = self::tree()->parse($input);
        static::assertNull($result['group']);
        static::assertSame($errors, $result['errors']);
    }

    /**
     * @return iterable<string, array{0: mixed, 1: list<array{field: string, code: string}>}>
     */
    public static function invalidProvider(): iterable
    {
        yield 'not an object' => ['all', [['field' => 'conditions', 'code' => 'type']]];
        yield 'list' => [[['field' => 'name']], [['field' => 'conditions', 'code' => 'type']]];
        yield 'unknown key and match' => [['match' => 'none', 'sql' => '1=1'], [['field' => 'conditions.sql', 'code' => 'unknown'], ['field' => 'conditions.match', 'code' => 'option']]];
        yield 'unknown field' => [['conditions' => [['field' => 'a.id', 'operator' => 'eq', 'value' => 1]]], [['field' => 'conditions.conditions.0.field', 'code' => 'unknown']]];
        yield 'operator of another type' => [['conditions' => [['field' => 'stock', 'operator' => 'contains', 'value' => '1']]], [['field' => 'conditions.conditions.0.operator', 'code' => 'option']]];
        yield 'operator not offered' => [['conditions' => [['field' => 'price', 'operator' => 'empty', 'parameter' => 'EK']]], [['field' => 'conditions.conditions.0.operator', 'code' => 'option']]];
        yield 'missing value' => [['conditions' => [['field' => 'stock', 'operator' => 'gt']]], [['field' => 'conditions.conditions.0.value', 'code' => 'required']]];
        yield 'value with empty' => [['conditions' => [['field' => 'stock', 'operator' => 'empty', 'value' => 1]]], [['field' => 'conditions.conditions.0.value', 'code' => 'type']]];
        yield 'text for number' => [['conditions' => [['field' => 'stock', 'operator' => 'gt', 'value' => '1']]], [['field' => 'conditions.conditions.0.value', 'code' => 'type']]];
        yield 'empty text' => [['conditions' => [['field' => 'name', 'operator' => 'eq', 'value' => '']]], [['field' => 'conditions.conditions.0.value', 'code' => 'required']]];
        yield 'long text' => [['conditions' => [['field' => 'name', 'operator' => 'eq', 'value' => str_repeat('x', 256)]]], [['field' => 'conditions.conditions.0.value', 'code' => 'length']]];
        yield 'date' => [['conditions' => [['field' => 'released', 'operator' => 'eq', 'value' => '2026-02-30']]], [['field' => 'conditions.conditions.0.value', 'code' => 'format']]];
        yield 'option not allowed' => [['conditions' => [['field' => 'group', 'operator' => 'in', 'value' => ['EK', 'X']]]], [['field' => 'conditions.conditions.0.value.1', 'code' => 'option']]];
        yield 'option id' => [['conditions' => [['field' => 'supplier', 'operator' => 'in', 'value' => ['1']]]], [['field' => 'conditions.conditions.0.value.0', 'code' => 'type']]];
        yield 'no options' => [['conditions' => [['field' => 'supplier', 'operator' => 'in', 'value' => []]]], [['field' => 'conditions.conditions.0.value', 'code' => 'required']]];
        yield 'missing parameter' => [['conditions' => [['field' => 'price', 'operator' => 'gt', 'value' => 1]]], [['field' => 'conditions.conditions.0.parameter', 'code' => 'option']]];
        yield 'parameter not offered' => [['conditions' => [['field' => 'stock', 'operator' => 'gt', 'value' => 1, 'parameter' => 'EK']]], [['field' => 'conditions.conditions.0.parameter', 'code' => 'unknown']]];
        yield 'too deep' => [
            ['conditions' => [['conditions' => [['conditions' => [['conditions' => []]]]]]]],
            [['field' => 'conditions.conditions.0.conditions.0.conditions.0', 'code' => 'depth']],
        ];
        yield 'too many' => [
            ['conditions' => array_fill(0, ConditionTree::MAX_CONDITIONS + 1, ['field' => 'active', 'operator' => 'eq', 'value' => true])],
            [['field' => 'conditions.conditions', 'code' => 'length']],
        ];
        yield 'too many in groups' => [
            ['conditions' => [
                ['conditions' => array_fill(0, 30, ['field' => 'active', 'operator' => 'eq', 'value' => true])],
                ['conditions' => array_fill(0, 30, ['field' => 'active', 'operator' => 'eq', 'value' => true])],
            ]],
            [['field' => 'conditions', 'code' => 'length']],
        ];
    }

    public function testToArrayRoundTrip(): void
    {
        $input = [
            'match' => 'any',
            'conditions' => [
                ['field' => 'category', 'operator' => 'in', 'value' => [5, 7]],
                ['match' => 'all', 'conditions' => [['field' => 'price', 'operator' => 'lt', 'value' => 5, 'parameter' => 'EK']]],
            ],
        ];
        $group = self::tree()->parse($input)['group'];
        static::assertInstanceOf(ConditionGroup::class, $group);
        static::assertSame($input, $group->toArray());
        static::assertSame([5, 7], $group->valuesOf('category'));
        static::assertSame($input, self::tree()->parse($group->toArray())['group']?->toArray());
    }

    private static function tree(): ConditionTree
    {
        return new ConditionTree([
            new FilterField('active', FilterField::TYPE_BOOLEAN, 'a.active'),
            new FilterField('stock', FilterField::TYPE_INTEGER, 'd.instock'),
            new FilterField('name', FilterField::TYPE_TEXT, 'a.name'),
            new FilterField('released', FilterField::TYPE_DATE, 'd.releasedate'),
            new FilterField('supplier', FilterField::TYPE_OPTION, 's.id', optionSource: 'suppliers'),
            new FilterField('group', FilterField::TYPE_OPTION, 'a.pricegroup', options: [['value' => 'EK', 'label' => 'Shop']], optionType: FilterField::OPTION_KEY),
            new FilterField('category', FilterField::TYPE_OPTION, 'c.categoryID', 'FROM s_articles_categories_ro c WHERE c.articleID = a.id', operators: ['in', 'notIn']),
            new FilterField(
                'price',
                FilterField::TYPE_NUMBER,
                'p.price',
                'FROM s_articles_prices p WHERE p.articledetailsID = d.id AND p.pricegroup = {parameter}',
                parameter: 'customerGroup',
                parameterOptions: [['value' => 'EK', 'label' => 'Shop'], ['value' => 'H', 'label' => 'Dealer']],
                operators: ['eq', 'lt', 'lte', 'gt', 'gte'],
            ),
        ]);
    }

    private static function builder(): QueryBuilder
    {
        return new QueryBuilder(static::createStub(Connection::class));
    }
}
