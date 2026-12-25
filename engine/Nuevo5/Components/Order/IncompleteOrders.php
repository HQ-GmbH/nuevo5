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

namespace Nuevo5\Components\Order;

use Doctrine\DBAL\Connection;

/**
 * Orders whose saving was aborted: no items or no billing address. Cancelled orders and orders that were never
 * completed are left out.
 */
final class IncompleteOrders
{
    public const NO_ITEMS = 'no_items';
    public const NO_ADDRESS = 'no_address';

    /**
     * Only the newest orders by primary key, both conditions use an index: fast with any number of orders.
     */
    public const SQL = "SELECT o.id AS entity_id,
            IF(NOT EXISTS (SELECT 1 FROM s_order_details d WHERE d.orderID = o.id), '" . self::NO_ITEMS . "', '" . self::NO_ADDRESS . "') AS reason
        FROM (SELECT id, `status` FROM s_order ORDER BY id DESC LIMIT 20000) o
        WHERE o.`status` NOT IN (-1, 4)
            AND (NOT EXISTS (SELECT 1 FROM s_order_details d WHERE d.orderID = o.id)
                OR NOT EXISTS (SELECT 1 FROM s_order_billingaddress b WHERE b.orderID = o.id))";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{id: int, number: string, transactionId: string, orderTime: string, reason: string}> newest first
     */
    public function find(int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT o.id, o.ordernumber, o.transactionID, o.ordertime, x.reason
             FROM (' . self::SQL . ') x JOIN s_order o ON o.id = x.entity_id ORDER BY o.id DESC LIMIT ' . $limit
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) $row['ordernumber'],
            'transactionId' => (string) $row['transactionID'],
            'orderTime' => (string) $row['ordertime'],
            'reason' => (string) $row['reason'],
        ], $rows);
    }
}
