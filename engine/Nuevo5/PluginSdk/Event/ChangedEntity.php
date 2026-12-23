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
 * Kinds of records whose changes are reported. A minor version of the SDK may add further ones: give every match over
 * this enum a default branch.
 */
#[PluginApi]
enum ChangedEntity: string
{
    case Order = 'order';
    case Customer = 'customer';
    case Article = 'article';
    case Variant = 'variant';
    case Manufacturer = 'manufacturer';
    /**
     * Basic settings and the configuration of plugins; the id is that of the setting, not of its value
     */
    case Setting = 'setting';
}
