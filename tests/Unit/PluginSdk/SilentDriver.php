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

namespace Shopware\Tests\Unit\PluginSdk;

use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\ParameterType;
use PDO;
use RuntimeException;

/**
 * Database driver without a database: notes the transactions and answers every query with the ids in $rows.
 */
final class SilentDriver extends AbstractMySQLDriver implements DriverConnection, Statement, Result
{
    /**
     * @var list<int>
     */
    public array $rows = [];

    /**
     * @var list<string>
     */
    public array $statements = [];

    public bool $commitFails = false;

    public function connect(array $params): DriverConnection
    {
        return $this;
    }

    public function prepare(string $sql): Statement
    {
        $this->statements[] = $sql;

        return $this;
    }

    public function query(string $sql): Result
    {
        $this->statements[] = $sql;

        return $this;
    }

    public function quote(string $value): string
    {
        return "'" . $value . "'";
    }

    public function exec(string $sql): int
    {
        $this->statements[] = $sql;

        return 0;
    }

    public function lastInsertId(): int
    {
        return 0;
    }

    public function beginTransaction(): void
    {
        $this->statements[] = 'BEGIN';
    }

    public function commit(): void
    {
        if ($this->commitFails) {
            throw new RuntimeException('The server has gone away.');
        }
        $this->statements[] = 'COMMIT';
    }

    public function rollBack(): void
    {
        $this->statements[] = 'ROLLBACK';
    }

    public function getNativeConnection(): PDO
    {
        throw new RuntimeException('There is no database.');
    }

    public function getServerVersion(): string
    {
        return '8.4.0';
    }

    public function bindValue(int|string $param, mixed $value, ParameterType $type): void
    {
    }

    public function execute(): Result
    {
        return $this;
    }

    public function fetchNumeric(): false
    {
        return false;
    }

    public function fetchAssociative(): false
    {
        return false;
    }

    public function fetchOne(): false
    {
        return false;
    }

    public function fetchAllNumeric(): array
    {
        return [];
    }

    public function fetchAllAssociative(): array
    {
        return [];
    }

    public function fetchFirstColumn(): array
    {
        return $this->rows;
    }

    public function rowCount(): int
    {
        return 0;
    }

    public function columnCount(): int
    {
        return 1;
    }

    public function free(): void
    {
    }
}
