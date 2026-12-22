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
use Nuevo5\AdminApi\Dashboard\Task\ReviewsTask;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;


/**
 * Reviews that wait for approval, oldest first, as the widget of the classic backend.
 */
final class ReviewsTile implements DashboardTile
{
    private const MAX = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'reviews';
    }

    public function rights(): array
    {
        return [['widgets', 'swag-rating-widget'], ['vote', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 70, visible: false);
    }

    /**
     * @return array{total: int, reviews: list<array{id: int, article: string, headline: string, author: string, points: float, date: string}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.id, v.headline, v.name, v.points, v.datum, a.name AS article
             FROM s_articles_vote v INNER JOIN s_articles a ON a.id = v.articleID
             WHERE v.active = 0 ORDER BY v.datum, v.id LIMIT ' . self::MAX
        );

        return [
            'total' => ReviewsTask::count($this->connection),
            'reviews' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'article' => (string) $row['article'],
                'headline' => (string) $row['headline'],
                'author' => (string) $row['name'],
                'points' => (float) $row['points'],
                'date' => (string) $row['datum'],
            ], $rows),
        ];
    }
}
