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

namespace Nuevo5\AdminApi\Listing;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use InvalidArgumentException;
use Nuevo5\AdminApi\Http\ProblemException;
use Symfony\Component\HttpFoundation\Request;

/**
 * List schema of the Admin API (C2b): which columns a list endpoint offers for sorting, filtering and search,
 * parsing of the query string against them, and applying the result to a DBAL query.
 *
 * Query string: limit (1–500, default 25), page (from 1), sort=name,-installedAt, filter[name]=value or
 * filter[name][op]=value (eq, ne, lt, lte, gt, gte, contains, in with comma-separated values), q (search).
 * Anything not declared here is rejected with 400; values are always bound as parameters.
 */
final class ListDefinition
{
    public const DEFAULT_LIMIT = 25;
    public const MAX_LIMIT = 500;
    private const MAX_PAGE = 100000;
    private const MAX_SORT = 3;
    private const MAX_IN = 100;
    private const MAX_TEXT = 255;
    private const MAX_SEARCH = 100;

    /**
     * @var array<string, ListColumn>
     */
    private readonly array $columns;

    /**
     * @param list<ListColumn> $columns
     * @param string           $defaultSort e.g. "label" or "-installedAt"
     * @param string           $tieBreaker  SQL expression that makes the order unique, e.g. "p.id"
     */
    public function __construct(array $columns, private readonly string $defaultSort, private readonly string $tieBreaker)
    {
        $byName = [];
        foreach ($columns as $column) {
            $byName[$column->name] = $column;
        }
        $this->columns = $byName;
        try {
            $this->parseSort($defaultSort);
        } catch (ProblemException $exception) {
            throw new InvalidArgumentException('The default sort must name sortable columns.', 0, $exception);
        }
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    public function describe(): array
    {
        return [
            'columns' => array_values(array_map(static fn (ListColumn $column): array => $column->describe(), $this->columns)),
            'defaultSort' => $this->defaultSort,
            'maxLimit' => self::MAX_LIMIT,
        ];
    }

    public function parse(Request $request): ListQuery
    {
        $limit = self::positiveInt($request->query->get('limit'), 'limit', self::DEFAULT_LIMIT, self::MAX_LIMIT);
        $page = self::positiveInt($request->query->get('page'), 'page', 1, self::MAX_PAGE);

        $sortParam = $request->query->get('sort');
        if ($sortParam !== null && !\is_string($sortParam)) {
            throw ProblemException::badRequest('"sort" must be a comma-separated list of columns.');
        }
        $sort = $this->parseSort($sortParam === null || $sortParam === '' ? $this->defaultSort : $sortParam);

        $filters = [];
        $filterParam = $request->query->all()['filter'] ?? [];
        if (!\is_array($filterParam)) {
            throw ProblemException::badRequest('"filter" must be given as filter[column]=value or filter[column][operator]=value.');
        }
        foreach ($filterParam as $name => $condition) {
            $column = $this->columns[(string) $name] ?? null;
            if ($column === null || !$column->filterable) {
                throw ProblemException::badRequest(sprintf('Filtering by "%s" is not possible.', $name));
            }
            $conditions = \is_array($condition) ? $condition : ['eq' => $condition];
            foreach ($conditions as $operator => $value) {
                $operator = (string) $operator;
                if (!\in_array($operator, $column->operators(), true)) {
                    throw ProblemException::badRequest(sprintf('Operator "%s" is not possible for "%s".', $operator, $column->name));
                }
                if (!\is_string($value)) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be text.', $column->name));
                }
                $filters[] = ['column' => $column, 'operator' => $operator, 'value' => self::filterValue($column, $operator, $value)];
            }
        }

        $search = $request->query->get('q');
        if ($search !== null) {
            if (!\is_string($search) || mb_strlen($search) > self::MAX_SEARCH) {
                throw ProblemException::badRequest(sprintf('"q" must be text of at most %d characters.', self::MAX_SEARCH));
            }
            $search = trim($search);
            if ($search === '') {
                $search = null;
            } elseif ($this->searchColumns() === []) {
                throw ProblemException::badRequest('This list has no search.');
            }
        }

        return new ListQuery($limit, $page, $sort, $filters, $search);
    }

    /**
     * Adds filters, search, order, limit and offset to the query, and returns the total number of rows
     * matching filters and search.
     */
    public function apply(QueryBuilder $builder, ListQuery $query): int
    {
        foreach ($query->filters as $filter) {
            $builder->andWhere(self::condition($builder, $filter['column'], $filter['operator'], $filter['value']));
        }
        if ($query->search !== null) {
            $parameter = $builder->createNamedParameter('%' . self::escapeLike($query->search) . '%');
            $builder->andWhere($builder->expr()->or(...array_map(
                static fn (ListColumn $column): string => self::linked($column, $column->expression . ' LIKE ' . $parameter),
                $this->searchColumns()
            )));
        }

        $count = clone $builder;
        $total = (int) $count->select('COUNT(*)')->resetOrderBy()->executeQuery()->fetchOne();

        foreach ($query->sort as $sort) {
            $builder->addOrderBy($sort['column']->expression, $sort['descending'] ? 'DESC' : 'ASC');
        }
        $builder->addOrderBy($this->tieBreaker, 'ASC');
        $builder->setMaxResults($query->limit)->setFirstResult($query->offset());

        return $total;
    }

    /**
     * Answer of a list endpoint.
     *
     * @param list<array<string, mixed>> $data
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int}}
     */
    public static function result(array $data, int $total, ListQuery $query): array
    {
        return ['data' => $data, 'meta' => ['total' => $total, 'page' => $query->page, 'limit' => $query->limit]];
    }

    /**
     * @return list<array{column: ListColumn, descending: bool}>
     */
    private function parseSort(string $value): array
    {
        $sort = [];
        $parts = explode(',', $value);
        if (\count($parts) > self::MAX_SORT) {
            throw ProblemException::badRequest(sprintf('"sort" takes at most %d columns.', self::MAX_SORT));
        }
        foreach ($parts as $part) {
            $descending = str_starts_with($part, '-');
            $name = $descending ? substr($part, 1) : $part;
            $column = $this->columns[$name] ?? null;
            if ($column === null || !$column->sortable) {
                throw ProblemException::badRequest(sprintf('Sorting by "%s" is not possible.', $name));
            }
            $sort[] = ['column' => $column, 'descending' => $descending];
        }

        return $sort;
    }

    /**
     * @return list<ListColumn>
     */
    private function searchColumns(): array
    {
        return array_values(array_filter($this->columns, static fn (ListColumn $column): bool => $column->searchable));
    }

    private static function positiveInt(mixed $value, string $name, int $default, int $max): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (!\is_string($value) || !ctype_digit($value) || (int) $value < 1 || (int) $value > $max) {
            throw ProblemException::badRequest(sprintf('"%s" must be a number from 1 to %d.', $name, $max));
        }

        return (int) $value;
    }

    /**
     * @return string|int|bool|list<string|int>
     */
    private static function filterValue(ListColumn $column, string $operator, string $value): string|int|bool|array
    {
        if ($operator === 'in') {
            $items = explode(',', $value);
            if (\count($items) > self::MAX_IN) {
                throw ProblemException::badRequest(sprintf('"in" takes at most %d values.', self::MAX_IN));
            }
            $values = [];
            foreach ($items as $item) {
                $single = self::scalarValue($column, $item);
                if (\is_bool($single)) {
                    throw ProblemException::badRequest(sprintf('Operator "in" is not possible for "%s".', $column->name));
                }
                $values[] = $single;
            }

            return $values;
        }

        return self::scalarValue($column, $value);
    }

    private static function scalarValue(ListColumn $column, string $value): string|int|bool
    {
        switch ($column->type) {
            case ListColumn::TYPE_INTEGER:
                if (preg_match('/^-?\d{1,18}$/', $value) !== 1) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be a whole number.', $column->name));
                }

                return (int) $value;
            case ListColumn::TYPE_BOOLEAN:
                if (!\in_array($value, ['true', 'false', '1', '0'], true)) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be true or false.', $column->name));
                }

                return $value === 'true' || $value === '1';
            case ListColumn::TYPE_DATETIME:
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: DateTimeImmutable::createFromFormat(DATE_ATOM, $value);
                if ($date === false) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be a date (YYYY-MM-DD) or a date and time (ISO 8601).', $column->name));
                }

                return $date->format('Y-m-d H:i:s');
        }
        if (mb_strlen($value) > self::MAX_TEXT) {
            throw ProblemException::badRequest(sprintf('The filter value for "%s" is too long.', $column->name));
        }

        return $value;
    }

    /**
     * @param string|int|bool|list<string|int> $value
     */
    private static function condition(QueryBuilder $builder, ListColumn $column, string $operator, string|int|bool|array $value): string
    {
        return self::linked($column, self::comparison($builder, $column, $operator, $value));
    }

    /**
     * The condition itself, or wrapped in EXISTS for a column of linked rows.
     */
    private static function linked(ListColumn $column, string $condition): string
    {
        return $column->exists === null ? $condition : 'EXISTS (SELECT 1 ' . $column->exists . ' AND ' . $condition . ')';
    }

    /**
     * @param string|int|bool|list<string|int> $value
     */
    private static function comparison(QueryBuilder $builder, ListColumn $column, string $operator, string|int|bool|array $value): string
    {
        $expression = $column->expression;
        if (\is_array($value)) {
            $type = $column->type === ListColumn::TYPE_INTEGER ? ArrayParameterType::INTEGER : ArrayParameterType::STRING;

            return $expression . ' IN (' . $builder->createNamedParameter($value, $type) . ')';
        }
        if (\is_bool($value)) {
            return $expression . ' = ' . $builder->createNamedParameter($value ? 1 : 0, ParameterType::INTEGER);
        }
        if ($operator === 'contains') {
            return $expression . ' LIKE ' . $builder->createNamedParameter('%' . self::escapeLike((string) $value) . '%');
        }
        $parameter = \is_int($value) ? $builder->createNamedParameter($value, ParameterType::INTEGER) : $builder->createNamedParameter($value);

        return $expression . ' ' . match ($operator) {
            'eq' => '=',
            'ne' => '<>',
            'lt' => '<',
            'lte' => '<=',
            'gt' => '>',
            'gte' => '>=',
            default => throw new InvalidArgumentException('Unknown operator.'),
        } . ' ' . $parameter;
    }

    private static function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
