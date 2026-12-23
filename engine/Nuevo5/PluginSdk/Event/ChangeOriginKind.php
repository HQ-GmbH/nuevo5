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
 * Who made a change. A minor version of the SDK may add further ones.
 */
#[PluginApi]
enum ChangeOriginKind: string
{
    /**
     * A user of the backend, also in a background run it started
     */
    case User = 'user';
    /**
     * An access token of the Admin API
     */
    case Token = 'token';
    /**
     * A plugin, within {@see ChangeOrigin::run()} or in its change listener
     */
    case Plugin = 'plugin';
    /**
     * The storefront, for example a customer
     */
    case Shop = 'shop';
    /**
     * A command or a cron job without a user
     */
    case Console = 'console';
}
