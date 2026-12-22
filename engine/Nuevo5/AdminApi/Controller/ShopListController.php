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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shops for selection fields, open to every signed-in user (docs/admin-api/shops.md). Hosts, paths, theme and mail
 * addresses belong to the shop settings and are not part of the answer.
 */
final class ShopListController
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * The default shop first, then the main shops by position, name and id; language shops follow their main shop.
     *
     * @return array{data: list<array{id: int, name: string, default: bool, active: bool, mainId: int|null, fallbackId: int|null, locale: string, localeName: string, currency: string, categoryId: int|null, position: int}>}
     */
    #[AdminRoute(path: '/shops', methods: ['GET'], name: 'shops.list', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.name, s.`default`, s.active, s.main_id, s.fallback_id, s.category_id, s.position,
                    l.locale, l.language, l.territory, c.currency
             FROM s_core_shops s
             LEFT JOIN s_core_shops m ON m.id = s.main_id
             LEFT JOIN s_core_locales l ON l.id = s.locale_id
             LEFT JOIN s_core_currencies c ON c.id = s.currency_id
             ORDER BY COALESCE(m.`default`, s.`default`) DESC, COALESCE(m.position, s.position), COALESCE(m.name, s.name),
                      COALESCE(m.id, s.id), m.id IS NOT NULL, s.position, s.name, s.id'
        );

        return ['data' => array_map(static function (array $row): array {
            $territory = trim((string) $row['territory']);

            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'default' => (int) $row['default'] === 1,
                'active' => (int) $row['active'] === 1,
                'mainId' => $row['main_id'] !== null ? (int) $row['main_id'] : null,
                'fallbackId' => $row['fallback_id'] !== null ? (int) $row['fallback_id'] : null,
                'locale' => (string) $row['locale'],
                'localeName' => $row['language'] . ($territory !== '' ? ' (' . $territory . ')' : ''),
                'currency' => (string) $row['currency'],
                'categoryId' => $row['category_id'] !== null ? (int) $row['category_id'] : null,
                'position' => (int) $row['position'],
            ];
        }, $rows)];
    }
}
