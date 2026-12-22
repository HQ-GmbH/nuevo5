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
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Listing\ListQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * List schema of the Admin API (C2b): parsing of limit, page, sort, filters, search and the keyset cursor.
 */
class ListDefinitionTest extends TestCase
{
    public function testDefaults(): void
    {
        $query = self::definition()->parse(Request::create('/x'));
        static::assertSame(25, $query->limit);
        static::assertSame(1, $query->page);
        static::assertSame(0, $query->offset());
        static::assertCount(1, $query->sort);
        static::assertSame('name', $query->sort[0]['column']->name);
        static::assertFalse($query->sort[0]['descending']);
        static::assertSame([], $query->filters);
        static::assertNull($query->search);
    }

    public function testFullRequest(): void
    {
        $query = self::definition()->parse(Request::create('/x', 'GET', [
            'limit' => '50',
            'page' => '3',
            'sort' => '-active,name',
            'filter' => ['active' => 'true', 'count' => ['gte' => '2', 'in' => '1,2,3'], 'createdAt' => ['lt' => '2026-12-17'], 'name' => ['contains' => 'pay']],
            'q' => '  paypal ',
        ]));
        static::assertSame(50, $query->limit);
        static::assertSame(100, $query->offset());
        static::assertTrue($query->sort[0]['descending']);
        static::assertSame('active', $query->sort[0]['column']->name);
        $filters = array_map(static fn (array $filter): array => [$filter['column']->name, $filter['operator'], $filter['value']], $query->filters);
        static::assertSame([
            ['active', 'eq', true],
            ['count', 'gte', 2],
            ['count', 'in', [1, 2, 3]],
            ['createdAt', 'lt', '2026-12-17 00:00:00'],
            ['name', 'contains', 'pay'],
        ], $filters);
        static::assertSame('paypal', $query->search);
    }

    public function testDateDecimalAndOptions(): void
    {
        $options = [['value' => 0, 'label' => 'Offen'], ['value' => 1, 'label' => 'Fertig']];
        $definition = new ListDefinition([
            new ListColumn('id', 'id', ListColumn::TYPE_INTEGER, sortable: true),
            new ListColumn('day', 'day', ListColumn::TYPE_DATE, filterable: true),
            new ListColumn('price', 'price', ListColumn::TYPE_DECIMAL, filterable: true),
            new ListColumn('state', 'state', ListColumn::TYPE_INTEGER, filterable: true, options: $options),
        ], 'id', 'id');
        $filters = $definition->parse(Request::create('/x', 'GET', ['filter' => ['day' => ['lte' => '2026-02-28'], 'price' => ['gt' => '-1.50']]]))->filters;
        static::assertSame(['2026-02-28', '-1.50'], array_column($filters, 'value'));

        /** @var array<string, array<string, mixed>> $columns */
        $columns = array_column($definition->describe()['columns'], null, 'name');
        static::assertSame($options, $columns['state']['options'] ?? null);
        static::assertArrayNotHasKey('options', $columns['day']);
        static::assertSame(['eq', 'lt', 'lte', 'gt', 'gte'], $columns['day']['filters']);

        foreach (['day' => ['2026-02-30', '28.02.2026', '2026-02-28 10:00:00'], 'price' => ['1,5', '1e3', '.5', '']] as $name => $values) {
            foreach ($values as $value) {
                try {
                    $definition->parse(Request::create('/x', 'GET', ['filter' => [$name => ['gt' => $value]]]));
                    static::fail('accepted ' . $value);
                } catch (ProblemException $exception) {
                    static::assertSame(400, $exception->toArray()['status']);
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'limit too high' => [['limit' => '501']];
        yield 'limit zero' => [['limit' => '0']];
        yield 'limit not a number' => [['limit' => '1e3']];
        yield 'page negative' => [['page' => '-1']];
        yield 'unknown sort' => [['sort' => 'password']];
        yield 'not sortable' => [['sort' => 'secret']];
        yield 'too many sort columns' => [['sort' => 'name,active,count,createdAt']];
        yield 'unknown filter' => [['filter' => ['password' => 'x']]];
        yield 'not filterable' => [['filter' => ['secret' => 'x']]];
        yield 'operator not allowed' => [['filter' => ['active' => ['gt' => '1']]]];
        yield 'unknown operator' => [['filter' => ['name' => ['like' => 'x']]]];
        yield 'nested value' => [['filter' => ['name' => ['eq' => ['x']]]]];
        yield 'integer filter' => [['filter' => ['count' => '1.5']]];
        yield 'boolean filter' => [['filter' => ['active' => 'yes']]];
        yield 'date filter' => [['filter' => ['createdAt' => ['lt' => 'yesterday']]]];
        yield 'filter not an array' => [['filter' => 'x']];
        yield 'search too long' => [['q' => str_repeat('a', 101)]];
        yield 'cursor not base64url' => [['after' => 'a+b']];
        yield 'cursor not json' => [['after' => 'bm90IGpzb24']];
        yield 'cursor of another sort' => [['after' => ListDefinition::encodeCursor('-name', ['x', 1]), 'sort' => 'name']];
        yield 'cursor with too few values' => [['after' => ListDefinition::encodeCursor('name', ['x'])]];
        yield 'cursor with nested value' => [['after' => rtrim(strtr(base64_encode('{"s":"name","v":[["x"],1]}'), '+/', '-_'), '=')]];
        yield 'cursor without tie-breaker' => [['after' => ListDefinition::encodeCursor('name', ['x', null])]];
        yield 'cursor too long' => [['after' => str_repeat('a', 2049)]];
        yield 'cursor and page' => [['after' => ListDefinition::encodeCursor('name', ['x', 1]), 'page' => '2']];
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidRequests')]
    public function testInvalidRequestsAreRejected(array $parameters): void
    {
        try {
            self::definition()->parse(Request::create('/x', 'GET', $parameters));
            static::fail('A ProblemException was expected.');
        } catch (ProblemException $problem) {
            static::assertSame(400, $problem->getStatus());
        }
    }

    public function testCursor(): void
    {
        $query = self::definition()->parse(Request::create('/x', 'GET', ['sort' => '-count,name', 'after' => ListDefinition::encodeCursor('-count,name', [3, 'Zähler', 17])]));
        static::assertSame([3, 'Zähler', 17], $query->after);
        static::assertSame(0, $query->offset());
        static::assertSame('-count,name', $query->sortKey());

        $query = self::definition()->parse(Request::create('/x', 'GET', ['after' => ListDefinition::encodeCursor('name', [null, 5]), 'page' => '1']));
        static::assertSame([null, 5], $query->after);
    }

    /**
     * Net prices such as 84.03361344537815 have more digits than a cast to string keeps.
     */
    public function testCursorKeepsAllDigitsOfNumbers(): void
    {
        $price = 84.03361344537815;
        $query = self::definition()->parse(Request::create('/x', 'GET', ['sort' => '-count', 'after' => ListDefinition::encodeCursor('-count', [$price, 17])]));
        $builder = new QueryBuilder(static::createStub(Connection::class));
        $builder->select('t.id')->from('t');
        self::definition()->apply($builder, new ListQuery($query->limit, 1, $query->sort, [], null, $query->after, false));

        static::assertSame(['84.03361344537815', 17], array_values($builder->getParameters()));
    }

    public function testResultHasCursorOnlyForFullPages(): void
    {
        $query = self::definition()->parse(Request::create('/x', 'GET', ['limit' => '2']));
        $rows = [
            ['id' => 1, 'nv5_key_0' => 'a', 'nv5_key_1' => 1],
            ['id' => 2, 'nv5_key_0' => null, 'nv5_key_1' => '2'],
        ];

        $result = ListDefinition::result([['id' => 1], ['id' => 2]], 5, $query, $rows);
        static::assertSame(['total' => 5, 'page' => 1, 'limit' => 2, 'next' => ListDefinition::encodeCursor('name', [null, '2'])], $result['meta']);
        static::assertSame([['id' => 1], ['id' => 2]], $result['data']);

        static::assertNull(ListDefinition::result([['id' => 1]], 5, $query, [$rows[0]])['meta']['next']);
        static::assertNull(ListDefinition::result([], 5, $query)['meta']['next']);
    }

    public function testSearchNeedsSearchableColumns(): void
    {
        $definition = new ListDefinition([new ListColumn('name', 't.name')], 'name', 't.id');
        $this->expectException(ProblemException::class);
        $definition->parse(Request::create('/x', 'GET', ['q' => 'x']));
    }

    public function testDescribe(): void
    {
        $schema = self::definition()->describe();
        static::assertSame('name', $schema['defaultSort']);
        static::assertSame(500, $schema['maxLimit']);
        $columns = array_column($schema['columns'], null, 'name');
        static::assertSame(['eq', 'ne', 'contains', 'in'], $columns['name']['filters']);
        static::assertSame(['eq'], $columns['active']['filters']);
        static::assertSame([], $columns['secret']['filters']);
        static::assertFalse($columns['secret']['sortable']);
        static::assertFalse($columns['name']['slowSort']);
    }

    public function testSlowSortOnlyForSortableColumns(): void
    {
        static::assertTrue((new ListColumn('attr.attr1', 'at.attr1', slowSort: true))->describe()['slowSort']);
        static::assertFalse((new ListColumn('attr.attr1', 'at.attr1', sortable: false, slowSort: true))->describe()['slowSort']);
    }

    public function testDefinitionErrorsAreProgrammingErrors(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ListDefinition([new ListColumn('name', 't.name')], 'unknown', 't.id');
    }

    public function testColumnNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ListColumn('na-me', 't.name');
    }

    public function testColumnNamesWithColumnOfFreeTextField(): void
    {
        $definition = new ListDefinition([new ListColumn('id', 'd.id', ListColumn::TYPE_INTEGER), new ListColumn('attr.attr_1', 'at.`attr_1`')], 'id', 'd.id');
        $query = $definition->parse(Request::create('/x', 'GET', ['sort' => '-attr.attr_1', 'filter' => ['attr.attr_1' => ['contains' => 'x']]]));
        static::assertSame('attr.attr_1', $query->sort[0]['column']->name);
        static::assertTrue($query->sort[0]['descending']);
        static::assertSame('attr.attr_1', $query->filters[0]['column']->name);

        $this->expectException(InvalidArgumentException::class);
        new ListColumn('attr.a-b', 'at.x');
    }

    public function testColumnsOfLinkedRows(): void
    {
        $column = new ListColumn('articleNumber', 'd.articleordernumber', sortable: false, exists: 'FROM s_order_details d WHERE d.orderID = o.id', operators: ['contains']);
        static::assertSame(['contains'], $column->operators());
        $definition = new ListDefinition([new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER), $column], 'id', 'o.id');

        $query = $definition->parse(Request::create('/x', 'GET', ['filter' => ['articleNumber' => ['contains' => 'SW1']]]));
        static::assertSame('contains', $query->filters[0]['operator']);

        $this->expectException(ProblemException::class);
        $definition->parse(Request::create('/x', 'GET', ['filter' => ['articleNumber' => 'SW1']]));
    }

    public function testLinkedColumnsCannotBeSorted(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ListColumn('documentNumber', 'doc.docID', exists: 'FROM s_order_documents doc WHERE doc.orderID = o.id');
    }

    public function testOperatorsMustBelongToTheType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ListColumn('flag', 't.flag', ListColumn::TYPE_BOOLEAN, operators: ['contains']);
    }

    private static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('name', 't.name', searchable: true),
            new ListColumn('active', 't.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('count', 't.count', ListColumn::TYPE_INTEGER),
            new ListColumn('createdAt', 't.created_at', ListColumn::TYPE_DATETIME),
            new ListColumn('secret', 't.secret', sortable: false, filterable: false),
        ], 'name', 't.id');
    }
}
