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

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Column of a list of the Admin API: what clients may sort and filter by (docs/BACKEND-ARCHITEKTUR.md, C2).
 * The SQL expression comes from the code, never from the request.
 *
 * A column with $exists belongs to rows of another table (e.g. the positions of an order): filter and search
 * become "EXISTS (SELECT 1 <exists> AND <expression> ...)", and the column cannot be sorted.
 *
 * $slowSort marks sortable columns without a database index, e.g. free text fields (s_articles_attributes has no
 * index on its attr columns): sorting by them reads and sorts all matching rows before the first page is returned.
 * The schema reports it, so that clients can warn or offer a filter first.
 *
 * $unique marks columns with a unique index and without NULL: they need no further column to make the order unique, and
 * with none the database reads a page in the order of that index.
 */
#[PluginApi]
final class ListColumn
{
    public const TYPE_STRING = 'string';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_DATETIME = 'datetime';
    public const TYPE_DATE = 'date';
    public const TYPE_DECIMAL = 'decimal';

    private const OPERATORS = [
        self::TYPE_STRING => ['eq', 'ne', 'contains', 'in'],
        self::TYPE_INTEGER => ['eq', 'ne', 'lt', 'lte', 'gt', 'gte', 'in'],
        self::TYPE_BOOLEAN => ['eq'],
        self::TYPE_DATETIME => ['lt', 'lte', 'gt', 'gte'],
        self::TYPE_DATE => ['eq', 'lt', 'lte', 'gt', 'gte'],
        self::TYPE_DECIMAL => ['eq', 'ne', 'lt', 'lte', 'gt', 'gte'],
    ];

    /**
     * @param string                                             $name       name in the API, e.g. "installedAt" or "attr.attr1"
     * @param string                                             $expression SQL expression, e.g. "p.installation_date"
     * @param string|null                                        $exists     "FROM … WHERE …" of a sub-select linked to the row, e.g.
     *                                                                       "FROM s_order_details d WHERE d.orderID = o.id"
     * @param list<string>|null                                  $operators  subset of the operators of the type, null for all
     * @param list<array{value: int|string, label: string}>|null $options    all values of a column with a fixed list of
     *                                                                       values, with the text for the user
     */
    public function __construct(
        public readonly string $name,
        public readonly string $expression,
        public readonly string $type = self::TYPE_STRING,
        public readonly bool $sortable = true,
        public readonly bool $filterable = true,
        public readonly bool $searchable = false,
        public readonly ?string $exists = null,
        private readonly ?array $operators = null,
        public readonly bool $slowSort = false,
        public readonly ?array $options = null,
        public readonly bool $unique = false,
    ) {
        if (!isset(self::OPERATORS[$type])) {
            throw new InvalidArgumentException(sprintf('Unknown column type "%s".', $type));
        }
        if ($operators !== null && array_diff($operators, self::OPERATORS[$type]) !== []) {
            throw new InvalidArgumentException(sprintf('Column "%s" names operators its type does not have.', $name));
        }
        if ($exists !== null && $sortable) {
            throw new InvalidArgumentException(sprintf('Column "%s" belongs to other rows and cannot be sortable.', $name));
        }
        // camelCase, optionally with the name of a database column after a dot (free text fields: "attr.<column>")
        if (preg_match('/^[a-z][A-Za-z0-9]*(?:\.[A-Za-z0-9_]{1,64})?$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Column name "%s" must be camelCase letters and digits, optionally followed by a dot and a column name.', $name));
        }
    }

    /**
     * @return list<string>
     */
    public function operators(): array
    {
        if (!$this->filterable) {
            return [];
        }

        return $this->operators ?? self::OPERATORS[$this->type];
    }

    /**
     * Aliases of the tables the column reads.
     *
     * @internal
     *
     * @return list<string>
     */
    public function aliases(): array
    {
        preg_match_all('/\b([a-z_]\w*)`?\.(?=[a-z_`])/i', $this->expression . ' ' . $this->exists, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Columns with a fixed list of values also have "options" (list of value and label). The type leaves it out, because
     * every controller with a list repeats this type.
     *
     * @return array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}
     */
    public function describe(): array
    {
        /** @var array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool} $description */
        $description = [
            'name' => $this->name,
            'type' => $this->type,
            'sortable' => $this->sortable,
            'slowSort' => $this->sortable && $this->slowSort,
            'filters' => $this->operators(),
            'searchable' => $this->searchable,
        ] + ($this->options !== null ? ['options' => $this->options] : []);

        return $description;
    }
}
