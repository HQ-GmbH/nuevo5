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
 * The stock right before and after the change, other changes at the same time are not mixed in.
 */
#[PluginApi(constructor: false)]
final class StockResult
{
    /**
     * @param bool $repeated the booking with this key was carried out before, this call changed nothing. $before and $after
     *                       are the stock at that time, not the current one
     */
    public function __construct(
        public readonly int $variantId,
        public readonly string $number,
        public readonly int $before,
        public readonly int $after,
        public readonly bool $repeated = false,
    ) {
    }
}
