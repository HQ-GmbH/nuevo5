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
 * Turnover, orders, new customers and visitors of today and yesterday, as the widget "Umsatz heute und gestern" of the
 * classic backend: gross amounts of all shops in the default currency, without cancelled orders (status 4) and aborted
 * ones (-1).
 */
final class SalesTile implements DashboardTile
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'sales';
    }

    public function rights(): array
    {
        return [['widgets', 'swag-sales-widget']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 20);
    }

    /**
     * @return array{currency: string, shops: int, today: array{turnover: float, orders: int, newCustomers: int, visitors: int}, yesterday: array{turnover: float, orders: int, newCustomers: int, visitors: int}}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        // Compared with the plain column, so that the index on the time of the order is used
        $orders = $this->connection->fetchAllAssociativeIndexed(
            'SELECT (ordertime >= CURDATE()) AS today, SUM(invoice_amount / NULLIF(currencyFactor, 0)) AS turnover, COUNT(*) AS orders
             FROM s_order
             WHERE ordertime >= CURDATE() - INTERVAL 1 DAY AND ordertime < CURDATE() + INTERVAL 1 DAY
               AND ordernumber IS NOT NULL AND status NOT IN (-1, 4)
             GROUP BY (ordertime >= CURDATE())'
        );
        $customers = $this->connection->fetchAllKeyValue(
            'SELECT (firstlogin >= CURDATE()) AS today, COUNT(*) FROM s_user
             WHERE firstlogin >= CURDATE() - INTERVAL 1 DAY AND firstlogin < CURDATE() + INTERVAL 1 DAY
             GROUP BY (firstlogin >= CURDATE())'
        );
        $visitors = $this->connection->fetchAllKeyValue(
            'SELECT (datum >= CURDATE()) AS today, SUM(uniquevisits) FROM s_statistics_visitors
             WHERE datum >= CURDATE() - INTERVAL 1 DAY AND datum < CURDATE() + INTERVAL 1 DAY
             GROUP BY (datum >= CURDATE())'
        );
        $day = static fn (int $today): array => [
            'turnover' => Rounding::round((float) ($orders[$today]['turnover'] ?? 0), 2),
            'orders' => (int) ($orders[$today]['orders'] ?? 0),
            'newCustomers' => (int) ($customers[$today] ?? 0),
            'visitors' => (int) ($visitors[$today] ?? 0),
        ];

        return [
            'currency' => (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1'),
            'shops' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_shops'),
            'today' => $day(1),
            'yesterday' => $day(0),
        ];
    }
}
