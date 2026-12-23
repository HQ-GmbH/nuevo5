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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use RuntimeException;

/**
 * Elements the core installs, read from the SQL of the installation and its migrations, so that a changed field shows up
 * in the tests without a database.
 */
final class CoreComponents
{
    private const SQL_DIR = __DIR__ . '/../../../../_sql';

    /**
     * Rows as ComponentLibrary reads them.
     *
     * @return list<array{component: array<string, mixed>, fields: list<array<string, mixed>>}>
     */
    public static function all(): array
    {
        $sql = (string) file_get_contents(self::SQL_DIR . '/install/latest.sql');
        $rows = self::rows($sql, 's_library_component');
        $fields = [];
        foreach (self::rows($sql, 's_library_component_field') as $row) {
            $fields[(int) $row['componentID']][] = $row;
        }

        // Later elements and fields: content types, and two fields of the YouTube element
        $rows[] = ['id' => '14'] + self::rows(self::migration('1624'), 's_library_component')[0];
        $fields[14] = self::rows(self::migration('1624'), 's_library_component_field');
        $fields[8] = [...$fields[8] ?? [], ...self::rows(self::migration('1720'), 's_library_component_field')];

        $id = 1000;
        $components = [];
        foreach ($rows as $row) {
            $own = [];
            foreach ($fields[(int) $row['id']] ?? [] as $field) {
                $field['id'] ??= (string) ++$id;
                $own[] = $field;
            }
            $components[] = ['component' => $row + ['plugin_name' => null, 'plugin_label' => null, 'plugin_active' => null], 'fields' => $own];
        }

        return $components;
    }

    private static function migration(string $number): string
    {
        $file = (glob(self::SQL_DIR . '/migrations/' . $number . '-*.php') ?: [])[0] ?? throw new RuntimeException('Missing migration ' . $number);

        return str_replace("\\'", "'", (string) file_get_contents($file));
    }

    /**
     * Rows of the INSERT statements of a table.
     *
     * @return list<array<string, string|null>>
     */
    private static function rows(string $sql, string $table): array
    {
        $rows = [];
        preg_match_all('/INSERT (?:IGNORE )?INTO `' . $table . '` \(([^)]+)\)\s*VALUES\s*(.+?\))\s*;/s', $sql, $statements, \PREG_SET_ORDER);
        foreach ($statements as [, $columns, $values]) {
            $columns = array_map(static fn (string $column): string => trim($column, " `\n"), explode(',', $columns));
            preg_match_all("/\(((?:\s*(?:'(?:[^'\\\\]|\\\\.)*'|[^,'()]+)\s*,?)+)\)/s", $values, $tuples);
            foreach ($tuples[1] as $tuple) {
                preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'|([^,'\s]+)/s", $tuple, $cells, \PREG_SET_ORDER);
                $row = [];
                foreach ($cells as $index => $cell) {
                    $isText = !isset($cell[2]);
                    // NULL, or a variable or the position of a migration
                    $row[$columns[$index] ?? ''] = $isText ? stripslashes($cell[1] ?? '') : (is_numeric($cell[2]) ? $cell[2] : null);
                }
                if (\count($row) !== \count($columns)) {
                    throw new RuntimeException('Cannot read a row of ' . $table . ': ' . $tuple);
                }
                $rows[] = $row;
            }
        }
        if ($rows === []) {
            throw new RuntimeException('No rows of ' . $table);
        }

        return $rows;
    }
}
