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

use Doctrine\DBAL\Exception as DatabaseException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Changes the stock of a variant by a quantity, so that nobody overwrites an order that comes in at the same time. The
 * container gives plugins the service with the name of this interface.
 *
 * Past the models: a loaded variant object keeps the former stock.
 */
#[PluginApi]
interface StockWriter
{
    /**
     * @param string $plugin technical name of the plugin, the origin of the change for events and webhooks
     *
     * @throws UnknownVariantException
     * @throws StockLimitException         nothing was changed; the booking key can be used again
     * @throws BookingKeyConflictException nothing was changed
     * @throws DatabaseException           nothing was changed, for example because another booking of the variant takes too
     *                                     long
     */
    public function changeById(string $plugin, int $variantId, StockChange $change): StockResult;

    /**
     * @param string $plugin technical name of the plugin, the origin of the change for events and webhooks
     * @param string $number order number of the variant
     *
     * @throws UnknownVariantException
     * @throws StockLimitException         nothing was changed; the booking key can be used again
     * @throws BookingKeyConflictException nothing was changed
     * @throws DatabaseException           nothing was changed, for example because another booking of the variant takes too
     *                                     long
     */
    public function changeByNumber(string $plugin, string $number, StockChange $change): StockResult;
}
