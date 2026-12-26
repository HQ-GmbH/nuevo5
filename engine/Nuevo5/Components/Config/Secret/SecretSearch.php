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

namespace Nuevo5\Components\Config\Secret;

use Doctrine\DBAL\Connection;

/**
 * Looks for encrypted values nobody has converted, in all tables: also in the ones of plugins that are switched off,
 * uninstalled or older than the interface for them. Call it after the conversion of {@see SecretStorage}. Reads every table with texts completely, so it only
 * belongs into commands that would otherwise lose something.
 */
final class SecretSearch
{
    /**
     * The shop converts these itself
     */
    private const KNOWN = ['s_core_config_values', 's_nuevo5_webhook', 's_nuevo5_secret'];

    /**
     * An encrypted value is never shorter
     */
    private const MIN_LENGTH = 70;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Columns with values that were encrypted with one of these keys.
     *
     * @param list<string>|null $keyIds null: with any key
     *
     * @return list<string> "table.column"
     */
    public function find(?array $keyIds): array
    {
        if ($keyIds === []) {
            return [];
        }
        $patterns = array_map(static fn (string $id): string => '%' . SecretEnvelope::PREFIX . '1:' . $id . ':%', $keyIds ?? ['____________']);
        $found = [];
        foreach ($this->columns() as $table => $columns) {
            $conditions = array_map(fn (string $column): string => '(' . implode(' OR ', array_fill(0, \count($patterns), $this->quote($column) . ' LIKE ?')) . ')', $columns);
            $row = $this->connection->fetchNumeric(
                'SELECT ' . implode(', ', array_map(static fn (string $condition): string => 'MAX(' . $condition . ')', $conditions)) . ' FROM ' . $this->quote($table) . ' WHERE ' . implode(' OR ', $conditions),
                array_merge(...array_fill(0, 2 * \count($columns), $patterns))
            );
            foreach ($row === false ? [] : $row as $index => $isFound) {
                if ((int) $isFound === 1) {
                    $found[] = $table . '.' . $columns[$index];
                }
            }
        }
        // The shop converts a setting that is encrypted as a whole. A plugin may keep an encrypted value inside other data.
        $isInSetting = $this->connection->fetchOne(
            'SELECT 1 FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE v.value NOT LIKE ? AND (' . implode(' OR ', array_fill(0, \count($patterns), 'v.value LIKE ?')) . ') LIMIT 1',
            ['s:%:"' . SecretEnvelope::PREFIX . '%', ...$patterns]
        );
        if ($isInSetting !== false) {
            $found[] = 's_core_config_values.value';
        }

        return $found;
    }

    /**
     * @return array<string, non-empty-list<string>> by table
     */
    private function columns(): array
    {
        $rows = $this->connection->fetchAllNumeric(
            "SELECT c.TABLE_NAME, c.COLUMN_NAME
               FROM information_schema.COLUMNS c
               JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
              WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
                AND (c.DATA_TYPE = 'json' OR (c.DATA_TYPE IN ('char', 'varchar', 'binary', 'varbinary', 'tinytext', 'text', 'mediumtext', 'longtext', 'tinyblob', 'blob', 'mediumblob', 'longblob') AND c.CHARACTER_MAXIMUM_LENGTH >= ?))
              ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION",
            [self::MIN_LENGTH]
        );
        $columns = [];
        foreach ($rows as [$table, $column]) {
            if (!\in_array($table, self::KNOWN, true)) {
                $columns[(string) $table][] = (string) $column;
            }
        }

        return $columns;
    }

    private function quote(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
