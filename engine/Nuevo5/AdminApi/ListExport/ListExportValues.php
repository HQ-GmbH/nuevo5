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

namespace Nuevo5\AdminApi\ListExport;

use Nuevo5\AdminApi\Listing\ExtraColumns;

/**
 * Cells of a list export: the values of the rows of a list as text and numbers for people. Protection against
 * formulas is the job of the writer ({@see \Nuevo5\AdminApi\ImportExport\TableWriter}).
 *
 * - "customer.lastname" reads into objects of the row; a missing value is an empty cell.
 * - Yes/no in the language of the export, date and time as "2026-12-21 14:05:00" (spreadsheets read it as a date).
 * - An object is shown with its name ("payment": {"id": 5, "name": "Vorkasse"}), otherwise with its texts; a list
 *   with its entries separated by commas.
 */
final class ListExportValues
{
    public const LANGUAGES = ['de', 'en'];

    private const BOOLEANS = ['de' => ['nein', 'ja'], 'en' => ['no', 'yes']];

    private const MAX_DEPTH = 4;

    /**
     * Columns if the request names none: the fields of the first row, objects without a name by their fields.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    public static function defaultColumns(array $row): array
    {
        $names = [];
        foreach ($row as $name => $value) {
            if ($name === ExtraColumns::FIELD && \is_array($value)) {
                // Columns of plugins, by prefix
                foreach ($value as $prefix => $columns) {
                    foreach (array_keys((array) $columns) as $child) {
                        $names[] = $name . '.' . $prefix . '.' . $child;
                    }
                }
                continue;
            }
            if (\is_array($value) && !array_is_list($value) && !\array_key_exists('name', $value)) {
                foreach (array_keys($value) as $child) {
                    $names[] = $name . '.' . $child;
                }
                continue;
            }
            $names[] = $name;
        }

        return $names;
    }

    /**
     * Is there such a field in the rows of the list? Fields inside an object cannot be checked, because it may be
     * null in this row. The columns of plugins are always there if the query asks for them.
     *
     * @param array<string, mixed> $row
     */
    public static function isKnown(array $row, string $name): bool
    {
        if (str_starts_with($name, ExtraColumns::FIELD . '.')) {
            return \in_array($name, self::defaultColumns(array_intersect_key($row, [ExtraColumns::FIELD => true])), true);
        }

        return \array_key_exists($name, $row) || \array_key_exists(explode('.', $name, 2)[0], $row);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $names
     *
     * @return list<string|int|float|null>
     */
    public static function cells(array $row, array $names, string $language): array
    {
        return array_map(static fn (string $name): string|int|float|null => self::cell(self::read($row, $name), $language), $names);
    }

    public static function cell(mixed $value, string $language, int $depth = 0): string|int|float|null
    {
        if (\is_int($value) || \is_float($value)) {
            return $value;
        }
        if (\is_bool($value)) {
            return (self::BOOLEANS[$language] ?? self::BOOLEANS['de'])[$value ? 1 : 0];
        }
        if (\is_string($value)) {
            return preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:Z|[+-]\d{2}:\d{2})$/', $value, $match) === 1 ? $match[1] . ' ' . $match[2] : $value;
        }
        if (!\is_array($value) || $value === [] || $depth >= self::MAX_DEPTH) {
            return null;
        }
        if (!array_is_list($value)) {
            if (\array_key_exists('name', $value)) {
                return self::cell($value['name'], $language, $depth + 1);
            }
            // e.g. a customer: number, e-mail address and names, but not the id and flags
            $value = array_filter($value, static fn (mixed $entry): bool => \is_string($entry) || \is_array($entry));
        }
        $texts = [];
        foreach ($value as $entry) {
            $text = (string) self::cell($entry, $language, $depth + 1);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts === [] ? null : implode(', ', $texts);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function read(array $row, string $name): mixed
    {
        // Also names with a dot, such as free text fields ("attr.attr1")
        if (\array_key_exists($name, $row)) {
            return $row[$name];
        }
        $value = $row;
        foreach (explode('.', $name) as $part) {
            if (!\is_array($value) || !\array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }

        return $value;
    }
}
