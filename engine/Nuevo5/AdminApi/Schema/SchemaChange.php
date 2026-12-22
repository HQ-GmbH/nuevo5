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

namespace Nuevo5\AdminApi\Schema;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs a change of the database structure, one at a time.
 *
 * MySQL and MariaDB commit before and after every ALTER TABLE, so there is no transaction to roll back. Every step
 * therefore names the step that takes it back; if one fails, the finished ones are taken back in reverse order.
 */
final class SchemaChange
{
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

    /**
     * @param string                 $lock  changes with the same name wait for each other
     * @param (Closure(): void)|null $clear called before and after taking back, e.g. to forget loaded records
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly string $lock,
        private readonly ?Closure $clear = null,
    ) {
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function run(Closure $work): mixed
    {
        // Closing the browser must not stop the work between two steps
        ignore_user_abort(true);
        @set_time_limit(0);
        if (!ShopLock::acquire($this->connection, $this->lock, 5)) {
            throw self::busy();
        }
        $wait = (int) $this->connection->fetchOne('SELECT @@SESSION.lock_wait_timeout');
        $this->undo = [];
        try {
            $this->connection->executeStatement('SET SESSION lock_wait_timeout = ' . self::LOCK_WAIT);

            return $work();
        } catch (ProblemException $exception) {
            throw $this->takeBack() ? $exception : self::incomplete($exception);
        } catch (Throwable $exception) {
            $this->logger->error('Changing the structure of the database failed.', ['change' => $this->lock, 'exception' => $exception]);
            throw $this->takeBack() ? self::problem($exception) : self::incomplete($exception);
        } finally {
            $this->undo = [];
            $this->connection->executeStatement('SET SESSION lock_wait_timeout = ' . max(1, $wait));
            ShopLock::release($this->connection, $this->lock);
        }
    }

    /**
     * @param Closure(): void $step
     */
    public function undo(Closure $step): void
    {
        $this->undo[] = $step;
    }

    /**
     * From here on nothing can or must be taken back.
     */
    public function commit(): void
    {
        $this->undo = [];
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

    /**
     * The state between the old and the new structure must not look like "nothing was changed".
     */
    private static function incomplete(Throwable $exception): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The change failed and could not be taken back completely. Open the record again to see what differs; the reason is in the log of the shop.', 'about:blank', [], $exception, ['code' => 'undo_failed']);
    }

    /**
     * @return bool false if a step failed
     */
    private function takeBack(): bool
    {
        if ($this->undo === []) {
            return true;
        }
        $complete = true;
        $this->clear?->__invoke();
        foreach (array_reverse($this->undo) as $step) {
            try {
                $step();
            } catch (Throwable $exception) {
                $complete = false;
                $this->logger->critical('Taking back a change of the database failed.', ['change' => $this->lock, 'exception' => $exception]);
            }
        }
        $this->clear?->__invoke();

        return $complete;
    }
}
