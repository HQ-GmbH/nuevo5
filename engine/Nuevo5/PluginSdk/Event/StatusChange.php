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

namespace Nuevo5\PluginSdk\Event;

use Nuevo5\PluginSdk\PluginApi;

/**
 * Change of the order status, the payment status or both. Null for a status that did not change. If a status changed
 * several times in one request, the first old and the last new one count.
 */
#[PluginApi]
final class StatusChange
{
    public function __construct(
        public readonly ?int $orderFrom = null,
        public readonly ?int $orderTo = null,
        public readonly ?int $paymentFrom = null,
        public readonly ?int $paymentTo = null,
    ) {
    }
}
