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

namespace Nuevo5\PluginSdk\Internal;

use LogicException;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;

/**
 * Names in a register all plugins share, e.g. of tiles, begin with the prefix of the plugin. Without a manifest that is
 * only advice, because older plugins do not know the rule.
 */
final class PluginNames
{
    /**
     * @param object $service the service that brings the name
     */
    public static function assertOwn(ExtensionRegistry $extensions, object $service, string $name): void
    {
        $plugin = ServiceClasses::pluginOf($service::class);
        $prefix = $plugin !== null ? $extensions->manifest($plugin)?->prefix : null;
        if ($prefix !== null && $name !== $prefix && !str_starts_with($name, $prefix . '-')) {
            throw new LogicException(\sprintf('The name "%s" must begin with the prefix "%s" of the plugin.', $name, $prefix));
        }
    }
}
