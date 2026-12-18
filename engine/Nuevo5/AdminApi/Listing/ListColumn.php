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

/**
 * Column of a list of the Admin API: what clients may sort and filter by (docs/BACKEND-ARCHITEKTUR.md, C2).
 * The SQL expression comes from the code, never from the request.
 */
final class ListColumn
{
    public const TYPE_STRING = 'string';
    public const TYPE_INTEGER = 'integer';
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_DATETIME = 'datetime';

    private const OPERATORS = [
        self::TYPE_STRING => ['eq', 'ne', 'contains', 'in'],
        self::TYPE_INTEGER => ['eq', 'ne', 'lt', 'lte', 'gt', 'gte', 'in'],
        self::TYPE_BOOLEAN => ['eq'],
        self::TYPE_DATETIME => ['lt', 'lte', 'gt', 'gte'],
    ];

    /**
     * @param string $name       name in the API, e.g. "installedAt"
     * @param string $expression SQL expression, e.g. "p.installation_date"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $expression,
        public readonly string $type = self::TYPE_STRING,
        public readonly bool $sortable = true,
        public readonly bool $filterable = true,
        public readonly bool $searchable = false,
    ) {
        if (!isset(self::OPERATORS[$type])) {
            throw new InvalidArgumentException(sprintf('Unknown column type "%s".', $type));
        }
        if (preg_match('/^[a-z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf('Column name "%s" must be camelCase letters and digits.', $name));
        }
    }

    /**
     * @return list<string>
     */
    public function operators(): array
    {
        return $this->filterable ? self::OPERATORS[$this->type] : [];
    }

    /**
     * @return array{name: string, type: string, sortable: bool, filters: list<string>, searchable: bool}
     */
    public function describe(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
            'sortable' => $this->sortable,
            'filters' => $this->operators(),
            'searchable' => $this->searchable,
        ];
    }
}
