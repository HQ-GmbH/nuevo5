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
use RuntimeException;

/**
 * The key belongs to a booking of another variant or quantity. Nothing was changed: either the key is not unique or the
 * booking was changed afterwards.
 */
#[PluginApi(constructor: false)]
final class BookingKeyConflictException extends RuntimeException
{
    /**
     * @param int $variantId variant of the booking that was carried out with this key
     * @param int $quantity  quantity of that booking
     */
    public function __construct(
        public readonly string $bookingKey,
        public readonly int $variantId,
        public readonly int $quantity,
    ) {
        parent::__construct(sprintf('The booking key "%s" was used for another booking: variant %d, quantity %d.', $bookingKey, $variantId, $quantity));
    }
}
