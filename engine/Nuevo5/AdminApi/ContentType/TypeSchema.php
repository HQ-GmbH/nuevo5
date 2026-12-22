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

namespace Nuevo5\AdminApi\ContentType;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Nuevo5\AdminApi\FreeText\FieldConversion;
use Nuevo5\AdminApi\Schema\SchemaChange;
use Throwable;

/**
 * Tables with the entries of the content types ("s_custom_<name>").
 *
 * No statement destroys a value before everything else has succeeded: changed columns are filled as new columns beside
 * the old ones, and only one last ALTER TABLE drops the old ones and gives the new ones their names. A table that
 * shall go is renamed first and dropped at the end.
 */
final class TypeSchema
{
    public const PREFIX = 's_custom_';

    /**
     * Table of a type that is being deleted. Not "s_custom_…": the core treats every such table as one of a type.
     */
    private const DELETED_PREFIX = 'nuevo5_deleted_';

    /**
     * Column that takes the place of another one at the end
     */
    private const NEW_COLUMN = 'nuevo5_new_';

    private const TIMES = ['created_at', 'updated_at'];

    private const TEXTS = ['tinytext', 'text', 'mediumtext', 'longtext'];

    private const NAME_LENGTH = 64;

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function table(string $type): string
    {
        return self::PREFIX . strtolower($type);
    }

    public static function deletedTable(string $type): string
    {
        $name = self::DELETED_PREFIX . strtolower($type);

        return \strlen($name) <= self::NAME_LENGTH ? $name : self::DELETED_PREFIX . md5($name);
    }

    /**
     * What the columns can hold, by the name in lower case; [] if the table does not exist. "unicode": also characters
     * above U+FFFF, e.g. emojis.
     *
     * @return array<string, array{nullable: bool, unicode: bool, characters: int|null, bytes: int|null}>
     */
    public function limits(string $table): array
    {
        $limits = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, IS_NULLABLE AS nullable, CHARACTER_SET_NAME AS charset,
                    CHARACTER_MAXIMUM_LENGTH AS characters, CHARACTER_OCTET_LENGTH AS bytes
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        foreach ($rows as $row) {
            $isShort = \in_array(strtolower((string) $row['type']), ['varchar', 'char'], true);
            $limits[strtolower((string) $row['name'])] = [
                'nullable' => $row['nullable'] === 'YES',
                'unicode' => $row['charset'] === null || $row['charset'] === 'utf8mb4',
                'characters' => $isShort ? (int) $row['characters'] : null,
                'bytes' => !$isShort && $row['bytes'] !== null ? (int) $row['bytes'] : null,
            ];
        }

        return $limits;
    }

    public function exists(string $table): bool
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) > 0;
    }

    /**
     * @param list<string> $tables
     *
     * @return array<string, int> entries by table, only tables that exist
     */
    public function counts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            if ($this->exists($table)) {
                $counts[$table] = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::quote($table));
            }
        }

        return $counts;
    }

    /**
     * @param list<FieldColumn> $stored fields as they are defined now
     * @param list<FieldColumn> $wanted
     * @param bool              $strict also drop columns that belong to no field
     */
    public function plan(string $table, array $stored, array $wanted, bool $strict = false): TablePlan
    {
        $actual = $this->columns($table);
        $before = [];
        foreach ($stored as $field) {
            $before[strtolower($field->name)] = $field;
        }

        $added = [];
        $changed = [];
        foreach ($wanted as $field) {
            $key = strtolower($field->name);
            $column = $actual[$key] ?? null;
            if ($column === null) {
                $added[] = ['field' => $field, 'column' => $this->declaration($field->type)];
                continue;
            }
            $old = $before[$key] ?? null;
            // The column can differ from the definition, e.g. after an interrupted change
            $from = $old !== null && $this->matches($column, $old->type) ? $old->type : $this->typeOfColumn($column, $field->type);
            $conversion = ValueConversion::between($from, $field->type);
            $alter = !$this->matches($column, $field->type) || !$conversion->keepsColumn() || $column['nullable'] === $field->required;
            if ($alter || $from->name !== $field->type->name) {
                $changed[] = [
                    'field' => $field,
                    'current' => $column['name'],
                    'from' => strtoupper($column['definition']),
                    'fromType' => $from->name,
                    'column' => $this->declaration($field->type),
                    'conversion' => $conversion,
                    'alter' => $alter,
                    'becomesRequired' => $field->required && $column['nullable'],
                ];
            }
        }

        $removed = [];
        $leftovers = [];
        $names = array_map(static fn (FieldColumn $field): string => strtolower($field->name), $wanted);
        foreach ($actual as $key => $column) {
            if ($key === 'id' || \in_array($key, self::TIMES, true) || \in_array($key, $names, true)) {
                continue;
            }
            if (str_starts_with($key, self::NEW_COLUMN)) {
                $leftovers[] = $column['name'];
                continue;
            }
            $old = $before[$key] ?? null;
            if ($old === null && !$strict) {
                // Belongs to somebody else
                continue;
            }
            $type = $old !== null && $this->matches($column, $old->type) ? $old->type : $this->typeOfColumn($column, null);
            $removed[] = ['name' => $column['name'], 'label' => $old->label ?? $column['name'], 'type' => $type->name, 'column' => strtoupper($column['definition']), 'filled' => ValueConversion::filled($type)];
        }

        return new TablePlan($table, $added, $changed, $removed, $leftovers, array_values(array_diff(self::TIMES, array_keys($actual))));
    }

    /**
     * Fields of a new table.
     *
     * @param list<FieldColumn> $fields
     *
     * @return list<array{field: FieldColumn, column: string}>
     */
    public function declarations(array $fields): array
    {
        return array_map(fn (FieldColumn $field): array => ['field' => $field, 'column' => $this->declaration($field->type)], $fields);
    }

    /**
     * Counts entries by conditions with %s for the column.
     *
     * @param array<string, array{column: string, condition: string}> $conditions by any key
     *
     * @return array<string, int> "rows": all entries
     */
    public function count(string $table, array $conditions): array
    {
        $select = ['COUNT(*)'];
        foreach ($conditions as $condition) {
            $select[] = sprintf('COALESCE(SUM(%s), 0)', FieldConversion::on($condition['condition'], self::quote($condition['column'])));
        }
        $row = $this->connection->fetchNumeric('SELECT ' . implode(', ', $select) . ' FROM ' . self::quote($table));
        $counts = array_map(static fn (mixed $count): int => (int) $count, $row !== false ? $row : array_fill(0, \count($select), 0));

        return array_combine(['rows', ...array_keys($conditions)], $counts);
    }

    /**
     * How often each value of a choice is stored.
     *
     * @return array<int|string, int>
     */
    public function values(string $table, string $column): array
    {
        $quoted = self::quote($column);
        $values = [];
        foreach ($this->connection->fetchAllAssociative(sprintf("SELECT %s AS value, COUNT(*) AS amount FROM %s WHERE %s IS NOT NULL AND %s <> '' GROUP BY CAST(%s AS BINARY), %s", $quoted, self::quote($table), $quoted, $quoted, $quoted, $quoted)) as $row) {
            $values[(string) $row['value']] = ($values[(string) $row['value']] ?? 0) + (int) $row['amount'];
        }

        return $values;
    }

    /**
     * Newest entry as an example, null if there is none.
     *
     * @return array<string, mixed>|null
     */
    public function example(string $table): ?array
    {
        return $this->exists($table) ? ($this->connection->fetchAssociative('SELECT * FROM ' . self::quote($table) . ' ORDER BY id DESC LIMIT 1') ?: null) : null;
    }

    /**
     * @param list<FieldColumn> $fields
     */
    public function create(SchemaChange $change, string $table, array $fields): void
    {
        $columns = ['`id` INT UNSIGNED NOT NULL AUTO_INCREMENT'];
        foreach ($fields as $field) {
            $columns[] = self::quote($field->name) . ' ' . $this->declaration($field->type) . ($field->required ? ' NOT NULL' : ' NULL');
        }
        foreach (self::TIMES as $name) {
            $columns[] = self::quote($name) . ' DATETIME NOT NULL';
        }
        $columns[] = 'PRIMARY KEY (`id`)';
        $change->undo(function () use ($table): void {
            // Never a table with entries: it would not be the one made here
            if ($this->exists($table) && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::quote($table)) === 0) {
                $this->connection->executeStatement('DROP TABLE ' . self::quote($table));
            }
        });
        $this->connection->executeStatement(sprintf('CREATE TABLE %s (%s) ENGINE = InnoDB', self::quote($table), implode(', ', $columns)));
    }

    /**
     * @param Closure(): void $register stores the definition; runs when only the last step is left
     */
    public function apply(SchemaChange $change, TablePlan $plan, Closure $register): void
    {
        if ($plan->isEmpty()) {
            $register();
            $change->commit();

            return;
        }
        $table = self::quote($plan->table);
        $add = [];
        $fill = [];
        $finish = [];
        foreach ($plan->added as $added) {
            $name = self::quote($added['field']->name);
            $add[$added['field']->name] = $name . ' ' . $added['column'] . ' NULL';
            if ($added['field']->required) {
                $fill[] = $name . ' = ' . self::emptyValue($added['field']->type);
                $finish[] = sprintf('MODIFY %s %s NOT NULL', $name, $added['column']);
            }
        }
        foreach ($plan->times as $name) {
            $add[$name] = self::quote($name) . ' DATETIME NULL';
            $fill[] = self::quote($name) . ' = NOW()';
            $finish[] = sprintf('MODIFY %s DATETIME NOT NULL', self::quote($name));
        }
        foreach (array_filter($plan->changed, static fn (array $changed): bool => $changed['alter']) as $index => $changed) {
            $temporary = self::NEW_COLUMN . $index;
            $current = self::quote($changed['current']);
            $required = $changed['field']->required;
            $value = FieldConversion::on($changed['conversion']->value, $current);
            $add[$temporary] = self::quote($temporary) . ' ' . $changed['column'] . ' NULL';
            $fill[] = self::quote($temporary) . ' = ' . ($required ? sprintf('COALESCE(%s, %s)', $value, self::emptyValue($changed['field']->type)) : $value);
            $finish[] = 'DROP ' . $current;
            $finish[] = sprintf('CHANGE %s %s %s %s', self::quote($temporary), self::quote($changed['field']->name), $changed['column'], $required ? 'NOT NULL' : 'NULL');
        }
        foreach ($plan->removed as $removed) {
            $finish[] = 'DROP ' . self::quote($removed['name']);
        }

        if ($plan->leftovers !== []) {
            $this->connection->executeStatement(sprintf('ALTER TABLE %s %s', $table, implode(', ', array_map(static fn (string $name): string => 'DROP ' . self::quote($name), $plan->leftovers))));
        }
        if ($add !== []) {
            $change->undo(function () use ($plan, $table, $add): void {
                $made = array_intersect_key($this->columns($plan->table), array_change_key_case($add));
                if ($made !== []) {
                    $this->connection->executeStatement(sprintf('ALTER TABLE %s %s', $table, implode(', ', array_map(static fn (array $column): string => 'DROP ' . self::quote($column['name']), $made))));
                }
            });
            $this->connection->executeStatement(sprintf('ALTER TABLE %s %s', $table, implode(', ', array_map(static fn (string $column): string => 'ADD ' . $column, $add))));
        }
        $register();
        if ($finish !== []) {
            // The connection of the shop accepts wrong values and stores something else; here they must stop the change
            $mode = (string) $this->connection->fetchOne('SELECT @@SESSION.sql_mode');
            $locked = $this->lock($table);
            try {
                $this->connection->executeStatement('SET SESSION sql_mode = ?', [ltrim($mode . ',STRICT_ALL_TABLES', ',')]);
                if ($fill !== []) {
                    $this->connection->executeStatement(sprintf('UPDATE %s SET %s', $table, implode(', ', $fill)));
                }
                $this->connection->executeStatement(sprintf('ALTER TABLE %s %s', $table, implode(', ', $finish)));
            } finally {
                if ($locked) {
                    $this->connection->executeStatement('UNLOCK TABLES');
                }
                $this->connection->executeStatement('SET SESSION sql_mode = ?', [$mode]);
            }
        }
        $change->commit();
    }

    /**
     * Puts the table of a type aside; it comes back if a later step fails.
     */
    public function putAside(SchemaChange $change, string $type): void
    {
        $table = self::table($type);
        $deleted = self::deletedTable($type);
        if (!$this->exists($table)) {
            return;
        }
        if ($this->exists($deleted)) {
            // Left over from a type of this name that was deleted before
            $this->dropDeleted($type);
        }
        $change->undo(function () use ($type): void {
            $this->bringBack($type);
        });
        $this->connection->executeStatement(sprintf('RENAME TABLE %s TO %s', self::quote($table), self::quote($deleted)));
    }

    /**
     * @return bool false if there is no table to bring back
     */
    public function bringBack(string $type): bool
    {
        $table = self::table($type);
        $deleted = self::deletedTable($type);
        if ($this->exists($table) || !$this->exists($deleted)) {
            return false;
        }
        $this->connection->executeStatement(sprintf('RENAME TABLE %s TO %s', self::quote($deleted), self::quote($table)));

        return true;
    }

    public function dropDeleted(string $type): void
    {
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . self::quote(self::deletedTable($type)));
    }

    /**
     * An empty value for entries that have none although the field is required, null: there is none (dates).
     */
    public static function canBeEmpty(FieldType $type): bool
    {
        return self::emptyValue($type) !== 'NULL';
    }

    private static function emptyValue(FieldType $type): string
    {
        return match ($type->dbal) {
            Types::STRING, Types::TEXT => "''",
            Types::INTEGER, Types::SMALLINT, Types::BIGINT, Types::BOOLEAN, Types::FLOAT, Types::DECIMAL => '0',
            default => 'NULL',
        };
    }

    /**
     * Nobody saves an entry between copying the values and dropping the old columns. Without the privilege for it, the
     * change works as well, only this short moment stays open.
     */
    private function lock(string $quotedTable): bool
    {
        try {
            $this->connection->executeStatement('LOCK TABLES ' . $quotedTable . ' WRITE');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, array{name: string, type: string, definition: string, nullable: bool, length: int|null}> by the name in lower case
     */
    private function columns(string $table): array
    {
        $columns = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, COLUMN_TYPE AS definition, IS_NULLABLE AS nullable, CHARACTER_MAXIMUM_LENGTH AS length
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        );
        foreach ($rows as $row) {
            $columns[strtolower((string) $row['name'])] = [
                'name' => (string) $row['name'],
                'type' => strtolower((string) $row['type']),
                'definition' => (string) $row['definition'],
                'nullable' => $row['nullable'] === 'YES',
                'length' => $row['length'] !== null ? (int) $row['length'] : null,
            ];
        }

        return $columns;
    }

    /**
     * Type of the column in SQL, as the synchronization of the core creates it.
     */
    private function declaration(FieldType $type): string
    {
        return Type::getType($type->dbal)->getSQLDeclaration(
            ['name' => $type->name] + ($type->dbal === Types::STRING ? ['length' => ValueConversion::SHORT_TEXT] : []),
            $this->connection->getDatabasePlatform()
        );
    }

    /**
     * @param array{type: string, length: int|null, ...} $column
     */
    private function matches(array $column, FieldType $type): bool
    {
        $wanted = strtolower((string) preg_replace('/[^A-Za-z].*$/s', '', $this->declaration($type)));
        $wanted = ['integer' => 'int', 'numeric' => 'decimal', 'bool' => 'tinyint', 'json' => 'longtext'][$wanted] ?? $wanted;
        if (\in_array($wanted, self::TEXTS, true)) {
            return \in_array($column['type'], [...self::TEXTS, 'json'], true);
        }

        return $column['type'] === $wanted && ($type->dbal !== Types::STRING || $column['length'] >= ValueConversion::SHORT_TEXT);
    }

    /**
     * What a column holds, judged by its type only. A column that fits the wanted field holds its values.
     *
     * @param array{type: string, length: int|null, ...} $column
     */
    private function typeOfColumn(array $column, ?FieldType $wanted): FieldType
    {
        if ($wanted !== null && $this->matches($column, $wanted)) {
            return $wanted;
        }

        return match (true) {
            \in_array($column['type'], ['varchar', 'char'], true) => new FieldType('text', FieldType::KIND_TEXT, null, null, false, Types::STRING),
            \in_array($column['type'], ['int', 'mediumint', 'smallint', 'bigint'], true) => new FieldType('integer', FieldType::KIND_INTEGER, null, null, false, Types::INTEGER),
            $column['type'] === 'tinyint' => new FieldType('checkbox', FieldType::KIND_BOOLEAN, null, null, false, Types::BOOLEAN),
            $column['type'] === 'date' => new FieldType('date', FieldType::KIND_DATE, null, null, false, Types::DATE_MUTABLE),
            default => new FieldType('textarea', FieldType::KIND_LONG, null, null, false, Types::TEXT),
        };
    }

    private static function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
