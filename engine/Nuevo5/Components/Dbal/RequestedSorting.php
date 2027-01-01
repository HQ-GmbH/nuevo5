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

namespace Nuevo5\Components\Dbal;

/**
 * Sorting of a request for a query of the DBAL or an SQL text, which take column and direction as they are: only known
 * names, and a direction that is ASC or DESC. Lists of the ORM pass the array of the request to addOrderBy() of
 * {@see \Shopware\Components\Model\QueryBuilder}, which checks it as well.
 */
final class RequestedSorting
{
    /**
     * @param mixed                 $sort    list of ['property' => name, 'direction' => 'ASC' or 'DESC']
     * @param array<string, string> $columns name in the request => column or expression of the query
     *
     * @return list<array{column: string, direction: 'ASC'|'DESC'}> without unknown names, in the order of the request
     */
    public static function of(mixed $sort, array $columns): array
    {
        $result = [];
        foreach (\is_array($sort) ? $sort : [] as $entry) {
            $property = \is_array($entry) ? $entry['property'] ?? null : null;
            if (\is_string($property) && isset($columns[$property])) {
                $result[] = ['column' => $columns[$property], 'direction' => self::direction($entry['direction'] ?? null)];
            }
        }

        return $result;
    }

    /**
     * @param 'ASC'|'DESC' $default for a missing or unknown direction
     *
     * @return 'ASC'|'DESC'
     */
    public static function direction(mixed $direction, string $default = 'ASC'): string
    {
        return match (\is_string($direction) ? strtoupper(trim($direction)) : null) {
            'ASC' => 'ASC',
            'DESC' => 'DESC',
            default => $default,
        };
    }
}
