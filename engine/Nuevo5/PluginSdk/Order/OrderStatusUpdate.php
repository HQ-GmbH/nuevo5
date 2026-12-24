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

namespace Nuevo5\PluginSdk\Order;

use InvalidArgumentException;
use Nuevo5\PluginSdk\PluginApi;

/**
 * What {@see OrderStatusWriter} changes; everything that is left out stays as it is.
 */
#[PluginApi]
final class OrderStatusUpdate
{
    /**
     * @param string      $comment      for the entry in the status history, not saved without a change of a status
     * @param string|null $trackingCode tracking number of the order; it is also saved if the status stays the same
     * @param bool        $sendMail     send the status mail if a status changes and the shop has a template for it; for the
     *                                  order status if that changes, else for the payment status
     */
    public function __construct(
        public readonly ?int $orderStatusId = null,
        public readonly ?int $paymentStatusId = null,
        public readonly string $comment = '',
        public readonly ?string $trackingCode = null,
        public readonly bool $sendMail = false,
    ) {
        if (\strlen($comment) > 65535) {
            throw new InvalidArgumentException('The comment may have at most 65535 bytes.');
        }
        if ($trackingCode !== null && (mb_strlen($trackingCode) > 255 || preg_match('/[\r\n]/', $trackingCode) === 1)) {
            throw new InvalidArgumentException('The tracking code has to be a single line with at most 255 characters.');
        }
    }
}
