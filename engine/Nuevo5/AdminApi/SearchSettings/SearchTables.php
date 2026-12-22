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

namespace Nuevo5\AdminApi\SearchSettings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

/**
 * Tables and columns the search can index (s_search_tables). The search indexer puts the names into SQL without
 * quotes, so only existing columns are accepted that work this way.
 */
final class SearchTables
{
    private const NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    /**
     * References to other records and dates of the system, never texts to search in
     */
    private const TECHNICAL = '/^(?:id|.*ID|.*_id|articledetailsID|path|parent|position|changed|added|changetime|datum)$/D';

    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];

    public function __construct(private readonly Connection $connection, private readonly ArticleFields $fields)
    {
    }

    /**
     * Tables with the columns to choose from. "text": the column holds text; "label": label of a free text field.
     *
     * @return list<array{id: int, table: string, columns: list<array{name: string, text: bool, label: string|null}>}>
     */
    public function all(): array
    {
        $labels = $this->fields->labels();
        $tables = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, `table` FROM s_search_tables ORDER BY id') as $row) {
            $columns = [];
            foreach ($this->columns((string) $row['table']) as $name => $text) {
                $label = $row['table'] === 's_articles_attributes' ? $labels[$name] ?? null : null;
                $columns[] = ['name' => $name, 'text' => $text, 'label' => $label !== $name ? $label : null];
            }
            $tables[] = ['id' => (int) $row['id'], 'table' => (string) $row['table'], 'columns' => $columns];
        }

        return $tables;
    }

    /**
     * Name of the column as in the database, null if the search cannot use it.
     */
    public function column(int $tableId, string $field): ?string
    {
        $table = $this->connection->fetchOne('SELECT `table` FROM s_search_tables WHERE id = ?', [$tableId]);
        if (!\is_string($table)) {
            return null;
        }
        foreach (array_keys($this->columns($table)) as $name) {
            if (strcasecmp($name, $field) === 0) {
                return $this->isUsable($table, $name) ? $name : null;
            }
        }

        return null;
    }

    public function exists(int $tableId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_search_tables WHERE id = ?', [$tableId]) !== false;
    }

    /**
     * @return array<string, bool> whether it holds text, by name
     */
    private function columns(string $table): array
    {
        if (preg_match(self::NAME, $table) !== 1) {
            return [];
        }
        $columns = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        ) as $column) {
            $name = (string) $column['name'];
            if (preg_match(self::NAME, $name) === 1 && preg_match(self::TECHNICAL, $name) !== 1) {
                $columns[$name] = \in_array(strtolower((string) $column['type']), self::TEXT_TYPES, true);
            }
        }

        return $columns;
    }

    /**
     * Reserved words such as "left" are valid columns, but break the query of the indexer.
     */
    private function isUsable(string $table, string $column): bool
    {
        try {
            $this->connection->fetchOne('SELECT ' . $column . ' FROM ' . $table . ' LIMIT 1');
        } catch (DbalException) {
            return false;
        }

        return true;
    }
}
