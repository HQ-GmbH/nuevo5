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

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;

/**
 * Native return types of methods: of nuevo5 and its libraries (Resources/signatures.php) and of the plugin itself.
 */
final class Signatures
{
    /**
     * @var array<string, array<string, string>> "<parameters> <return type>" by lower-case class and method name
     */
    private array $methods = [];

    /**
     * @param array<string, array<string, string>> $methods "<parameters> <return type>" by class and method
     */
    public function __construct(array $methods, private readonly ClassIndex $index)
    {
        foreach ($methods as $class => $signatures) {
            $this->methods[strtolower($class)] = array_change_key_case($signatures);
        }
    }

    /**
     * Records the methods of a class of the plugin that have a native return type.
     */
    public function addClass(string $class, Stmt\ClassLike $node, TypeResolver $types): void
    {
        foreach ($node->getMethods() as $method) {
            if ($method->returnType !== null) {
                $this->methods[strtolower($class)][$method->name->toLowerString()] = \count($method->params) . ' ' . $this->typeText($method->returnType, $types);
            }
        }
    }

    /**
     * Native return type of a method, declared by the class itself or its nearest ancestor.
     *
     * @return array{owner: string, parameters: int, type: string}|null
     */
    public function returnType(string $class, string $method): ?array
    {
        return $this->find(array_merge([$class], $this->index->ancestors($class)), $method);
    }

    /**
     * Native return type that an overriding method of the class must keep.
     *
     * @return array{owner: string, parameters: int, type: string}|null
     */
    public function inheritedReturnType(string $class, string $method): ?array
    {
        return $this->find($this->index->ancestors($class), $method);
    }

    public function typeText(Node $type, TypeResolver $types): string
    {
        return match (true) {
            $type instanceof Node\NullableType => '?' . $this->typeText($type->type, $types),
            $type instanceof Node\UnionType => implode('|', array_map(fn (Node $part): string => $this->typeText($part, $types), $type->types)),
            $type instanceof Node\IntersectionType => implode('&', array_map(fn (Node $part): string => $this->typeText($part, $types), $type->types)),
            $type instanceof Name => $type->toLowerString() === 'static' ? 'static' : (string) $types->className($type),
            $type instanceof Node\Identifier => $type->toLowerString(),
            default => '',
        };
    }

    /**
     * @param list<string> $classes
     *
     * @return array{owner: string, parameters: int, type: string}|null
     */
    private function find(array $classes, string $method): ?array
    {
        foreach ($classes as $class) {
            $signature = $this->methods[strtolower($class)][strtolower($method)] ?? null;
            if ($signature !== null) {
                [$parameters, $type] = explode(' ', $signature, 2);

                return ['owner' => $class, 'parameters' => (int) $parameters, 'type' => $type];
            }
        }

        return null;
    }
}
