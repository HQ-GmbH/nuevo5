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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Math\Rounding;


/**
 * Visitors of the last three minutes and the signed-in customers among them with the value of their basket in the default
 * currency, as the widget "Besucher online" of the classic backend.
 */
final class OnlineTile implements DashboardTile
{
    private const MAX = 6;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'online';
    }

    public function rights(): array
    {
        return [['widgets', 'swag-visitors-customers-widget']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 60, visible: false);
    }

    /**
     * @return array{visitors: int, currency: string, customers: list<array{id: int, name: string, basket: float|null}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $visitors = (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT remoteaddr) FROM s_statistics_currentusers WHERE `time` > NOW() - INTERVAL 3 MINUTE');
        $customers = $this->connection->fetchAllAssociative(
            'SELECT u.id, u.firstname, u.lastname, a.company
             FROM (SELECT userID, MAX(`time`) AS seen FROM s_statistics_currentusers WHERE userID > 0 AND `time` > NOW() - INTERVAL 3 MINUTE GROUP BY userID ORDER BY seen DESC LIMIT ' . self::MAX . ') online
             INNER JOIN s_user u ON u.id = online.userID
             LEFT JOIN s_user_addresses a ON a.id = u.default_billing_address_id
             ORDER BY online.seen DESC, u.id'
        );
        $baskets = [];
        if ($customers !== []) {
            // Only baskets of the last day (index on the date), oldest session first, so that the current one counts
            foreach ($this->connection->fetchAllAssociative(
                'SELECT userID, SUM(quantity * price / IF(currencyFactor > 0, currencyFactor, 1)) AS amount FROM s_order_basket
                 WHERE datum > NOW() - INTERVAL 1 DAY AND userID IN (?) GROUP BY userID, sessionID ORDER BY MAX(id)',
                [array_column($customers, 'id')],
                [ArrayParameterType::INTEGER]
            ) as $row) {
                $baskets[(int) $row['userID']] = Rounding::round((float) $row['amount'], 2);
            }
        }

        return [
            'visitors' => $visitors,
            'currency' => (string) $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1'),
            'customers' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => trim((string) $row['company']) !== '' ? trim((string) $row['company']) : trim($row['firstname'] . ' ' . $row['lastname']),
                'basket' => $baskets[(int) $row['id']] ?? null,
            ], $customers),
        ];
    }
}
