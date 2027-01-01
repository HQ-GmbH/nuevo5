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

namespace Nuevo5\AdminApi\Sql;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration;
use Nuevo5\Components\Dbal\Connection;
use PDO;
use PDOException;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Throwable;

/**
 * Tries own SQL of a user (shipping methods, product exports): on a connection of its own, in a read-only transaction
 * and with a time limit, and with codes instead of the messages of the database.
 *
 * @phpstan-type Problem array{code: string, term: string|null}
 */
final class SqlTrial
{
    private const ERRORS = [
        1064 => 'syntax', 1149 => 'syntax', 1054 => 'unknown_column', 1109 => 'unknown_table', 1146 => 'unknown_table', 1305 => 'unknown_function', 1630 => 'unknown_function',
        1128 => 'unknown_function', 1052 => 'ambiguous', 1242 => 'several_rows', 1241 => 'several_columns', 1111 => 'aggregate', 1582 => 'parameters', 1583 => 'parameters',
        1969 => 'timeout', 3024 => 'timeout', 1317 => 'timeout', 1205 => 'timeout', 1792 => 'not_allowed', 1142 => 'not_allowed', 1143 => 'not_allowed', 1044 => 'not_allowed',
        1370 => 'not_allowed', 1227 => 'not_allowed',
    ];

    /**
     * Errors whose message names a word of the statement
     */
    private const NAMED = [1054, 1109, 1146, 1305, 1630, 1128, 1052, 1582, 1583];

    /**
     * @param array<string, mixed> $dbConfig
     */
    public static function connect(array $dbConfig, int $seconds): Connection
    {
        // Never a shared connection: its limits would stay for the next request
        $pdo = Db::createPDO(['pdoOptions' => [PDO::ATTR_PERSISTENT => false] + (\is_array($dbConfig['pdoOptions'] ?? null) ? $dbConfig['pdoOptions'] : [])] + $dbConfig);
        $pdo->exec(self::limit((string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION), $seconds));
        $pdo->exec('SET SESSION lock_wait_timeout = 1');
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $pdo->exec('START TRANSACTION READ ONLY');
        $connection = Db::createDbalConnection($dbConfig, new Configuration(), new EventManager(), $pdo);
        \assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Statement that limits the time of each query of a connection.
     *
     * @param int|null $seconds null: back to the setting of the server
     */
    public static function limit(string $serverVersion, ?int $seconds): string
    {
        return str_contains(strtolower($serverVersion), 'mariadb')
            ? 'SET SESSION max_statement_time = ' . ($seconds ?? 'DEFAULT')
            : 'SET SESSION max_execution_time = ' . ($seconds !== null ? $seconds * 1000 : 'DEFAULT');
    }

    /**
     * MySQL does not always report the time limit: a subquery cut off early can count as an empty result.
     *
     * @template T
     *
     * @param callable(): T $query
     *
     * @return T
     */
    public static function inTime(int $seconds, callable $query): mixed
    {
        $start = hrtime(true);
        $result = $query();
        if (hrtime(true) - $start >= $seconds * 1_000_000_000) {
            $timeout = new PDOException('Time limit reached');
            $timeout->errorInfo = ['HY000', 3024, 'Time limit reached'];
            throw $timeout;
        }

        return $result;
    }

    /**
     * Code instead of the message of the database, which names tables and parts of the query.
     *
     * @return Problem|null null if it is no error of the database
     */
    public static function problem(Throwable $exception): ?array
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                $number = (int) ($cause->errorInfo[1] ?? 0);
                $term = null;
                if (\in_array($number, self::NAMED, true) && preg_match('/(?:[\'"`]|^FUNCTION )([^\'"`\s]{1,100})(?:[\'"`]| does not exist)/', (string) ($cause->errorInfo[2] ?? ''), $match) === 1) {
                    // "database.table" and "database.function"
                    $term = \in_array($number, [1146, 1305, 1630], true) ? substr((string) strrchr('.' . $match[1], '.'), 1) : $match[1];
                }

                return ['code' => self::ERRORS[$number] ?? 'other', 'term' => $term];
            }
        }

        return null;
    }

    /**
     * Short form for a message of the Ext JS backend, e.g. "unknown_column: b.foo".
     *
     * @param Problem $problem
     */
    public static function describe(array $problem): string
    {
        return $problem['code'] . ($problem['term'] !== null ? ': ' . $problem['term'] : '');
    }
}
