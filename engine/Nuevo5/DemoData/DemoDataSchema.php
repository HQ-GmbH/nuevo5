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

namespace Nuevo5\DemoData;

use Doctrine\DBAL\Connection;

/**
 * Columns of the database, also those of plugins and free text fields.
 *
 * @phpstan-type Column array{type: string, default: string|null}
 */
final class DemoDataSchema
{
    private const TEXTS = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json', 'tinyblob', 'blob', 'mediumblob', 'longblob'];

    /**
     * @var array<string, array<string, Column>>|null
     */
    private ?array $columns = null;

    /**
     * @var array<string, list<string>>
     */
    private array $keys = [];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, array<string, Column>> by table and column
     */
    public function tables(): array
    {
        if ($this->columns === null) {
            $this->columns = [];
            foreach ($this->connection->fetchAllNumeric(
                "SELECT c.TABLE_NAME, c.COLUMN_NAME, LOWER(c.DATA_TYPE), c.COLUMN_DEFAULT, c.COLUMN_KEY FROM information_schema.COLUMNS c
                 INNER JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
                 WHERE c.TABLE_SCHEMA = DATABASE() ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION"
            ) as [$table, $column, $type, $default, $key]) {
                $this->columns[(string) $table][(string) $column] = ['type' => (string) $type, 'default' => self::defaultValue($default)];
                if ($key === 'PRI') {
                    $this->keys[(string) $table][] = (string) $column;
                }
            }
        }

        return $this->columns;
    }

    /**
     * @return list<string> columns, empty for a table without a primary key
     */
    public function primaryKey(string $table): array
    {
        $this->tables();

        return $this->keys[$table] ?? [];
    }

    /**
     * @param array<string, mixed> $row
     */
    public function key(string $table, array $row): string
    {
        return implode('-', array_map(static fn (string $column): string => (string) ($row[$column] ?? ''), $this->primaryKey($table)));
    }

    /**
     * All columns as text, so that every connection reads a number the same way.
     */
    public function select(string $table): string
    {
        return implode(', ', array_map(static fn (string $column): string => 'CAST(`' . $column . '` AS CHAR) AS `' . $column . '`', array_keys($this->tables()[$table] ?? [])));
    }

    public function isDefault(string $table, string $column, ?string $value): bool
    {
        return ($this->tables()[$table][$column]['default'] ?? null) === $value;
    }

    /**
     * @return array<string, string> text columns => SQL to search in them; the table has the alias "u"
     */
    public function texts(string $table): array
    {
        $texts = [];
        foreach ($this->tables()[$table] ?? [] as $column => ['type' => $type]) {
            if (\in_array($type, self::TEXTS, true)) {
                $texts[$column] = 'CONVERT(u.`' . $column . '` USING utf8mb4)';
            }
        }

        return $texts;
    }

    /**
     * MariaDB writes the default value as SQL, MySQL as it is.
     */
    private static function defaultValue(mixed $default): ?string
    {
        if ($default === null || $default === 'NULL') {
            return null;
        }
        $default = (string) $default;

        return preg_match("/^'(.*)'$/Ds", $default, $match) === 1 ? str_replace("''", "'", $match[1]) : $default;
    }
}
