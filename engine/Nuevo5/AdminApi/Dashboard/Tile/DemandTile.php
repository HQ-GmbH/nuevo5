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

/**
 * Sold-out articles most people wait for (docs/backend/stock-notifications.md). Numbers only, never who waits.
 */
final class DemandTile implements DashboardTile
{
    private const MAX = 5;

    /**
     * Same conditions as the state "waiting" of NotificationReader: with stock the mails would go out. Counting uses the
     * index of migration 3370 only.
     */
    private const SQL = <<<'SQL'
SELECT n.ordernumber, n.waiting, d.additionaltext, a.id, a.name
FROM (SELECT ordernumber, COUNT(*) AS waiting FROM s_articles_notification WHERE send = 0 GROUP BY ordernumber) n
INNER JOIN s_articles_details d ON d.ordernumber = n.ordernumber AND d.active = 1 AND (d.instock <= 0 OR d.minpurchase > d.instock)
INNER JOIN s_articles a ON a.id = d.articleID AND a.active = 1 AND a.notification = 1
ORDER BY n.waiting DESC, n.ordernumber
LIMIT
SQL;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'demand';
    }

    public function rights(): array
    {
        return [['notification', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 75, visible: false);
    }

    /**
     * @return array{articles: list<array{articleId: int, articleNumber: string, article: string, variant: string|null, waiting: int}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        return [
            'articles' => array_map(static fn (array $row): array => [
                'articleId' => (int) $row['id'],
                'articleNumber' => (string) $row['ordernumber'],
                'article' => (string) $row['name'],
                'variant' => trim((string) $row['additionaltext']) !== '' ? (string) $row['additionaltext'] : null,
                'waiting' => (int) $row['waiting'],
            ], $this->connection->fetchAllAssociative(self::SQL . ' ' . self::MAX)),
        ];
    }
}
