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

use Nuevo5\AdminApi\Dashboard\DashboardTile;
use Nuevo5\AdminApi\Dashboard\TileInfo;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\News\NewsProvider;


/**
 * News of the project from the same source as the widget "nuevo5 News" (setting "nuevo5NewsFetch", cached).
 */
final class NewsTile implements DashboardTile
{
    private const MAX = 5;

    public function __construct(private readonly NewsProvider $news)
    {
    }

    public function name(): string
    {
        return 'news';
    }

    public function rights(): array
    {
        return [['widgets', 'read']];
    }

    public function info(string $language): TileInfo
    {
        return new TileInfo(position: 90, visible: false);
    }

    /**
     * @return array{items: list<array{title: string, link: string, date: string|null}>}
     */
    public function load(AdminApiContext $context, string $language): array
    {
        return ['items' => array_map(static function (array $item): array {
            $time = $item['pubDate'] !== '' ? strtotime($item['pubDate']) : false;

            return ['title' => $item['title'], 'link' => $item['link'], 'date' => $time !== false ? date('Y-m-d', $time) : null];
        }, $this->news->getNews($language, self::MAX))];
    }
}
