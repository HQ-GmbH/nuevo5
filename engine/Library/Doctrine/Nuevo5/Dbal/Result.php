<?php

declare(strict_types=1);

/*
 * Based on doctrine/dbal 3.10.7 (src/Result.php, methods fetch() and fetchAll()), Copyright (c) Doctrine Project,
 * MIT license (see engine/Library/Doctrine/LICENSE).
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors) since 2026-12-13:
 * subclass of the result of Doctrine DBAL 4 that keeps the methods fetch() and fetchAll() removed in DBAL 4
 * (bridge, see docs/handbuch/STICHPUNKTE.md); the deprecation is reported for nuevo5.
 * The modifications are licensed under the MIT license as well.
 */

namespace Nuevo5\Doctrine\Dbal;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Result as DriverResult;
use Doctrine\DBAL\Result as DbalResult;
use LogicException;

use function func_num_args;
use Nuevo5\Components\BridgeDeprecation;

/**
 * Result of the core connection (Nuevo5\Components\Dbal\Connection), a Doctrine\DBAL\Result with the methods
 * fetch() and fetchAll() of Doctrine DBAL 3.
 */
class Result extends DbalResult
{
    /**
     * @var Closure(DbalResult): DriverResult|null
     */
    private static ?Closure $driverResultReader = null;

    /**
     * Wraps a result of Doctrine DBAL; the driver result is taken over, so all methods behave as in the original.
     */
    public static function fromResult(DbalResult $result, Connection $connection): self
    {
        if ($result instanceof self) {
            return $result;
        }

        self::$driverResultReader ??= Closure::bind(
            static fn (DbalResult $result): DriverResult => $result->result,
            null,
            DbalResult::class
        );

        return new self((self::$driverResultReader)($result), $connection);
    }

    /**
     * @deprecated use fetchNumeric(), fetchAssociative() or fetchOne() instead
     *
     * @param FetchMode::* $mode
     */
    public function fetch(int $mode = FetchMode::ASSOCIATIVE): mixed
    {
        self::triggerDeprecation('dbal-result-fetch', 'Result::fetch() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use fetchNumeric(), fetchAssociative() or fetchOne() instead.');

        if (func_num_args() > 1) {
            throw new LogicException('Only invocations with one argument are still supported by this legacy API.');
        }

        if ($mode === FetchMode::ASSOCIATIVE) {
            return $this->fetchAssociative();
        }

        if ($mode === FetchMode::NUMERIC) {
            return $this->fetchNumeric();
        }

        if ($mode === FetchMode::COLUMN) {
            return $this->fetchOne();
        }

        throw new LogicException('Only fetch modes declared on Doctrine\DBAL\FetchMode are supported by legacy API.');
    }

    /**
     * @deprecated use fetchAllNumeric(), fetchAllAssociative() or fetchFirstColumn() instead
     *
     * @param FetchMode::* $mode
     *
     * @return list<mixed>
     */
    public function fetchAll(int $mode = FetchMode::ASSOCIATIVE): array
    {
        self::triggerDeprecation('dbal-result-fetchall', 'Result::fetchAll() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use fetchAllNumeric(), fetchAllAssociative() or fetchFirstColumn() instead.');

        if (func_num_args() > 1) {
            throw new LogicException('Only invocations with one argument are still supported by this legacy API.');
        }

        if ($mode === FetchMode::ASSOCIATIVE) {
            return $this->fetchAllAssociative();
        }

        if ($mode === FetchMode::NUMERIC) {
            return $this->fetchAllNumeric();
        }

        if ($mode === FetchMode::COLUMN) {
            return $this->fetchFirstColumn();
        }

        throw new LogicException('Only fetch modes declared on Doctrine\DBAL\FetchMode are supported by legacy API.');
    }

    private static function triggerDeprecation(string $bridge, string $message): void
    {
        BridgeDeprecation::trigger($bridge, '%s', $message);
    }
}
