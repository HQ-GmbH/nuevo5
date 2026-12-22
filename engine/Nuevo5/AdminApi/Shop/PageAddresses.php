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

namespace Nuevo5\AdminApi\Shop;

use Doctrine\DBAL\Connection;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Shop;

/**
 * Addresses of a page of the shop (shop page, form) in the active shops.
 */
final class PageAddresses
{
    public function __construct(private readonly Connection $connection, private readonly ModelManager $models)
    {
    }

    /**
     * @param string    $target technical address in s_core_rewrite_urls, e.g. "sViewport=custom&sCustom=4"
     * @param string    $path   path without SEO URL, e.g. "custom/index/sCustom/4"
     * @param list<int> $only   shops the page is limited to; none: every shop
     * @param string    $host   scheme and host of the backend, for shops without a host of their own
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    public function find(string $target, string $path, array $only, string $host): array
    {
        $paths = $this->connection->fetchAllKeyValue('SELECT subshopID, path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 ORDER BY id', [$target]);
        $repository = $this->models->getRepository(Shop::class);
        $addresses = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, position, id') as $shopId) {
            $shop = $only === [] || \in_array((int) $shopId, $only, true) ? $repository->getActiveById((int) $shopId) : null;
            if ($shop === null) {
                continue;
            }
            $ownHost = (string) $shop->getHost();
            $base = ($ownHost !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $ownHost : $host)
                . rtrim((string) $shop->getBaseUrl(), '/');
            $seo = $paths[$shopId] ?? null;
            $addresses[] = [
                'shopId' => (int) $shopId,
                'shop' => (string) $shop->getName(),
                'url' => $base . '/' . ($seo !== null ? ltrim((string) $seo, '/') : $path),
                'seo' => $seo !== null,
            ];
        }

        return $addresses;
    }
}
