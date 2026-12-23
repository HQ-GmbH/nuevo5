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

/**
 * Version of the plugin SDK, independent of the version of the shop. A new minor version only adds something, a new
 * major version removes or changes something.
 *
 * Plugins name the version they need in Resources/admin/extension.json: "1.2" means major version 1, at least 1.2;
 * ["1.2", "2.0"] names several major versions the plugin was tested with.
 */
#[PluginApi]
final class SdkVersion
{
    public const MAJOR = 1;
    public const MINOR = 0;

    public static function current(): string
    {
        return self::MAJOR . '.' . self::MINOR;
    }
}
