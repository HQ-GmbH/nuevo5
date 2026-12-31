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

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * By how much {@see StockWriter} changes the stock.
 */
#[PluginApi]
final class StockChange
{
    /**
     * Visible ASCII characters without spaces
     */
    public const BOOKING_KEY_PATTERN = '/^[\x21-\x7e]{1,128}$/D';

    /**
     * @param int         $quantity   added to the stock, negative to reduce it; 0 only reads the stock
     * @param int|null    $minimum    the stock may not fall below this value; null: it may become negative, as with orders.
     *                                Does not matter when the stock is increased
     * @param string|null $bookingKey names this booking, for example with the id of the message of an external system. The
     *                                shop carries out a booking with the same key of the same plugin only once, for at
     *                                least 90 days ({@see StockResult::$repeated}). 1 to 128 visible ASCII characters
     *                                without spaces; null: every call counts
     *
     * @throws InvalidArgumentException if the key has another form
     */
    public function __construct(
        public readonly int $quantity,
        public readonly ?int $minimum = null,
        public readonly ?string $bookingKey = null,
    ) {
        if ($bookingKey !== null && preg_match(self::BOOKING_KEY_PATTERN, $bookingKey) !== 1) {
            throw new InvalidArgumentException('The booking key must have 1 to 128 visible ASCII characters without spaces.');
        }
    }
}
