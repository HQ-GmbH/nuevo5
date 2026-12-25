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

namespace Nuevo5\Components\Dbal;

use Closure;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;

/**
 * Remembers reference data (countries, payment methods, themes, SEO addresses …) within a request, so that the same
 * query does not run several times for one page.
 *
 * An entry ends with the first statement that names one of its tables, with a transaction or a rollback, and after a
 * few seconds, so that a long command sees the changes of others. {@see Connection} and
 * Enlight_Components_Db_Adapter_Pdo_Mysql report the statements; what a plugin writes with its own PDO is not noticed.
 *
 * Not for data that is read, changed and saved again, nor for baskets, orders, customers, stock and prices.
 */
final class ReferenceRows
{
    private const MAX_SECONDS = 5;

    private const MAX_ENTRIES = 500;

    /**
     * Larger results, for example the addresses of a sitemap, are read once and would only fill the memory.
     */
    private const MAX_ROWS = 1000;

    private const MAX_KEY_LENGTH = 65536;

    /**
     * Not with a second statement behind it; a common table expression (WITH) can also write.
     */
    private const READING = '/^[\s(]*(?:select|show|set|explain|describe|start|begin|commit|savepoint|release)\b(?!.*;\s*\w)/is';

    /**
     * Whoever locks reads the current state afterwards.
     */
    private const LOCKING = '/\b(?:for\s+update|lock\s+in|get_lock)\b/i';

    /**
     * @var array<string, array{float, mixed}>
     */
    private array $entries = [];

    /**
     * Keys of the entries by table
     *
     * @var array<string, array<string, true>>
     */
    private array $tables = [];

    /**
     * Tables with a prepared statement that writes: it may run at any time
     *
     * @var array<string, true>
     */
    private array $prepared = [];

    /**
     * Rows of a query that only reads reference data.
     *
     * @param array<mixed> $params
     * @param array<mixed> $types
     *
     * @return list<array<string, mixed>>
     */
    public static function fetch(DbalConnection $connection, string $sql, array $params = [], array $types = []): array
    {
        $load = static fn (): array => $connection->fetchAllAssociative($sql, $params, $types);
        preg_match_all('/\b(?:from|join)\s+`?(\w+)/i', $sql, $tables);
        // The aliases of FieldHelper::addTranslation() contain a new uniqid() every time
        $key = preg_replace('/(translation)[0-9a-f]{13}/', '$1', $sql . "\0" . serialize([$params, $types]));

        return self::remember($connection, (string) $key, $tables[1], $load);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function fetchBuilder(DbalConnection $connection, DbalQueryBuilder $query): array
    {
        return self::fetch($connection, $query->getSQL(), $query->getParameters(), $query->getParameterTypes());
    }

    /**
     * Result of $load, which only reads the tables. With a connection of another class it runs every time.
     *
     * @template T
     *
     * @param list<string> $tables
     * @param Closure(): T $load
     *
     * @return T
     */
    public static function remember(DbalConnection $connection, string $key, array $tables, Closure $load): mixed
    {
        if (!$connection instanceof Connection) {
            return $load();
        }

        return $connection->referenceRows()->entry($key, $tables, $load);
    }

    /**
     * Before a statement runs
     */
    public function executing(string $sql): void
    {
        if ($this->entries === []) {
            return;
        }
        if (preg_match(self::READING, $sql) === 1) {
            if (preg_match(self::LOCKING, $sql) === 1) {
                $this->clear();
            }

            return;
        }
        if (preg_match('/^\s*(?:rollback|call)\b/i', $sql) === 1) {
            $this->clear();

            return;
        }
        foreach ($this->tables as $table => $keys) {
            if (stripos($sql, $table) !== false) {
                $this->entries = array_diff_key($this->entries, $keys);
                unset($this->tables[$table]);
            }
        }
    }

    /**
     * A statement was prepared that reports none of its executions.
     */
    public function preparing(string $sql): void
    {
        if (preg_match(self::READING, $sql) === 1) {
            return;
        }
        $this->executing($sql);
        preg_match_all('/\bs_\w+/i', $sql, $tables);
        $this->prepared += array_fill_keys(array_map('strtolower', $tables[0]), true);
    }

    public function clear(): void
    {
        $this->entries = $this->tables = [];
    }

    /**
     * @template T
     *
     * @param list<string> $tables
     * @param Closure(): T $load
     *
     * @return T
     */
    private function entry(string $key, array $tables, Closure $load): mixed
    {
        $now = microtime(true);
        if (isset($this->entries[$key]) && abs($now - $this->entries[$key][0]) < self::MAX_SECONDS) {
            /** @var T $value */
            $value = $this->entries[$key][1];

            return $value;
        }
        $value = $load();
        $tables = array_map('strtolower', $tables);
        if ($tables === [] || \strlen($key) > self::MAX_KEY_LENGTH || (\is_array($value) && \count($value) > self::MAX_ROWS)
            || array_intersect_key(array_fill_keys($tables, true), $this->prepared) !== []) {
            return $value;
        }
        // The first entry is the oldest one: a long command does not keep what no longer counts
        $oldest = reset($this->entries);
        if (\count($this->entries) >= self::MAX_ENTRIES || ($oldest !== false && abs($now - $oldest[0]) >= self::MAX_SECONDS)) {
            $this->clear();
        }
        $this->entries[$key] = [$now, $value];
        foreach ($tables as $table) {
            $this->tables[$table][$key] = true;
        }

        return $value;
    }
}
