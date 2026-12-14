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

namespace Nuevo5\Components\Filesystem;

/**
 * Bridge for plugins: class names of Flysystem 1 that Flysystem 3 no longer has, created as aliases when the core is
 * loaded (type declarations and catch blocks do not trigger the autoloader, so these aliases cannot report a
 * deprecation). Only names whose replacement works for these uses are listed; see docs/handbuch/STICHPUNKTE.md,
 * "Flysystem 3: Änderungen für Plugins".
 */
final class LegacyFlysystemClasses
{
    /**
     * Old name => replacement.
     */
    public const ALIASES = [
        // type of shopware.filesystem.public/.private and of the media filesystem
        'League\Flysystem\FilesystemInterface' => 'League\Flysystem\FilesystemOperator',
        // exceptions of Flysystem 1, caught as the interface implemented by all exceptions of Flysystem 3
        'League\Flysystem\Exception' => 'League\Flysystem\FilesystemException',
        'League\Flysystem\FileNotFoundException' => 'League\Flysystem\FilesystemException',
        'League\Flysystem\FileExistsException' => 'League\Flysystem\FilesystemException',
        'League\Flysystem\RootViolationException' => 'League\Flysystem\FilesystemException',
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        foreach (self::ALIASES as $className => $replacement) {
            if (self::isDeclared($className)) {
                continue;
            }
            if (interface_exists($replacement)) {
                class_alias($replacement, $className);
            }
        }
    }

    /**
     * Whether a class or interface with this name is already loaded (e.g. from a copy of Flysystem 1 in a plugin).
     */
    private static function isDeclared(string $name): bool
    {
        return class_exists($name, false) || interface_exists($name, false);
    }
}
