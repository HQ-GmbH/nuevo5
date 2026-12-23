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

namespace Shopware\Tests\Functional\PluginSdk;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Internal\CancelledOrders;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use PHPUnit\Framework\Attributes\After;
use Shopware\Tests\Unit\PluginSdk\ChangeWorld;

/**
 * Behaves as if the shop had a plugin with a change listener. Tests run in a transaction that is never committed;
 * {@see self::changes()} answers what a listener would hear of after its commit.
 */
trait ChangeListenerTrait
{
    #[After]
    protected function stopListening(): void
    {
        $this->reach(false);
        $this->shopConnection()->observeTransactions(null);
    }

    /**
     * Notes the changes from now on.
     */
    private function listen(): void
    {
        $this->reach(true);
        $this->shopConnection()->observeTransactions(Shopware()->Container()->get(ChangeCollector::class));
    }

    /**
     * Changes since the last call.
     *
     * @return list<EntityChange>
     */
    private function changes(): array
    {
        $collector = Shopware()->Container()->get(ChangeCollector::class);
        $collector->transactionCommitting(1);
        $collector->transactionCommitted();
        $set = $collector->take();
        if ($set === null) {
            return [];
        }
        (new CancelledOrders($this->shopConnection()))->removeFrom($set);

        return $set->changes(new DateTimeImmutable());
    }

    /**
     * Changes since the last call as text ({@see ChangeWorld::line()}), sorted.
     *
     * @return list<string>
     */
    private function heard(): array
    {
        $lines = array_map(ChangeWorld::line(...), $this->changes());
        sort($lines);

        return $lines;
    }

    private function shopConnection(): NuevoConnection
    {
        $connection = Shopware()->Container()->get(Connection::class);
        static::assertInstanceOf(NuevoConnection::class, $connection);

        return $connection;
    }

    /**
     * Whether somebody listens is decided when the service is created, long before the test.
     */
    private function reach(bool $active): void
    {
        $collector = Shopware()->Container()->get(ChangeCollector::class);
        Closure::bind(static function () use ($collector, $active): void {
            $collector->active = $active;
            $collector->observing = $active;
            $collector->levels = [];
            $collector->level = 0;
            $collector->accepted = null;
            $collector->next = null;
        }, null, ChangeCollector::class)();
    }
}
