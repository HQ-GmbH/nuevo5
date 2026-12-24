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
use RuntimeException;

#[PluginApi(constructor: false)]
final class UnknownOrderStatusException extends RuntimeException
{
    /**
     * @param bool $payment whether a payment status was looked for
     */
    public function __construct(public readonly int $statusId, public readonly bool $payment)
    {
        parent::__construct(sprintf('There is no %s status with the id %d that can be set.', $payment ? 'payment' : 'order', $statusId));
    }
}
