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
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;

/**
 * What the declaration of a class says about Doctrine and about its properties. Runs after the name resolver, on class
 * nodes whose children may not be resolved yet.
 */
final class ClassFacts
{
    /**
     * True for a Doctrine entity (annotation or attribute).
     */
    public static function isEntity(Stmt\Class_ $class): bool
    {
        return self::hasMapping($class, 'Entity');
    }

    /**
     * True if the class says how its subclasses are stored.
     */
    public static function hasInheritanceType(Stmt\Class_ $class): bool
    {
        return self::hasMapping($class, 'InheritanceType');
    }

    /**
     * Names of the undeclared properties that the class writes: "$this->name = …". Only for classes without parent, traits
     * and __set(), because these may declare or handle the property; a readonly class cannot allow such properties.
     *
     * @return list<string>
     */
    public static function undeclaredProperties(Stmt\Class_ $class): array
    {
        if ($class->name === null || $class->isReadonly() || $class->extends !== null || $class->getTraitUses() !== [] || $class->getMethod('__set') !== null) {
            return [];
        }
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($attribute->name->getLast() === 'AllowDynamicProperties') {
                    return [];
                }
            }
        }
        $declared = [];
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                $declared[$item->name->toString()] = true;
            }
        }
        $names = [];
        foreach ($class->getMethods() as $method) {
            foreach ($method->params as $param) {
                if ($param->flags !== 0 && $param->var instanceof Expr\Variable && \is_string($param->var->name)) {
                    $declared[$param->var->name] = true;
                }
            }
            if ($method->isStatic()) {
                continue;
            }
            foreach ((new NodeFinder())->find($method->stmts ?? [], static fn (Node $node): bool => $node instanceof Stmt\ClassLike || $node instanceof Expr\Assign || $node instanceof Expr\AssignRef || $node instanceof Expr\AssignOp) as $node) {
                if ($node instanceof Stmt\ClassLike) {
                    // $this of an anonymous class
                    return [];
                }
                $target = $node instanceof Expr\Assign || $node instanceof Expr\AssignRef || $node instanceof Expr\AssignOp ? $node->var : null;
                while ($target instanceof Expr\ArrayDimFetch) {
                    $target = $target->var;
                }
                if ($target instanceof Expr\PropertyFetch && $target->var instanceof Expr\Variable && $target->var->name === 'this' && $target->name instanceof Identifier) {
                    $names[$target->name->toString()] = true;
                }
            }
        }

        return array_map('strval', array_keys(array_diff_key($names, $declared)));
    }

    private static function hasMapping(Stmt\Class_ $class, string $name): bool
    {
        if (preg_match('/^[ \t]*(?:\/\*\*|\*)?[ \t]*@(?:ORM\\\\|\\\\?Doctrine\\\\ORM\\\\Mapping\\\\)?' . $name . '\b/m', (string) $class->getDocComment()?->getText()) === 1) {
            return true;
        }
        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                if ($attribute->name instanceof Name && preg_match('/^(?:ORM|Doctrine\\\\ORM\\\\Mapping)\\\\' . $name . '$/', ltrim($attribute->name->toString(), '\\')) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
