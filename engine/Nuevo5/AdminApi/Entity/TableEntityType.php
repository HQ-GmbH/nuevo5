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

namespace Nuevo5\AdminApi\Entity;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Entity type of a database table. All SQL expressions come from the code that creates the type, never from the
 * request; values are bound as parameters.
 */
final class TableEntityType implements ModelEntityType
{
    /**
     * @param string                                                                 $name                    name in the path
     * @param list<array{0: string, 1: string}>|null                                 $rights                  one is enough, null for every signed-in user
     * @param string                                                                 $from                    table with alias and joins that do not multiply rows, e.g. "s_core_tax e"
     * @param string                                                                 $id                      expression of the primary key
     * @param string                                                                 $label                   expression of the name
     * @param string|null                                                            $description             expression of the text that tells records apart
     * @param string|null                                                            $active                  expression of the state
     * @param string|null                                                            $number                  expression of the number (key "number")
     * @param list<string>                                                           $search                  expressions to search in, the number is added by itself
     * @param array<string, EntityFilter>                                            $filters                 by name
     * @param string|null                                                            $model                   class of the Doctrine model
     * @param string|null                                                            $labelText               name of the type for the user (dynamic types and plugins)
     * @param string|null                                                            $searchOnly              condition for the search; resolving still finds the other records
     * @param string|null                                                            $searchOnlyWithoutFilter $searchOnly does not apply if this filter is used
     * @param bool                                                                   $searchId                also find records by their id
     * @param array{from: string, number: string}|null                               $numberSource            other source to resolve numbers, e.g. all variants of an article
     * @param (Closure(list<array<string, mixed>>): list<array<string, mixed>>)|null $finish                  completes the rows (id, label, description, active, number, image)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly string $name,
        private readonly ?array $rights,
        private readonly string $from,
        private readonly string $id,
        private readonly string $label,
        private readonly ?string $description = null,
        private readonly ?string $active = null,
        private readonly ?string $number = null,
        private readonly array $search = [],
        private readonly array $filters = [],
        private readonly ?string $model = null,
        private readonly ?string $labelText = null,
        private readonly ?string $searchOnly = null,
        private readonly ?string $searchOnlyWithoutFilter = null,
        private readonly bool $searchId = false,
        private readonly ?array $numberSource = null,
        private readonly ?Closure $finish = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(string $locale): ?string
    {
        return $this->labelText;
    }

    public function rights(): ?array
    {
        return $this->rights;
    }

    public function keys(): array
    {
        return $this->number !== null ? ['id', 'number'] : ['id'];
    }

    public function filters(): array
    {
        return array_keys($this->filters);
    }

    public function model(): ?string
    {
        return $this->model;
    }

    public function search(EntityQuery $query): EntityPage
    {
        $where = [];
        $params = [];
        $types = [];
        foreach ($query->filters as $name => $value) {
            $filter = $this->filters[$name] ?? throw new InvalidEntityFilterException(sprintf('Unknown filter "%s".', $name));
            $parameter = 'filter' . \count($where);
            $condition = $filter->apply($name, $parameter, $value);
            $where[] = '(' . $condition['sql'] . ')';
            if ($condition['value'] !== null) {
                $params[$parameter] = $condition['value'];
                $types[$parameter] = $condition['type'];
            }
        }
        if ($this->searchOnly !== null && ($this->searchOnlyWithoutFilter === null || !isset($query->filters[$this->searchOnlyWithoutFilter]))) {
            $where[] = '(' . $this->searchOnly . ')';
        }
        if ($query->key === 'number' && $this->number !== null) {
            $where[] = $this->number . " <> ''";
        }

        $order = $this->label . ', ' . $this->id;
        $orderParams = [];
        $orderTypes = [];
        $search = trim($query->search);
        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $params['search'] = '%' . $escaped . '%';
            $types['search'] = ParameterType::STRING;
            $fields = array_values(array_unique($this->number !== null ? [$this->number, ...$this->search] : $this->search));
            $matches = array_map(static fn (string $field): string => $field . ' LIKE :search', $fields);

            // Same number first, then the same beginning, then the other matches
            $exact = $this->number !== null ? [$this->number . ' = :exact'] : [];
            $prefix = array_map(static fn (string $field): string => $field . ' LIKE :prefix', $fields);
            if ($this->searchId && preg_match('/^[1-9]\d{0,9}$/D', $search) === 1) {
                $matches[] = $this->id . ' = ' . (int) $search;
                $exact[] = $this->id . ' = ' . (int) $search;
            }
            $where[] = '(' . implode(' OR ', $matches) . ')';
            $order = 'CASE '
                . ($exact !== [] ? 'WHEN ' . implode(' OR ', $exact) . ' THEN 0 ' : '')
                . 'WHEN ' . implode(' OR ', $prefix) . ' THEN 1 ELSE 2 END, ' . $order;
            $orderParams['prefix'] = $escaped . '%';
            $orderTypes['prefix'] = ParameterType::STRING;
            if ($this->number !== null) {
                $orderParams['exact'] = $search;
                $orderTypes['exact'] = ParameterType::STRING;
            }
        }

        $condition = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $this->from . $condition, $params, $types);
        if ($total <= $query->offset()) {
            return new EntityPage([], $total);
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . $this->columns($this->number) . ' FROM ' . $this->from . $condition
            . ' ORDER BY ' . $order . ' LIMIT ' . $query->limit . ' OFFSET ' . $query->offset(),
            $params + $orderParams,
            $types + $orderTypes
        );

        return new EntityPage($this->items($rows, $query->key), $total);
    }

    public function resolve(array $values, string $key): array
    {
        if ($values === []) {
            return [];
        }
        $from = $this->from;
        if ($key === 'number' && $this->number !== null) {
            $number = $this->numberSource['number'] ?? $this->number;
            $from = $this->numberSource['from'] ?? $from;
            $rows = $this->connection->fetchAllAssociative(
                'SELECT ' . $this->columns($number) . ' FROM ' . $from . ' WHERE ' . $number . ' IN (:values)',
                ['values' => array_map(strval(...), $values)],
                ['values' => ArrayParameterType::STRING]
            );
        } else {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT ' . $this->columns($this->number) . ' FROM ' . $from . ' WHERE ' . $this->id . ' IN (:values)',
                ['values' => array_map(intval(...), $values)],
                ['values' => ArrayParameterType::INTEGER]
            );
        }

        return $this->items($rows, $key);
    }

    private function columns(?string $number): string
    {
        return $this->id . ' AS id, ' . $this->label . ' AS label, '
            . ($this->description ?? 'NULL') . ' AS description, '
            . ($this->active ?? 'NULL') . ' AS active, '
            . ($number ?? 'NULL') . ' AS number, NULL AS image';
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<EntityItem>
     */
    private function items(array $rows, string $key): array
    {
        if ($this->finish !== null) {
            $rows = ($this->finish)($rows);
        }

        return array_map(static function (array $row) use ($key): EntityItem {
            $number = self::text($row['number'] ?? null);
            $description = self::text($row['description'] ?? null);

            return new EntityItem(
                (int) $row['id'],
                $key === 'number' ? (string) $number : (int) $row['id'],
                self::text($row['label'] ?? null) ?? $number ?? $description ?? '–',
                $description,
                isset($row['active']) ? (bool) $row['active'] : null,
                self::text($row['image'] ?? null)
            );
        }, $rows);
    }

    private static function text(mixed $value): ?string
    {
        $text = \is_scalar($value) ? trim((string) $value) : '';

        return $text !== '' ? $text : null;
    }
}
