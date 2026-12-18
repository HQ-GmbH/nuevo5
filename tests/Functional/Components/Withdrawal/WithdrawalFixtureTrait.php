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

namespace Shopware\Tests\Functional\Components\Withdrawal;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;

/**
 * Orders and positions for the tests of the withdrawal function (R1): copies of the first order of the demo data.
 */
trait WithdrawalFixtureTrait
{
    private function createOrder(Connection $connection, string $number, int $customerId, int $status = 0): int
    {
        $order = $connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL ORDER BY id LIMIT 1');
        Assert::assertIsArray($order);
        unset($order['id']);
        $id = $this->insertWithdrawalRow($connection, 's_order', array_merge($order, [
            'ordernumber' => $number,
            'userID' => $customerId,
            'status' => $status,
            'internalcomment' => '',
        ]));
        $position = $connection->fetchAssociative('SELECT * FROM s_order_details ORDER BY id LIMIT 1');
        Assert::assertIsArray($position);
        unset($position['id']);
        foreach ([['N5W-A', 'Becher', 2], ['N5W-B', 'Teller', 1]] as [$article, $name, $quantity]) {
            $this->insertWithdrawalRow($connection, 's_order_details', array_merge($position, [
                'orderID' => $id,
                'ordernumber' => $number,
                'articleordernumber' => $article,
                'name' => $name,
                'quantity' => $quantity,
                'modus' => 0,
            ]));
        }

        return $id;
    }

    /**
     * @return list<int>
     */
    private function positionIds(Connection $connection, int $orderId): array
    {
        return array_map('intval', $connection->fetchFirstColumn('SELECT id FROM s_order_details WHERE orderID = ? ORDER BY id', [$orderId]));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertWithdrawalRow(Connection $connection, string $table, array $row): int
    {
        $columns = array_map(static fn (string $column): string => $connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $connection->executeStatement(
            'INSERT INTO ' . $connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $connection->lastInsertId();
    }
}
