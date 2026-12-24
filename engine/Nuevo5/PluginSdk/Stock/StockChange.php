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

namespace Nuevo5\PluginSdk\Stock;

use Nuevo5\PluginSdk\PluginApi;

/**
 * By how much {@see StockWriter} changes the stock.
 */
#[PluginApi]
final class StockChange
{
    /**
     * @param int      $quantity added to the stock, negative to reduce it; 0 only reads the stock
     * @param int|null $minimum  the stock may not fall below this value; null: it may become negative, as with orders.
     *                           Does not matter when the stock is increased
     */
    public function __construct(
        public readonly int $quantity,
        public readonly ?int $minimum = null,
    ) {
    }
}
