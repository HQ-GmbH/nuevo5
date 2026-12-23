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

namespace Nuevo5\PluginSdk\Internal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Cancelled orders (status -1) are saved with every visit to the last step of the checkout. They are no orders for a
 * listener, so their changes are not reported.
 */
final class CancelledOrders
{
    public const STATUS = -1;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Removes changes of cancelled orders and of orders that are gone by now. A change of the status stays.
     */
    public function removeFrom(ChangeSet $changes): void
    {
        foreach (array_chunk($changes->ordersWithoutStatus(), 1000) as $ids) {
            $orders = $this->connection->fetchFirstColumn(
                'SELECT id FROM s_order WHERE id IN (?) AND status <> ?',
                [$ids, self::STATUS],
                [ArrayParameterType::INTEGER]
            );
            $changes->removeOrders(array_values(array_diff($ids, array_map(intval(...), $orders))));
        }
    }
}
