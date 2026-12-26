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

namespace Nuevo5\AdminApi\Migration;

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\PageRequests;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;

/**
 * Opens the home page of every active shop from the server and looks whether its theme is compiled.
 */
class ShopPages
{
    private const MAX_SHOPS = 20;
    private const SECONDS = 45;

    public function __construct(
        private readonly MaintenanceShops $shops,
        private readonly PageRequests $requests,
        private readonly ThemeWarmUp $themes,
    ) {
    }

    /**
     * @return list<array{id: int, name: string, url: string, problem: string|null, theme: bool|null}> problem: reason of PageRequests or "not_checked"; theme: null for a language shop, it uses the theme of its main shop
     */
    public function check(): array
    {
        $end = microtime(true) + self::SECONDS;
        $hosts = $this->shops->hosts();
        $result = [];
        foreach (\array_slice($this->shops->ids(), 0, self::MAX_SHOPS) as $id) {
            $shop = $this->shops->get($id);
            if ($shop === null) {
                continue;
            }
            $url = MaintenanceShops::homePage($shop);
            $isLanguageShop = $shop->getMain() !== null;
            $problem = null;
            if (microtime(true) > $end) {
                $problem = 'not_checked';
            } else {
                try {
                    $this->requests->check($url, $hosts, $isLanguageShop ? $id : null);
                } catch (ProblemException $exception) {
                    $problem = (string) ($exception->toArray()['code'] ?? 'shop_error');
                }
            }
            // Afterwards: the first visit compiles the theme
            $result[] = ['id' => $id, 'name' => (string) $shop->getName(), 'url' => $url, 'problem' => $problem, 'theme' => $isLanguageShop ? null : $this->themes->isCompiled($id)];
        }

        return $result;
    }
}
