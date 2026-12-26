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
use JsonException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\PluginSdk\PluginApi;
use Symfony\Component\HttpFoundation\Request;

/**
 * List schema of the Admin API (C2b): which columns a list endpoint offers for sorting, filtering and search,
 * parsing of the query string against them, and applying the result to a DBAL query.
 *
 * Query string: limit (1–500, default 25), page (from 1), sort=name,-installedAt, filter[name]=value or
 * filter[name][op]=value (eq, ne, lt, lte, gt, gte, contains, in with comma-separated values), q (search).
 * Anything not declared here is rejected with 400; values are always bound as parameters.
 *
 * Keyset pagination: instead of page, after=<meta.next of the previous answer> continues behind the last row of
 * the previous page. The database then seeks to the position instead of counting and skipping all rows before it
 * (OFFSET), so deep pages of large tables stay fast and rows added meanwhile do not shift the pages. The cursor
 * holds the values of the sort columns and the tie-breaker of that row and the sort it was made for; its values
 * are bound as parameters like filter values.
 */
#[PluginApi]
final class ListDefinition
{
    /**
     * Attributes a list export sets on its requests (never part of a request from outside): the cursor may be longer
     * than in an address, and the hits are only counted on demand.
     *
     * @internal
     */
    public const ATTR_EXPORT = '_nuevo5_list_export';

    /**
     * @internal
     */
    public const ATTR_COUNT = '_nuevo5_list_count';

    public const DEFAULT_LIMIT = 25;
    public const MAX_LIMIT = 500;
    private const MAX_PAGE = 100000;
    private const MAX_SORT = 3;
    private const MAX_IN = 100;
    private const MAX_TEXT = 255;
    private const MAX_SEARCH = 100;
    private const MAX_CURSOR = 2048;

    /**
     * Prefix of the extra select columns holding the sort values of a row, read by result() for the cursor.
     */
    private const KEY_ALIAS = 'nv5_key_';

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
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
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
        $export = $request->attributes->get(self::ATTR_EXPORT) === true;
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

        $after = $request->query->get('after');
        if ($after !== null && $after !== '') {
            if ($request->query->get('page') !== null && $page !== 1) {
                throw ProblemException::badRequest('"after" and "page" cannot be combined.');
            }
            $after = self::decodeCursor($after, $sort, $export ? PHP_INT_MAX : self::MAX_CURSOR);
        } else {
            $after = null;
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

        return new ListQuery($limit, $page, $sort, $filters, $search, $after, !$export || $request->attributes->get(self::ATTR_COUNT) === true);
    }

    /**
     * Adds filters, search, order, limit and offset (or the keyset condition) to the query, and returns the total
     * number of rows matching filters and search. The query also selects the sort values as nv5_key_<n> for
     * result(); controllers that map the rows explicitly can ignore them.
     *
     * With $keysFirst a query of its own finds the page, and the query of the builder only reads these rows. This suits
     * large tables with many joins, for which the database otherwise reads all rows before it sorts. The tie-breaker
     * must be "<alias>.<column>" of the table in FROM, and the query without grouping.
     */
    public function apply(QueryBuilder $builder, ListQuery $query, bool $keysFirst = false): int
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

        $total = 0;
        if ($query->countTotal) {
            $count = clone $builder;
            $ownTable = $keysFirst && ($query->filters !== [] || $query->search !== null) && $this->readsOwnTable($query);
            $total = (int) $count->select(($ownTable ? 'STRAIGHT_JOIN ' : '') . 'COUNT(*)')->resetOrderBy()->executeQuery()->fetchOne();
        }

        // The order ends with the first unique column: the database cannot read further ones from its index
        $keys = [];
        $unique = $descending = false;
        foreach ($query->sort as $index => $sort) {
            $expression = $sort['column']->expression;
            $descending = $sort['descending'];
            $builder->addSelect($expression . ' AS ' . self::KEY_ALIAS . $index);
            if (!$unique) {
                $keys[] = ['expression' => $expression, 'descending' => $descending];
                $unique = $sort['column']->unique || $expression === $this->tieBreaker;
            }
        }
        $builder->addSelect($this->tieBreaker . ' AS ' . self::KEY_ALIAS . \count($query->sort));
        if (!$unique) {
            // In the direction of the last column, as the index holds it: rows of the same time come in the order of the time
            $keys[] = ['expression' => $this->tieBreaker, 'descending' => $descending];
        }

        if ($query->after !== null) {
            // The cursor holds the values of all columns and of the tie-breaker at the end
            $values = $unique ? \array_slice($query->after, 0, \count($keys)) : $query->after;
            $builder->andWhere(self::keysetCondition($builder, $keys, $values));
        }
        foreach ($keys as $key) {
            $builder->addOrderBy($key['expression'], $key['descending'] ? 'DESC' : 'ASC');
        }
        $builder->setMaxResults($query->limit)->setFirstResult($query->offset());
        if ($keysFirst) {
            $this->restrictToPage($builder, $query, $keys[0]['expression'], $total);
        }

        return $total;
    }

    /**
     * Answer of a list endpoint. meta.next is the cursor for the following page (parameter after) if this page is
     * full, otherwise null; it needs the rows as the query of apply() returned them.
     *
     * @param list<array<string, mixed>>      $data
     * @param list<array<string, mixed>>|null $rows rows of the query, with the nv5_key_<n> columns
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    public static function result(array $data, int $total, ListQuery $query, ?array $rows = null): array
    {
        $next = null;
        $last = $rows !== null && \count($rows) >= $query->limit ? $rows[\count($rows) - 1] : null;
        if ($last !== null && \array_key_exists(self::KEY_ALIAS . '0', $last)) {
            $values = [];
            for ($index = 0; $index <= \count($query->sort); ++$index) {
                $value = $last[self::KEY_ALIAS . $index] ?? null;
                $values[] = \is_int($value) || \is_float($value) || $value === null ? $value : (string) $value;
            }
            $next = self::encodeCursor($query->sortKey(), $values);
        }

        return ['data' => $data, 'meta' => ['total' => $total, 'page' => $query->after !== null ? 1 : $query->page, 'limit' => $query->limit, 'next' => $next]];
    }

    /**
     * @param list<string|int|float|null> $values
     */
    public static function encodeCursor(string $sortKey, array $values): string
    {
        return rtrim(strtr(base64_encode(json_encode(['s' => $sortKey, 'v' => $values], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    }

    /**
     * Without a filter by another table and sorted by the table of the tie-breaker, the database is to begin with that
     * table: MariaDB otherwise begins with a joined table that has fewer rows, and sorts all of them. A search reads
     * every row either way.
     */
    private function restrictToPage(QueryBuilder $builder, ListQuery $query, string $firstKey, int $total): void
    {
        $rows = [];
        // Behind the last row there is nothing to look for
        if (!$query->countTotal || $total > $query->offset()) {
            $inOrder = str_starts_with($firstKey, $this->ownAlias() . '.') && $this->readsOwnTable($query);
            $page = clone $builder;
            $rows = $page->select(($inOrder ? 'STRAIGHT_JOIN ' : '') . $this->tieBreaker)->executeQuery()->fetchFirstColumn();
        }
        if ($rows === []) {
            $builder->andWhere('1 = 0');

            return;
        }
        $builder->andWhere($this->tieBreaker . ' IN (' . $builder->createNamedParameter(array_map('intval', $rows), ArrayParameterType::INTEGER) . ')')
            ->setFirstResult(0);
    }

    /**
     * Whether all filters only read the table of the tie-breaker.
     */
    private function readsOwnTable(ListQuery $query): bool
    {
        foreach ($query->filters as $filter) {
            if ($filter['column']->aliases() !== [$this->ownAlias()]) {
                return false;
            }
        }

        return true;
    }

    private function ownAlias(): string
    {
        return (string) strstr($this->tieBreaker, '.', true);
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
     * @param list<array{column: ListColumn, descending: bool}> $sort
     *
     * @return list<string|int|float|null>
     */
    private static function decodeCursor(mixed $value, array $sort, int $maxLength): array
    {
        $invalid = ProblemException::badRequest('"after" must be the value of meta.next of a previous answer with the same sort.');
        if (!\is_string($value) || \strlen($value) > $maxLength || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1) {
            throw $invalid;
        }
        $json = base64_decode(strtr($value, '-_', '+/'), true);
        try {
            $cursor = $json === false ? null : json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw $invalid;
        }
        if (!\is_array($cursor) || ($cursor['s'] ?? null) !== ListQuery::sortKeyOf($sort) || !\is_array($cursor['v'] ?? null) || !array_is_list($cursor['v']) || \count($cursor['v']) !== \count($sort) + 1) {
            throw $invalid;
        }
        $values = [];
        foreach ($cursor['v'] as $entry) {
            if ($entry !== null && !\is_string($entry) && !\is_int($entry) && !\is_float($entry)) {
                throw $invalid;
            }
            $values[] = $entry;
        }
        if ($values[\count($values) - 1] === null) {
            throw $invalid;
        }

        return $values;
    }

    /**
     * Rows behind the cursor in the order of the keys: (k0 behind v0) or (k0 = v0 and k1 behind v1) or ...
     * NULL sorts first in ascending order (MySQL/MariaDB), so it is the smallest value.
     *
     * @param list<array{expression: string, descending: bool}> $keys
     * @param list<string|int|float|null>                       $values
     */
    private static function keysetCondition(QueryBuilder $builder, array $keys, array $values): string
    {
        $parameters = [];
        foreach ($values as $index => $value) {
            $parameters[$index] = match (true) {
                $value === null => null,
                \is_int($value) => $builder->createNamedParameter($value, ParameterType::INTEGER),
                // With all digits: a cast to string rounds to 14, and rows with the same value would be skipped or repeated
                \is_float($value) => $builder->createNamedParameter(json_encode($value, JSON_THROW_ON_ERROR)),
                default => $builder->createNamedParameter($value),
            };
        }

        $alternatives = [];
        foreach ($keys as $index => $key) {
            $parts = [];
            for ($before = 0; $before < $index; ++$before) {
                $expression = $keys[$before]['expression'];
                $parts[] = $parameters[$before] === null ? $expression . ' IS NULL' : $expression . ' = ' . $parameters[$before];
            }
            $expression = $key['expression'];
            $parameter = $parameters[$index];
            if ($key['descending']) {
                if ($parameter === null) {
                    continue;
                }
                $parts[] = '(' . $expression . ' < ' . $parameter . ' OR ' . $expression . ' IS NULL)';
            } else {
                $parts[] = $parameter === null ? $expression . ' IS NOT NULL' : $expression . ' > ' . $parameter;
            }
            $alternatives[] = '(' . implode(' AND ', $parts) . ')';
        }

        return $alternatives === [] ? '1 = 0' : '(' . implode(' OR ', $alternatives) . ')';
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
            case ListColumn::TYPE_DATE:
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($date === false || $date->format('Y-m-d') !== $value) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be a date (YYYY-MM-DD).', $column->name));
                }

                return $value;
            case ListColumn::TYPE_DECIMAL:
                if (preg_match('/^-?\d{1,15}(\.\d{1,10})?$/D', $value) !== 1) {
                    throw ProblemException::badRequest(sprintf('The filter value for "%s" must be a number with a decimal point.', $column->name));
                }

                return $value;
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
