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

use Nuevo5\Components\ClassOrigin;

/**
 * Classes of the services of plugins with a tag of the SDK, by service id. Filled by {@see PluginServiceClassPass} when
 * the container is built, so that the plugin of a service is known before the service is created and its class loaded.
 */
final class ServiceClasses
{
    private const CORE = ['Nuevo5', 'Shopware'];

    /**
     * @param array<string, string> $classes     services of the core are not listed; empty if the class is not known
     * @param array<string, int>    $leftOut     number of services {@see OutdatedPluginPass} has taken away, by plugin
     * @param array<string, string> $recordTypes attribute "record-type" of the tags of usage providers, by service id
     * @param array<string, string> $withdrawn   plugin of the usage providers OutdatedPluginPass has taken away, by service id
     */
    public function __construct(
        private readonly array $classes,
        private readonly array $leftOut = [],
        private readonly array $recordTypes = [],
        private readonly array $withdrawn = [],
    ) {
    }

    /**
     * Class of a service of a plugin, null if it is not known.
     */
    public function className(string $serviceId): ?string
    {
        return ($this->classes[$serviceId] ?? '') !== '' ? $this->classes[$serviceId] : null;
    }

    /**
     * Type of record a usage provider belongs to, as its tag names it. Null if it does not.
     */
    public function recordType(string $serviceId): ?string
    {
        return $this->recordTypes[$serviceId] ?? null;
    }

    /**
     * Usage providers the shop does not use because the SDK version of their plugin does not fit.
     *
     * @return array<string, string> plugin by service id
     */
    public function withdrawnUsageProviders(): array
    {
        return $this->withdrawn;
    }

    /**
     * Number of services the shop does not use because the SDK version of the plugin does not fit.
     */
    public function leftOut(string $plugin): int
    {
        return $this->leftOut[$plugin] ?? 0;
    }

    /**
     * Number of services of a plugin the shop knows.
     */
    public function count(string $plugin): int
    {
        return \count(array_filter(array_unique($this->classes), static fn (string $class): bool => self::pluginOf($class) === $plugin));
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
     * First part of a class name, null for classes of the core. Anonymous classes count as those of a plugin, its name is
     * empty if the file is in no folder of a plugin.
     */
    public static function pluginOf(string $class): ?string
    {
        $namespace = explode('\\', ltrim($class, '\\'))[0];
        $isCore = \in_array($namespace, self::CORE, true);
        if (!ClassOrigin::isAnonymous($class)) {
            return $isCore ? null : $namespace;
        }
        $folder = ClassOrigin::pluginOfAnonymous($class);

        // Without a namespace it is the name of an interface of PHP
        return $folder !== '' || $isCore || ClassOrigin::isAnonymous($namespace) ? $folder : $namespace;
    }
}
