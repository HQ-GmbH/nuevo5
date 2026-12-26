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

use Nuevo5\PluginSdk\PluginApi;

/**
 * Validated list request: limit, page or keyset cursor, sort, filters and search (docs/admin-api/README.md, "Listen").
 */
#[PluginApi]
final class ListQuery
{
    /**
     * @param list<array{column: ListColumn, descending: bool}>                                          $sort
     * @param list<array{column: ListColumn, operator: string, value: string|int|bool|list<string|int>}> $filters
     * @param list<string|int|float|null>|null                                                           $after      keyset pagination: values of the sort columns and the tie-breaker in the last row of the previous page
     * @param bool                                                                                       $countTotal count the hits (meta.total); only list exports do without
     */
    public function __construct(
        public readonly int $limit,
        public readonly int $page,
        public readonly array $sort,
        public readonly array $filters,
        public readonly ?string $search,
        public readonly ?array $after = null,
        public readonly bool $countTotal = true,
    ) {
    }

    /**
     * Whether a sort or filter column reads the table with this alias. Joins that add at most one row, and that nothing
     * reads, are left to the query of the page, so that counting and finding the page do without them.
     *
     * @internal
     */
    public function reads(string $alias): bool
    {
        foreach ([...$this->sort, ...$this->filters] as $entry) {
            if (\in_array($alias, $entry['column']->aliases(), true)) {
                return true;
            }
        }

        return false;
    }

    public function offset(): int
    {
        return $this->after !== null ? 0 : ($this->page - 1) * $this->limit;
    }

    /**
     * The sort as given in the query string, e.g. "-orderTime"; part of the cursor, so that a cursor is only
     * used with the sort it was made for.
     */
    public function sortKey(): string
    {
        return self::sortKeyOf($this->sort);
    }

    /**
     * @param list<array{column: ListColumn, descending: bool}> $sort
     */
    public static function sortKeyOf(array $sort): string
    {
        return implode(',', array_map(static fn (array $entry): string => ($entry['descending'] ? '-' : '') . $entry['column']->name, $sort));
    }
}
