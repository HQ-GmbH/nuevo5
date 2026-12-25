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

namespace Nuevo5\Components\Dbal;

use Closure;
use Doctrine\DBAL\Cache\QueryCacheProfile;
use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder as DbalExpressionBuilder;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Doctrine\Dbal\Result;
use Nuevo5\Doctrine\Dbal\Statement;
use Nuevo5\PluginSdk\Internal\TransactionObserver;
use PDO;
use Stringable;
use Throwable;

/**
 * Connection class of the core (service "dbal_connection", class Doctrine\DBAL\Connection).
 *
 * Bridges for plugins, each reports a deprecation (doctrine/deprecations):
 * - Named parameters with a leading colon: up to DBAL 2, ['id' => 1] and [':id' => 1] worked for "WHERE id = :id", also
 *   via QueryBuilder::setParameter(':id', 1). DBAL 3 and 4 only accept names without the colon and fail with
 *   "Named parameter "id" does not have a bound value". The leading colon is removed before the query is executed.
 * - Parameter types as integers (\PDO::PARAM_*, Connection::PARAM_INT_ARRAY etc. of DBAL 3) are converted to the
 *   enums of DBAL 4 ({@see LegacyParameterTypes}).
 * - Methods removed in DBAL 4: executeUpdate(), exec(), query(), getSchemaManager(), getExpressionBuilder() and
 *   getWrappedConnection(); quote() accepts other values than strings as in DBAL 3; lastInsertId() accepts the former
 *   sequence name and returns "0" instead of throwing an exception when there is no identity value, as in DBAL 3.
 * - Results, prepared statements, query builders and expression builders of this connection keep further methods of
 *   DBAL 3 ({@see Result}, {@see Statement}, {@see QueryBuilder}, {@see ExpressionBuilder}).
 *
 * Own method: afterCommit() for work that other requests may only notice once the data is saved.
 *
 * It also tells an observer about its transactions, so that changes are only reported to plugins once they are
 * committed ({@see TransactionObserver}).
 */
class Connection extends DbalConnection
{
    /**
     * With the nesting level of the transaction each one belongs to
     *
     * @var list<array{int, Closure(): void}>
     */
    private array $afterCommit = [];

    private ?TransactionObserver $transactionObserver = null;

    private ?ReferenceRows $referenceRows = null;

    /**
     * Reference data remembered within the request, see {@see ReferenceRows::fetch()}
     */
    public function referenceRows(): ReferenceRows
    {
        return $this->referenceRows ??= new ReferenceRows();
    }

    /**
     * For the plugin SDK only; null: nobody
     */
    public function observeTransactions(?TransactionObserver $observer): void
    {
        $this->transactionObserver = $observer;
    }

    /**
     * Runs the callback after the commit of the outermost transaction, at once without a transaction. After a rollback
     * of the transaction it was registered in, or of one around that, it is dropped. The data is saved already, so the callback must not throw.
     *
     * @param Closure(): void $callback
     */
    public function afterCommit(Closure $callback): void
    {
        if ($this->isTransactionActive()) {
            $this->afterCommit[] = [$this->getTransactionNestingLevel(), $callback];

            return;
        }

        $callback();
    }

    /**
     * {@see afterCommit()} for a connection of any class; at once if it does not know the method.
     *
     * @param Closure(): void $callback
     */
    public static function runAfterCommit(DbalConnection $connection, Closure $callback): void
    {
        $connection instanceof self ? $connection->afterCommit($callback) : $callback();
    }

    public function beginTransaction(): void
    {
        // Within a transaction, code may lock a record and read it again
        $this->referenceRows?->clear();
        parent::beginTransaction();
        $this->transactionObserver?->transactionBegan($this->getTransactionNestingLevel());
    }

    public function commit(): void
    {
        $level = $this->getTransactionNestingLevel();
        // A transaction that can only be rolled back stays open: the parent throws, the rollback follows
        $observer = $level === 0 || $this->isRollbackOnly() ? null : $this->transactionObserver;
        $observer?->transactionCommitting($level);
        try {
            parent::commit();
        } catch (Throwable $exception) {
            $observer?->transactionLost($level);
            $this->dropCallbacksWithoutTransaction();
            throw $exception;
        }
        $observer?->transactionCommitted();

        if ($this->isTransactionActive()) {
            // They belong to the transaction around the committed one now
            foreach ($this->afterCommit as $key => [$callbackLevel]) {
                $this->afterCommit[$key][0] = min($callbackLevel, $level - 1);
            }

            return;
        }

        $callbacks = array_column($this->afterCommit, 1);
        $this->afterCommit = [];
        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    public function rollBack(): void
    {
        $level = $this->getTransactionNestingLevel();
        try {
            parent::rollBack();
        } finally {
            $this->referenceRows?->clear();
            if ($level > 0) {
                $this->transactionObserver?->transactionLost($level);
            }
            // What was registered in the lost transaction was not saved, even if the one around it is committed
            $this->afterCommit = array_values(array_filter($this->afterCommit, static fn (array $entry): bool => $entry[0] < $level));
            $this->dropCallbacksWithoutTransaction();
        }
    }

    public function close(): void
    {
        parent::close();
        $this->referenceRows?->clear();
        $this->transactionObserver?->transactionLost(1);
        $this->dropCallbacksWithoutTransaction();
    }

    public function executeQuery(
        string $sql,
        array $params = [],
        array $types = [],
        ?QueryCacheProfile $qcp = null,
    ): Result {
        $this->referenceRows?->executing($sql);

        return Result::fromResult(
            parent::executeQuery($sql, self::normalizeNames($params), self::normalizeTypes($types), $qcp),
            $this
        );
    }

    public function executeCacheQuery(string $sql, array $params, array $types, QueryCacheProfile $qcp): Result
    {
        return Result::fromResult(
            parent::executeCacheQuery($sql, self::normalizeNames($params), self::normalizeTypes($types), $qcp),
            $this
        );
    }

    public function executeStatement(string $sql, array $params = [], array $types = []): int|string
    {
        $this->referenceRows?->executing($sql);

        return parent::executeStatement($sql, self::normalizeNames($params), self::normalizeTypes($types));
    }

    public function prepare(string $sql): Statement
    {
        return Statement::fromStatement(parent::prepare($sql));
    }

    public function createQueryBuilder(): QueryBuilder
    {
        return new QueryBuilder($this);
    }

    public function createExpressionBuilder(): ExpressionBuilder
    {
        return new ExpressionBuilder($this);
    }

    /**
     * Doctrine DBAL 4 throws an exception when there is no identity value and no longer accepts a sequence name; as with
     * DBAL 3 on MySQL, "0" is returned in that case and the argument is ignored.
     */
    public function lastInsertId(mixed $name = null): int|string
    {
        if ($name !== null) {
            BridgeDeprecation::trigger(
                'dbal-lastinsertid-name',
                'Connection::lastInsertId() no longer accepts a sequence name in Doctrine DBAL 4; nuevo5 ignores the argument.'
            );
        }

        try {
            return parent::lastInsertId();
        } catch (DriverException $exception) {
            $native = $this->getNativeConnection();
            if (!$native instanceof PDO || $native->lastInsertId() !== '0') {
                throw $exception;
            }
            BridgeDeprecation::trigger(
                'dbal-lastinsertid-no-identity',
                'Connection::lastInsertId() throws an exception in Doctrine DBAL 4 when there is no identity value; nuevo5 returns "0".'
            );

            return '0';
        }
    }

    /**
     * Doctrine DBAL 4 only accepts strings; as with DBAL 3, other scalar values and null are quoted as strings (null as
     * an empty string) and the former second argument (parameter type) is ignored.
     */
    public function quote(mixed $value, mixed $type = null): string
    {
        if (!\is_string($value) || $type !== null) {
            BridgeDeprecation::trigger(
                'dbal-quote',
                'Connection::quote() only accepts a string in Doctrine DBAL 4 and no parameter type; nuevo5 converts the value. Pass a string, or better use a parameter.'
            );
        }

        return parent::quote(\is_scalar($value) || $value instanceof Stringable ? (string) $value : '');
    }

    /**
     * @deprecated use executeStatement() instead
     *
     * @param array<mixed> $params
     * @param array<mixed> $types
     */
    public function executeUpdate(string $sql, array $params = [], array $types = []): int|string
    {
        self::triggerRemovedMethod('executeUpdate', 'executeStatement');

        return $this->executeStatement($sql, $params, $types);
    }

    /**
     * @deprecated use executeStatement() instead
     */
    public function exec(string $sql): int|string
    {
        self::triggerRemovedMethod('exec', 'executeStatement');

        return $this->executeStatement($sql);
    }

    /**
     * @deprecated use executeQuery() instead
     */
    public function query(string $sql): Result
    {
        self::triggerRemovedMethod('query', 'executeQuery');

        return $this->executeQuery($sql);
    }

    /**
     * @deprecated use createSchemaManager() instead
     *
     * @return AbstractSchemaManager<AbstractPlatform>
     */
    public function getSchemaManager(): AbstractSchemaManager
    {
        self::triggerRemovedMethod('getSchemaManager', 'createSchemaManager');

        return $this->createSchemaManager();
    }

    /**
     * @deprecated use createExpressionBuilder() instead
     */
    public function getExpressionBuilder(): DbalExpressionBuilder
    {
        self::triggerRemovedMethod('getExpressionBuilder', 'createExpressionBuilder');

        return $this->createExpressionBuilder();
    }

    /**
     * @deprecated use getNativeConnection() instead
     */
    public function getWrappedConnection(): DriverConnection
    {
        self::triggerRemovedMethod('getWrappedConnection', 'getNativeConnection');

        return $this->connect();
    }

    /**
     * Nothing was saved: later transactions must not run callbacks of the lost one.
     */
    private function dropCallbacksWithoutTransaction(): void
    {
        if (!$this->isTransactionActive()) {
            $this->afterCommit = [];
        }
    }

    /**
     * @param array<mixed> $types
     *
     * @return array<mixed>
     */
    private static function normalizeTypes(array $types): array
    {
        return LegacyParameterTypes::normalizeAll(self::normalizeNames($types));
    }

    private static function triggerRemovedMethod(string $method, string $replacement): void
    {
        BridgeDeprecation::trigger(
            'dbal-connection-' . strtolower($method),
            'Connection::%s() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use Connection::%s() instead.',
            $method,
            $replacement
        );
    }

    /**
     * Removes a leading colon from string keys; positional parameters stay unchanged.
     *
     * @template T
     *
     * @param array<T> $values
     *
     * @return array<T>
     */
    private static function normalizeNames(array $values): array
    {
        $normalized = null;
        foreach ($values as $key => $value) {
            if (!\is_string($key) || !str_starts_with($key, ':')) {
                continue;
            }

            $normalized ??= $values;
            unset($normalized[$key]);
            $normalized[substr($key, 1)] = $value;
        }

        if ($normalized === null) {
            return $values;
        }

        BridgeDeprecation::trigger(
            'dbal-parameter-colon',
            'Parameter names with a leading colon are not supported by Doctrine DBAL 3 and 4; nuevo5 removes the colon. Pass the names without a colon, e.g. "id" instead of ":id".'
        );

        return $normalized;
    }
}
