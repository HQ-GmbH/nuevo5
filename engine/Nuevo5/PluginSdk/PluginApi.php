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

namespace Nuevo5\PluginSdk;

use Attribute;

/**
 * Marks a class, an interface or an enum as part of the plugin SDK: plugins may rely on its public and protected
 * members within one major version of the SDK ({@see SdkVersion}). Interfaces with this attribute get no new methods
 * within a major version. Classes without the attribute are internal and may change at any time. The names of the
 * service tags ({@see Tags}) are public as well.
 *
 * Members with "@internal" are not part of it. A change of the rest shows up in the snapshot plugin-sdk/api/php.json, see
 * plugin-sdk/api/README.md.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class PluginApi
{
    /**
     * @param bool $constructor false: only the shop creates objects of the class, the constructor may change at any time.
     *                          For classes whose constructor tests need; otherwise "@internal" at the constructor does it.
     */
    public function __construct(public readonly bool $constructor = true)
    {
    }
}
