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

namespace Nuevo5\AdminApi\Dashboard;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\DriverException;

/**
 * Runs queries with a time limit, so that the start page and the search do not wait for a large table or a lock.
 *
 * Only the database can stop a query. MySQL does so for a SELECT that only reads, not for other statements nor within stored
 * procedures, and without an error if its timer fails (status variable Max_execution_time_set_failed). What took too long
 * there is only noticed afterwards.
 */
class QueryTimeLimit
{
    /**
     * Error of MariaDB and of MySQL for a query that was stopped
     */
    private const CODES = [1969, 3024];

    private ?bool $mariaDb = null;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Can be nested: the limit of the caller applies again afterwards.
     *
     * @template T
     *
     * @param int           $milliseconds limit of each query; on MySQL also of all queries together, as MySQL does not always
     *                                    report a stopped query (a subquery cut off early can count as an empty result)
     * @param callable(): T $work
     *
     * @throws QueryTooSlowException
     *
     * @return T
     */
    public function run(int $milliseconds, callable $work): mixed
    {
        $before = $this->limit($milliseconds);
        $start = hrtime(true);
        try {
            $result = $work();
        } catch (DriverException $exception) {
            if (\in_array($exception->getCode(), self::CODES, true)) {
                throw new QueryTooSlowException('A query took longer than ' . $milliseconds . ' ms.', 0, $exception);
            }
            throw $exception;
        } finally {
            $this->restore($before);
        }
        if ($this->mariaDb === false && hrtime(true) - $start >= $milliseconds * 1_000_000) {
            throw new QueryTooSlowException('The queries took longer than ' . $milliseconds . ' ms.');
        }

        return $result;
    }

    /**
     * @return string|null value to restore, null if the database has no limit to set
     */
    private function limit(int $milliseconds): ?string
    {
        try {
            $this->mariaDb ??= str_contains(strtolower((string) $this->connection->fetchOne('SELECT VERSION()')), 'mariadb');
            if ($this->mariaDb) {
                $before = (string) $this->connection->fetchOne('SELECT @@SESSION.max_statement_time');
                $this->connection->executeStatement('SET SESSION max_statement_time = ' . sprintf('%.3F', $milliseconds / 1000));
            } else {
                $before = (string) $this->connection->fetchOne('SELECT @@SESSION.max_execution_time');
                $this->connection->executeStatement('SET SESSION max_execution_time = ' . $milliseconds);
            }

            return $before;
        } catch (DbalException) {
            return null;
        }
    }

    private function restore(?string $before): void
    {
        if ($before === null || !is_numeric($before)) {
            return;
        }
        try {
            $this->connection->executeStatement($this->mariaDb === true
                ? 'SET SESSION max_statement_time = ' . sprintf('%.6F', (float) $before)
                : 'SET SESSION max_execution_time = ' . (int) $before);
        } catch (DbalException) {
            // The connection is gone, and the limit with it
        }
    }
}
