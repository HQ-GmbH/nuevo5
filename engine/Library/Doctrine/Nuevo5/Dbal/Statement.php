<?php

declare(strict_types=1);

/*
 * Based on doctrine/dbal 3.10.7 (src/Statement.php, methods execute(), executeQuery() and executeStatement() with
 * parameters), Copyright (c) Doctrine Project, MIT license (see engine/Library/Doctrine/LICENSE).
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors) since 2026-12-13:
 * subclass of the statement of Doctrine DBAL 4 that keeps bindParam(), rowCount(), execute() and passing parameters to executeQuery() and
 * executeStatement(), accepts parameter types as integers and returns the result class of nuevo5
 * (bridge, see docs/handbuch/STICHPUNKTE.md). Parameters are bound one by one, as Doctrine DBAL 4 no longer passes
 * them to the driver on execution.
 * The modifications are licensed under the MIT license as well.
 */

namespace Nuevo5\Doctrine\Dbal;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Statement as DbalStatement;
use Doctrine\DBAL\Types\Type;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\Components\Dbal\LegacyParameterTypes;

use function is_int;
use Nuevo5\Components\BridgeDeprecation;

/**
 * Prepared statement of the core connection (Nuevo5\Components\Dbal\Connection).
 */
class Statement extends DbalStatement
{
    /**
     * Variables of bindParam(), read when the statement is executed.
     *
     * @var array<int|string, array{value: mixed, type: string|ParameterType|Type|int}>
     */
    private array $boundVariables = [];

    /**
     * Result or number of affected rows of the last execution, for rowCount().
     */
    private Result|int|string $lastExecution = 0;

    /**
     * Wraps a prepared statement of Doctrine DBAL.
     */
    public static function fromStatement(DbalStatement $statement): self
    {
        if ($statement instanceof self) {
            return $statement;
        }

        return new self($statement->conn, $statement->stmt, $statement->sql);
    }

    public function bindValue(
        string|int $param,
        mixed $value,
        string|ParameterType|Type|int $type = ParameterType::STRING,
    ): void {
        $type = LegacyParameterTypes::normalize($type);
        \assert(\is_string($type) || $type instanceof ParameterType || $type instanceof Type);

        // The last binding of a parameter counts, as with PDO
        unset($this->boundVariables[self::parameterKey($param)]);
        parent::bindValue($param, $value, $type);
    }

    /**
     * Binds a variable by reference; its value is read on every execution, as in Doctrine DBAL 3.
     *
     * @deprecated use bindValue() instead
     */
    public function bindParam(
        string|int $param,
        mixed &$variable,
        string|ParameterType|Type|int $type = ParameterType::STRING,
        ?int $length = null,
    ): bool {
        self::triggerDeprecation('dbal-statement-bindparam', 'Statement::bindParam() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use bindValue() instead.');

        $this->boundVariables[self::parameterKey($param)] = ['value' => &$variable, 'type' => $type];

        return true;
    }

    /**
     * Number of rows of the last execution, as in Doctrine DBAL 2 and 3.
     *
     * @deprecated use the return value of executeStatement() or Result::rowCount() instead
     */
    public function rowCount(): int|string
    {
        self::triggerDeprecation('dbal-statement-rowcount', 'Statement::rowCount() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use the return value of executeStatement() or Result::rowCount() instead.');

        return $this->lastExecution instanceof Result ? $this->lastExecution->rowCount() : $this->lastExecution;
    }

    /**
     * @deprecated use executeQuery() or executeStatement() instead
     *
     * @param array<mixed>|null $params
     */
    public function execute(?array $params = null): Result
    {
        self::triggerDeprecation('dbal-statement-execute', 'Statement::execute() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use executeQuery() or executeStatement() instead.');

        return $this->runQuery($params ?? []);
    }

    /**
     * @param array<mixed> $params no longer supported by Doctrine DBAL 4, bind them with bindValue() instead
     */
    public function executeQuery(array $params = []): Result
    {
        return $this->runQuery($params);
    }

    /**
     * @param array<mixed> $params no longer supported by Doctrine DBAL 4, bind them with bindValue() instead
     */
    public function executeStatement(array $params = []): int|string
    {
        $this->bindVariables();
        $this->bindLegacyParameters($params);
        $this->reportExecution();
        $affectedRows = parent::executeStatement();
        $this->lastExecution = $affectedRows;

        return $affectedRows;
    }

    /**
     * @param array<mixed> $params
     */
    private function runQuery(array $params): Result
    {
        $this->bindVariables();
        $this->bindLegacyParameters($params);
        $this->reportExecution();
        $result = Result::fromResult(parent::executeQuery(), $this->conn);
        $this->lastExecution = $result;

        return $result;
    }

    private function reportExecution(): void
    {
        if ($this->conn instanceof NuevoConnection) {
            $this->conn->referenceRows()->executing($this->sql);
        }
    }

    private function bindVariables(): void
    {
        $variables = $this->boundVariables;
        foreach ($variables as $param => $variable) {
            $this->bindValue($param, $variable['value'], $variable['type']);
        }
        // bindValue() ends the binding by reference; it stays for the next execution
        $this->boundVariables = $variables;
    }

    /**
     * PDO accepts named parameters with and without the leading colon.
     */
    private static function parameterKey(string|int $param): string|int
    {
        return \is_string($param) ? ltrim($param, ':') : $param;
    }

    /**
     * Binds the parameters of the former execute($params) as strings, as the PDO driver of Doctrine DBAL 3 did;
     * positional parameters of a list start with 1 when bound.
     *
     * @param array<mixed> $params
     */
    private function bindLegacyParameters(array $params): void
    {
        if ($params === []) {
            return;
        }

        self::triggerDeprecation('dbal-statement-parameters', 'Passing parameters on execution is not supported by Doctrine DBAL 4; nuevo5 binds them. Use bindValue() before the execution instead.');

        foreach ($params as $key => $value) {
            $this->bindValue(is_int($key) ? $key + 1 : $key, $value);
        }
    }

    private static function triggerDeprecation(string $bridge, string $message): void
    {
        BridgeDeprecation::trigger($bridge, '%s', $message);
    }
}
