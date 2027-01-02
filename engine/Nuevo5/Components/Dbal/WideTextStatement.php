<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Dbal;

use Closure;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\ParameterType;

/**
 * Prepared statement of {@see WideTextConnection}.
 */
final class WideTextStatement extends AbstractStatementMiddleware
{
    /**
     * @var array<int|string, array{mixed, ParameterType}>
     */
    private array $bound = [];

    /**
     * @param Closure(string): Statement $prepare
     */
    public function __construct(Statement $statement, private readonly string $sql, private readonly Closure $prepare)
    {
        parent::__construct($statement);
    }

    public function bindValue(int|string $param, mixed $value, ParameterType $type): void
    {
        $this->bound[$param] = [$value, $type];
        parent::bindValue($param, $value, $type);
    }

    public function execute(): Result
    {
        $values = [];
        foreach ($this->bound as $param => [$value]) {
            $values[\is_int($param) ? $param - 1 : $param] = $value;
        }

        return WideText::run($this->sql, $values, function (string $sql): Result {
            if ($sql === $this->sql) {
                return parent::execute();
            }
            $statement = ($this->prepare)($sql);
            foreach ($this->bound as $param => [$value, $type]) {
                $statement->bindValue($param, $value, $type);
            }

            return $statement->execute();
        });
    }
}
