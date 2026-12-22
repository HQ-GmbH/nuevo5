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

namespace Nuevo5\AdminApi\Dashboard\Tile;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Math\Rounding;


/**
 * The three newest orders, by the rules of the order list (GET /v1/orders): without orders that have no number or were
 * aborted, amounts in the currency of the order.
 */
final class LastOrdersTile implements DashboardTile
{
    private const MAX = 3;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'last';
    }

    public function rights(): array
    {
        return [['widgets', 'swag-last-orders-widget']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 30, wide: true);
    }

    /**
     * @return array{shops: int, orders: list<array{id: int, number: string, orderTime: string, customer: string, amount: float, currency: string, shop: string|null}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT o.id, o.ordernumber, o.ordertime, o.invoice_amount, o.currency, b.company, b.firstname, b.lastname, s.name AS shop
             FROM (
                 SELECT id, ordernumber, ordertime, invoice_amount, currency, subshopID FROM s_order
                 WHERE ordernumber IS NOT NULL AND status <> -1
                 ORDER BY ordertime DESC, id DESC LIMIT ' . self::MAX . '
             ) o
             LEFT JOIN s_order_billingaddress b ON b.orderID = o.id
             LEFT JOIN s_core_shops s ON s.id = o.subshopID
             ORDER BY o.ordertime DESC, o.id DESC'
        );

        return [
            'shops' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_shops'),
            'orders' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'number' => (string) $row['ordernumber'],
                'orderTime' => (string) $row['ordertime'],
                'customer' => trim((string) $row['company']) !== '' ? trim((string) $row['company']) : trim($row['firstname'] . ' ' . $row['lastname']),
                'amount' => Rounding::round((float) $row['invoice_amount'], 2),
                'currency' => (string) $row['currency'],
                'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            ], $rows),
        ];
    }
}
