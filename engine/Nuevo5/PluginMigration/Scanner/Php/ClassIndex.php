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

namespace Nuevo5\PluginMigration\Scanner\Php;

/**
 * Inheritance of the classes of a plugin (collected statically from its files) and of known classes of nuevo5 and
 * its libraries (Resources/types.php). No class is loaded.
 */
final class ClassIndex
{
    /**
     * @var array<string, list<string>> direct parents and interfaces by lower-case class name
     */
    private array $parents = [];

    /**
     * @var array<string, list<string>> cache of all ancestors by lower-case class name
     */
    private array $ancestors = [];

    /**
     * @var array<string, true> lower-case names of the classes, interfaces and traits of the plugin
     */
    private array $declared = [];

    /**
     * @var array<string, true> lower-case names of the Doctrine entities of the plugin without an inheritance type
     */
    private array $entities = [];

    /**
     * @var array<string, true> lower-case names of all methods the plugin declares
     */
    private array $methods = [];

    /**
     * @param array<string, list<string>> $knownParents parent classes and interfaces of known classes
     */
    public function __construct(array $knownParents = [])
    {
        foreach ($knownParents as $class => $parents) {
            $this->add($class, $parents);
        }
    }

    /**
     * @param list<string> $parents parent class and interfaces
     */
    public function add(string $class, array $parents): void
    {
        $key = strtolower(ltrim($class, '\\'));
        $this->parents[$key] = array_values(array_unique(array_merge(
            $this->parents[$key] ?? [],
            array_map(static fn (string $parent): string => ltrim($parent, '\\'), $parents)
        )));
        $this->ancestors = [];
    }

    /**
     * Records that the plugin declares the class, interface or trait itself.
     */
    public function declare(string $class): void
    {
        $this->declared[strtolower(ltrim($class, '\\'))] = true;
    }

    public function isDeclared(string $class): bool
    {
        return isset($this->declared[strtolower(ltrim($class, '\\'))]);
    }

    public function addEntity(string $class): void
    {
        $this->entities[strtolower($class)] = true;
    }

    /**
     * True for a Doctrine entity of the plugin that does not say how its subclasses are stored.
     */
    public function isEntity(string $class): bool
    {
        return isset($this->entities[strtolower(ltrim($class, '\\'))]);
    }

    public function addMethod(string $name): void
    {
        $this->methods[strtolower($name)] = true;
    }

    /**
     * @return array<string, true> lower-case names of all methods the plugin declares, in any class
     */
    public function methods(): array
    {
        return $this->methods;
    }

    /**
     * All parents and interfaces of a class, transitively, as written in the declarations.
     *
     * @return list<string>
     */
    public function ancestors(string $class): array
    {
        $key = strtolower(ltrim($class, '\\'));
        if (isset($this->ancestors[$key])) {
            return $this->ancestors[$key];
        }
        $this->ancestors[$key] = [];
        $result = [];
        foreach ($this->parents[$key] ?? [] as $parent) {
            $result[] = $parent;
            foreach ($this->ancestors($parent) as $ancestor) {
                $result[] = $ancestor;
            }
        }

        return $this->ancestors[$key] = array_values(array_unique($result));
    }

    /**
     * True if the class is one of the targets, inherits from one of them or from a class whose name starts with one
     * of the prefixes (comparison without case, like PHP class names).
     *
     * @param list<string> $targets
     * @param list<string> $prefixes
     */
    public function isA(string $class, array $targets, array $prefixes = []): bool
    {
        $candidates = array_merge([ltrim($class, '\\')], $this->ancestors($class));
        foreach ($candidates as $candidate) {
            foreach ($targets as $target) {
                if (strcasecmp($candidate, ltrim($target, '\\')) === 0) {
                    return true;
                }
            }
            foreach ($prefixes as $prefix) {
                if (stripos($candidate, ltrim($prefix, '\\')) === 0) {
                    return true;
                }
            }
        }

        return false;
    }
}
