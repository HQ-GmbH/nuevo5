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

/**
 * Classes of the services of plugins with a tag of the SDK, by service id. Filled by {@see PluginServiceClassPass} when
 * the container is built, so that the plugin of a service is known before the service is created and its class loaded.
 */
final class ServiceClasses
{
    private const CORE = ['Nuevo5', 'Shopware'];

    /**
     * @param array<string, string> $classes services of the core are not listed; empty if the class is not known
     */
    public function __construct(private readonly array $classes)
    {
    }

    /**
     * Name of the plugin a service belongs to: first part of its class name, empty if the class is not known. Null for
     * services of the core.
     */
    public function plugin(string $serviceId): ?string
    {
        return isset($this->classes[$serviceId]) ? self::pluginOf($this->classes[$serviceId]) : null;
    }

    /**
     * First part of a class name, null for classes of the core.
     */
    public static function pluginOf(string $class): ?string
    {
        $namespace = explode('\\', ltrim($class, '\\'))[0];

        return \in_array($namespace, self::CORE, true) ? null : $namespace;
    }
}
