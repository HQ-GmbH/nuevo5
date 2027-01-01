<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components;

/**
 * Tells classes of the shop from those of plugins. PHP names an anonymous class after its parent class or first
 * interface, so the name of one in a plugin begins with the namespace of the shop.
 */
final class ClassOrigin
{
    private const PLUGIN_FOLDER = '~/(?:custom/(?:plugins|project)|Plugins/(?:Local|Community)/(?:Backend|Core|Frontend))/([^/]+)/~';

    /**
     * Whether the class of an object belongs to a namespace, e.g. "Nuevo5\AdminApi". Never true for anonymous classes.
     */
    public static function isIn(object $object, string $namespace): bool
    {
        return str_starts_with($object::class, $namespace . '\\') && !self::isAnonymous($object::class);
    }

    public static function isAnonymous(string $class): bool
    {
        return str_contains($class, '@anonymous');
    }

    /**
     * Plugin whose folder has the file of an anonymous class, empty if it is not known. The name of the class ends with
     * the path of the file.
     */
    public static function pluginOfAnonymous(string $class): string
    {
        return preg_match(self::PLUGIN_FOLDER, $class, $match) === 1 ? $match[1] : '';
    }
}
