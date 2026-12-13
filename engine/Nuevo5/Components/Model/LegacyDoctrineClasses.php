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

namespace Nuevo5\Components\Model;

use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Doctrine\Dbal\FetchMode;

/**
 * Bridge for plugins: class names of Doctrine ORM 2 and doctrine/common that Doctrine ORM 3 no longer ships.
 *
 * Names used in type declarations, instanceof and catch blocks are created as aliases of their replacement when the
 * core is loaded, because PHP does not autoload classes for these checks. Names used for static calls (ClassUtils) are
 * created on first use by an autoloader, which also reports a Doctrine deprecation (package nuevo5/nuevo5).
 * Only names whose replacement is compatible for these uses are listed; see docs/handbuch/STICHPUNKTE.md
 * ("Doctrine ORM 3 / DBAL 4: Änderungen für Plugins").
 */
final class LegacyDoctrineClasses
{
    /**
     * Old name => replacement, created when the core is loaded.
     */
    public const ALIASES = [
        // removed in ORM 3.0; the event arguments of ORM 3 extend the class of doctrine/persistence
        'Doctrine\ORM\Event\LifecycleEventArgs' => 'Doctrine\Persistence\Event\LifecycleEventArgs',
        // removed in ORM 3.0; was the parent class of ClassMetadata (constants are the same)
        'Doctrine\ORM\Mapping\ClassMetadataInfo' => 'Doctrine\ORM\Mapping\ClassMetadata',
        // removed in ORM 3.0; the proxies of ORM 3 (PHP 8.3) implement the interface of doctrine/persistence
        'Doctrine\ORM\Proxy\Proxy' => 'Doctrine\Persistence\Proxy',
        // class until ORM 2, interface since ORM 3.0 (catch blocks keep working)
        'Doctrine\ORM\ORMException' => 'Doctrine\ORM\Exception\ORMException',
    ];

    /**
     * Old name => replacement, created on first use.
     */
    public const LAZY_ALIASES = [
        // doctrine/common is no longer installed (ORM 3 does not need it)
        'Doctrine\Common\Util\ClassUtils' => ClassUtils::class,
        // removed in DBAL 4.0; fetch modes of the bridges Result::fetch() and fetchAll()
        'Doctrine\DBAL\FetchMode' => FetchMode::class,
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;
        foreach (self::ALIASES as $className => $replacement) {
            if (class_exists($className, false) || interface_exists($className, false)) {
                continue;
            }
            if (class_exists($replacement) || interface_exists($replacement)) {
                class_alias($replacement, $className);
            }
        }

        spl_autoload_register([self::class, 'load']);
    }

    /**
     * @internal autoloader callback
     */
    public static function load(string $className): void
    {
        if (!isset(self::LAZY_ALIASES[$className])) {
            return;
        }

        $replacement = self::LAZY_ALIASES[$className];

        BridgeDeprecation::trigger(
            'orm-alias-' . strtolower(str_replace('\\', '-', $className)),
            'The class %s no longer exists with Doctrine ORM 3 / DBAL 4, nuevo5 provides it as alias of %s. Please use %s.',
            $className,
            $replacement,
            $replacement
        );

        class_alias($replacement, $className);
    }
}
