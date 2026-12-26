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

use Doctrine\DBAL\Result;

/**
 * Replacement for the PDO fetch modes PDO::FETCH_GROUP and PDO::FETCH_GROUP | PDO::FETCH_COLUMN.
 *
 * Doctrine DBAL 3 removed the fetch modes; Result offers fetchAllKeyValue() (former PDO::FETCH_KEY_PAIR) and
 * fetchAllAssociativeIndexed() (former PDO::FETCH_GROUP | PDO::FETCH_UNIQUE), but nothing for grouping several rows
 * under one key. Both methods return the same structure as the former PDO fetch modes: the first column of the
 * result is the key and is removed from the rows; the key of NULL is an empty string.
 */
final class GroupedResult
{
    /**
     * Former PDO::FETCH_GROUP (with PDO::FETCH_ASSOC): all rows grouped by the value of the first column.
     *
     * @return array<array-key, list<array<string, mixed>>>
     */
    public static function fetchAllAssociativeGrouped(Result $result): array
    {
        $names = [];
        for ($index = 0, $count = $result->columnCount(); $index < $count; ++$index) {
            $names[] = $result->getColumnName($index);
        }
        $rest = \array_slice($names, 1, null, true);
        if ($rest === [] || !\in_array($names[0], $rest, true)) {
            return self::groupRows($result->iterateAssociative());
        }

        // "SELECT id, a.*": PDO kept the second column "id" in the rows
        $data = [];
        foreach ($result->iterateNumeric() as $row) {
            $values = [];
            foreach ($rest as $index => $name) {
                $values[$name] = $row[$index];
            }
            $data[$row[0] ?? ''][] = $values;
        }

        return $data;
    }

    /**
     * Rows grouped by the value of their first column.
     *
     * @param iterable<array<string, mixed>> $rows
     *
     * @return array<array-key, list<array<string, mixed>>>
     */
    public static function groupRows(iterable $rows): array
    {
        $data = [];
        foreach ($rows as $row) {
            $key = array_shift($row);
            $data[$key ?? ''][] = $row;
        }

        return $data;
    }

    /**
     * Former PDO::FETCH_GROUP | PDO::FETCH_COLUMN: the values of the second column grouped by the value of the first
     * column.
     *
     * @return array<array-key, list<mixed>>
     */
    public static function fetchAllColumnGrouped(Result $result): array
    {
        $data = [];
        foreach ($result->iterateNumeric() as $row) {
            $data[$row[0] ?? ''][] = $row[1] ?? null;
        }

        return $data;
    }
}
