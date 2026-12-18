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

/**
 * Validated list request: limit, page, sort, filters and search (docs/admin-api/README.md, "Listen").
 */
final class ListQuery
{
    /**
     * @param list<array{column: ListColumn, descending: bool}>                                          $sort
     * @param list<array{column: ListColumn, operator: string, value: string|int|bool|list<string|int>}> $filters
     */
    public function __construct(
        public readonly int $limit,
        public readonly int $page,
        public readonly array $sort,
        public readonly array $filters,
        public readonly ?string $search,
    ) {
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->limit;
    }
}
