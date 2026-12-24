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

use Nuevo5\PluginSdk\PluginApi;

/**
 * Changes the order and payment status of an order the way the backend does: through the model, with an entry in the
 * status history. The container gives plugins the service with the name of this interface.
 */
#[PluginApi]
interface OrderStatusWriter
{
    /**
     * Waits for other changes of the same order. A status the order already has is not set again: no history, no event,
     * no mail. Like flush(), it saves everything that is still open in the entity manager; unsaved changes of the same
     * order object are lost if there is something to change.
     *
     * @param string $plugin technical name of the plugin, the origin of the change for events and webhooks
     *
     * @throws UnknownOrderException       the order does not exist or was never completed (cancelled in the checkout)
     * @throws UnknownOrderStatusException a status does not exist or is of the other kind
     */
    public function change(string $plugin, int $orderId, OrderStatusUpdate $update): OrderStatusResult;
}
