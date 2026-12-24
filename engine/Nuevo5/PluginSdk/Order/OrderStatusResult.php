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

use Nuevo5\PluginSdk\Event\StatusChange;
use Nuevo5\PluginSdk\PluginApi;

/**
 * What {@see OrderStatusWriter} has done.
 */
#[PluginApi(constructor: false)]
final class OrderStatusResult
{
    /**
     * @param int               $orderStatusId   of the order now, changed or not
     * @param int               $paymentStatusId of the order now, changed or not
     * @param StatusChange|null $status          old and new ids, null if no status changed
     */
    public function __construct(
        public readonly int $orderId,
        public readonly int $orderStatusId,
        public readonly int $paymentStatusId,
        public readonly ?StatusChange $status = null,
        public readonly bool $trackingCodeChanged = false,
        public readonly StatusMail $mail = StatusMail::None,
    ) {
    }

    public function changed(): bool
    {
        return $this->status !== null || $this->trackingCodeChanged;
    }
}
