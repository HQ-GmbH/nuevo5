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

namespace Nuevo5\AdminApi\FreeText;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\SchemaOperatorInterface;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * Changes the columns of a free text field and its settings (s_attribute_configuration) together.
 *
 * MySQL and MariaDB commit before and after every ALTER TABLE, so there is no transaction to roll back. Every step
 * therefore leaves the step that takes it back; if one table fails, the tables before it are restored.
 *
 * @phpstan-type Settings array<string, mixed>
 */
final class FieldSchema
{
    private const LOCK = 'free_text_fields';

    /**
     * ALTER TABLE waits for running transactions, and all later queries wait behind it. After these seconds it gives up
     * instead of blocking the shop.
     */
    private const LOCK_WAIT = 10;

    private const ERROR_LOCK_WAIT = 1205;

    /**
     * @var list<Closure(): void>
     */
    private array $undo = [];

    private int $backups = 0;

    public function __construct(
        private readonly Connection $connection,
        private readonly CrudServiceInterface $crudService,
        private readonly SchemaOperatorInterface $schemaOperator,
        private readonly TypeMappingInterface $typeMapping,
        private readonly ModelManager $models,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Runs one change at a time. A failed step takes the finished ones back.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function run(Closure $work): mixed
    {
        // Closing the browser must not stop the work between two tables
        ignore_user_abort(true);
        @set_time_limit(0);
        if (!ShopLock::acquire($this->connection, self::LOCK, 5)) {
            throw self::busy();
        }
        $wait = (int) $this->connection->fetchOne('SELECT @@SESSION.lock_wait_timeout');
        $this->undo = [];
        try {
            $this->connection->executeStatement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT);

            return $work();
        } catch (ProblemException $exception) {
            $this->takeBack();
            throw $exception;
        } catch (Throwable $exception) {
            $this->takeBack();
            $this->logger->error('Changing a free text field failed.', ['exception' => $exception]);
            throw self::problem($exception);
        } finally {
            $this->undo = [];
            $this->connection->executeStatement('SET SESSION lock_wait_timeout = ' . max(1, $wait));
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * @param Settings $settings of CrudService::update()
     */
    public function create(string $table, string $column, string $type, array $settings, bool|float|int|string|null $default): void
    {
        $this->undo[] = function () use ($table, $column): void {
            if ($this->hasColumn($table, $column)) {
                $this->schemaOperator->dropColumn($table, $column);
            }
            $this->connection->delete('s_attribute_configuration', ['table_name' => $table, 'column_name' => $column]);
        };
        $this->crudService->update($table, $column, $type, $settings, null, false, self::storable($default));
    }

    /**
     * Changes a field of one table; values that do not fit the new type are emptied.
     *
     * @param Settings $settings of CrudService::update()
     */
    public function change(string $table, string $column, string $newColumn, string $type, array $settings, bool|float|int|string|null $default, ?FieldConversion $conversion): void
    {
        $before = $this->columnDefinition($table, $column);
        $this->backupSettings($table, $column, $newColumn);
        if ($conversion !== null) {
            $this->prepareValues($table, $column, $before, $conversion);
        }

        $this->crudService->update($table, $column, $type, $settings, $newColumn, false, self::storable($default));
        $after = $this->columnDefinition($table, $newColumn);
        if ($after !== $before || $newColumn !== $column) {
            $this->undo[] = function () use ($table, $column, $newColumn, $before): void {
                $this->alter($table, $newColumn, $column, $before);
            };
        }
        // CrudService compares defaults loosely: for it, 0 and "no default" are the same
        if (\in_array($type, FieldInput::TYPES_WITH_DEFAULT, true) && ($after['default'] === null) !== ($default === null)) {
            $this->schemaOperator->changeColumn($table, $newColumn, $newColumn, $this->typeMapping->unifiedToSQL($type), self::storable($default) ?? CrudServiceInterface::NULL_STRING);
        }
    }

    /**
     * Cannot be taken back.
     */
    public function delete(string $table, string $column): void
    {
        $this->crudService->delete($table, $column);
    }

    /**
     * Empties the field of all records.
     */
    public function reset(string $table, string $column): void
    {
        if ($this->columnDefinition($table, $column)['nullable']) {
            $this->schemaOperator->resetColumn($table, $column);

            return;
        }
        // The translations of the articles do not allow NULL in the fields every shop has
        $this->connection->executeStatement(sprintf("UPDATE %s SET %s = ''", $this->quote($table), $this->quote($column)));
    }

    public function hasColumn(string $table, string $column): bool
    {
        return \in_array(strtolower($column), $this->columns($table), true);
    }

    /**
     * @return list<string> names in lower case
     */
    public function columns(string $table): array
    {
        return array_map(
            static fn (mixed $name): string => strtolower((string) $name),
            $this->connection->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table])
        );
    }

    /**
     * Counts records by conditions on the column.
     *
     * @param array<string, string> $conditions name => condition with %s for the column
     *
     * @return array<string, int>
     */
    public function count(string $table, string $column, array $conditions): array
    {
        $select = ['COUNT(*) AS `rows`'];
        foreach ($conditions as $name => $condition) {
            $select[] = sprintf('COALESCE(SUM(%s), 0) AS %s', FieldConversion::on($condition, $this->quote($column)), $this->quote($name));
        }
        $row = $this->connection->fetchAssociative('SELECT ' . implode(', ', $select) . ' FROM ' . $this->quote($table));

        return array_map(static fn (mixed $count): int => (int) $count, $row !== false ? $row : []);
    }

    /**
     * How many records use a value of a selection. "s" and "S" are two values, although the table compares them as one.
     *
     * @return list<array{value: string, count: int}>
     */
    public function valueCounts(string $table, string $column, int $limit): array
    {
        $quoted = $this->quote($column);
        $rows = $this->connection->fetchAllAssociative(sprintf(
            "SELECT %s AS value, COUNT(*) AS count FROM %s WHERE %s IS NOT NULL AND %s <> '' GROUP BY %s, CAST(%s AS BINARY) ORDER BY count DESC LIMIT %d",
            $quoted,
            $this->quote($table),
            $quoted,
            $quoted,
            $quoted,
            $quoted,
            $limit
        ));

        return array_map(static fn (array $row): array => ['value' => (string) $row['value'], 'count' => (int) $row['count']], $rows);
    }

    private static function storable(bool|float|int|string|null $default): float|int|string|null
    {
        return \is_bool($default) ? (int) $default : $default;
    }

    private static function busy(): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The table is in use at the moment. Nothing was changed; try again in a moment.', 'about:blank', [], null, ['code' => 'table_busy']);
    }

    private static function problem(Throwable $exception): ProblemException
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof DriverException && $cause->getCode() === self::ERROR_LOCK_WAIT) {
                return self::busy();
            }
        }

        return new ProblemException(409, 'Conflict', 'The database refused the change. The reason is in the log of the shop.', 'about:blank', [], $exception, ['code' => 'schema_failed']);
    }

    private function takeBack(): void
    {
        if ($this->undo === []) {
            return;
        }
        // A failed flush() closes the entity manager; the steps below need the state of the database only
        if ($this->models->isOpen()) {
            $this->models->clear();
        }
        foreach (array_reverse($this->undo) as $step) {
            try {
                $step();
            } catch (Throwable $exception) {
                $this->logger->critical('Taking back a change of a free text field failed.', ['exception' => $exception]);
            }
        }
        if ($this->models->isOpen()) {
            $this->models->clear();
        }
    }

    private function backupSettings(string $table, string $column, string $newColumn): void
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_attribute_configuration WHERE table_name = ? AND column_name = ?', [$table, $column]);
        $this->undo[] = function () use ($table, $newColumn, $row): void {
            if ($row === false) {
                $this->connection->delete('s_attribute_configuration', ['table_name' => $table, 'column_name' => $newColumn]);

                return;
            }
            $columns = array_map(fn (string $name): string => $this->quote($name) . ' = ?', array_keys($row));
            $this->connection->executeStatement(sprintf('UPDATE s_attribute_configuration SET %s WHERE id = ?', implode(', ', $columns)), [...array_values($row), $row['id']]);
        };
    }

    /**
     * @param array{type: string, nullable: bool, default: string|null} $before
     */
    private function prepareValues(string $table, string $column, array $before, FieldConversion $conversion): void
    {
        $preparation = $conversion->preparation();
        if ($preparation === null) {
            return;
        }
        $quotedTable = $this->quote($table);
        $quotedColumn = $this->quote($column);
        $condition = FieldConversion::on($preparation['condition'], $quotedColumn);

        $backup = $this->quote('nuevo5_free_text_backup_' . ++$this->backups);
        $this->connection->executeStatement('DROP TEMPORARY TABLE IF EXISTS ' . $backup);
        $this->connection->executeStatement(sprintf('CREATE TEMPORARY TABLE %s (id INT UNSIGNED NOT NULL PRIMARY KEY, old_value %s NULL)', $backup, $before['type']));
        $this->connection->executeStatement(sprintf('INSERT INTO %s (id, old_value) SELECT id, %s FROM %s WHERE %s', $backup, $quotedColumn, $quotedTable, $condition));
        $this->undo[] = function () use ($quotedTable, $quotedColumn, $backup): void {
            $this->connection->executeStatement(sprintf('UPDATE %s t INNER JOIN %s b ON b.id = t.id SET t.%s = b.old_value', $quotedTable, $backup, $quotedColumn));
        };

        if (!$before['nullable']) {
            $this->undo[] = function () use ($table, $column, $before): void {
                $this->alter($table, $column, $column, $before);
            };
            $this->alter($table, $column, $column, ['nullable' => true] + $before);
        }
        $this->connection->executeStatement(sprintf('UPDATE %s SET %s = %s WHERE %s', $quotedTable, $quotedColumn, FieldConversion::on($preparation['value'], $quotedColumn), $condition));
    }

    /**
     * @return array{type: string, nullable: bool, default: string|null} as the database describes the column
     */
    private function columnDefinition(string $table, string $column): array
    {
        $row = $this->connection->fetchAssociative('SHOW COLUMNS FROM ' . $this->quote($table) . ' WHERE Field = ?', [$column]);

        return [
            'type' => (string) ($row['Type'] ?? ''),
            'nullable' => ($row['Null'] ?? 'YES') === 'YES',
            'default' => isset($row['Default']) && $row['Default'] !== 'NULL' ? (string) $row['Default'] : null,
        ];
    }

    /**
     * Brings a column back to a definition read from the database.
     *
     * @param array{type: string, nullable: bool, default: string|null} $definition
     */
    private function alter(string $table, string $column, string $newColumn, array $definition): void
    {
        $this->connection->executeStatement(sprintf(
            'ALTER TABLE %s CHANGE %s %s %s %s%s',
            $this->quote($table),
            $this->quote($column),
            $this->quote($newColumn),
            $definition['type'],
            $definition['nullable'] ? 'NULL' : 'NOT NULL',
            $definition['default'] !== null ? ' DEFAULT ' . $this->connection->quote(trim($definition['default'], "'")) : ($definition['nullable'] ? ' DEFAULT NULL' : '')
        ));
    }

    private function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
