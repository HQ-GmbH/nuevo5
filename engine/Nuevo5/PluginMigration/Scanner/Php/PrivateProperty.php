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

use Closure;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use ReflectionFunction;

/**
 * Collects every value that the code of a class gives to one of its private properties without a type. Only the class
 * itself can write such a property, on $this or on a copy of itself ("$new->size = 1;").
 */
final class PrivateProperty
{
    /**
     * @return array{values: list<Expr>, types: list<Node>, uninitialized: bool}|null values and types of the parameters that
     *                                                                                are stored; null if a value cannot be seen
     *                                                                                in the code
     */
    public static function writes(Stmt\ClassLike $class, string $name): ?array
    {
        $default = false;
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                if ($item->name->toString() === $name) {
                    if (!$property->isPrivate() || $property->isStatic() || $property->type !== null) {
                        return null;
                    }
                    $default = $item->default;
                }
            }
        }
        if ($default === false || $class->getTraitUses() !== []) {
            return null;
        }

        $values = $default === null ? [] : [$default];
        $types = [];
        $isInitialized = $default !== null;
        foreach ($class->getMethods() as $method) {
            foreach ((new NodeFinder())->find($method->stmts ?? [], static fn (Node $node): bool => self::touches($node, $name)) as $node) {
                if ($node instanceof Expr\Assign && $node->var instanceof Expr\ArrayDimFetch && self::isProperty(self::root($node->var), $name)) {
                    // "$this->list[$key] = …" leaves an array an array; the types of the other values decide
                    $values[] = new Expr\Array_();
                    continue;
                }
                $type = $node instanceof Expr\Assign && $node->expr instanceof Expr\Variable ? self::parameter($method, $node->expr) : null;
                if (!$node instanceof Expr\Assign || !self::isProperty($node->var, $name) || ($type === null && !self::isSimple($node->expr))) {
                    return null;
                }
                if ($type !== null) {
                    $types[] = $type;
                } else {
                    $values[] = $node->expr;
                }
            }
            if ($method->name->toLowerString() === '__construct') {
                foreach ($method->stmts ?? [] as $statement) {
                    $isInitialized = $isInitialized || ($statement instanceof Stmt\Expression && $statement->expr instanceof Expr\Assign && self::isProperty($statement->expr->var, $name));
                }
            }
        }

        return ['values' => $values, 'types' => $types, 'uninitialized' => !$isInitialized];
    }

    /**
     * True if the node writes the property or could write it (reference, argument by reference).
     */
    private static function touches(Node $node, string $name): bool
    {
        $contains = static fn (?Node $part): bool => $part !== null && (new NodeFinder())->findFirst([$part], static fn (Node $child): bool => self::isProperty($child, $name)) !== null;

        return match (true) {
            $node instanceof Expr\Assign => self::isProperty(self::root($node->var), $name) || (($node->var instanceof Expr\List_ || $node->var instanceof Expr\Array_) && $contains($node->var)),
            $node instanceof Expr\AssignOp, $node instanceof Expr\PreInc, $node instanceof Expr\PreDec, $node instanceof Expr\PostInc, $node instanceof Expr\PostDec => self::isProperty(self::root($node->var), $name),
            $node instanceof Expr\AssignRef => $contains($node->var) || $contains($node->expr),
            $node instanceof Node\ArrayItem => $node->byRef && $contains($node->value),
            $node instanceof Stmt\Foreach_ => $contains($node->valueVar) || $contains($node->keyVar) || ($node->byRef && $contains($node->expr)),
            $node instanceof Stmt\Unset_ => array_filter($node->vars, $contains) !== [],
            $node instanceof Expr\CallLike => self::mayTakeReference($node, static fn (Node $value): bool => self::isProperty($value, $name)),
            default => false,
        };
    }

    /**
     * @param Closure(Node): bool $isTarget
     */
    private static function mayTakeReference(Expr\CallLike $call, Closure $isTarget): bool
    {
        foreach ($call->isFirstClassCallable() ? [] : $call->getArgs() as $index => $arg) {
            if (!$isTarget(self::root($arg->value))) {
                continue;
            }
            if (!$call instanceof Expr\FuncCall || !$call->name instanceof Name || \count($call->name->getParts()) !== 1 || !\function_exists($call->name->getLast())) {
                return true;
            }
            $function = new ReflectionFunction($call->name->getLast());
            $parameters = $function->getParameters();
            $parameter = $parameters[$index] ?? end($parameters);
            if (!$function->isInternal() || $parameter === false || $parameter->isPassedByReference()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Values that need no knowledge about other variables of the method.
     */
    private static function isSimple(Expr $value): bool
    {
        return $value instanceof Scalar || $value instanceof Expr\ConstFetch || $value instanceof Expr\Cast || $value instanceof Expr\Array_ || $value instanceof Expr\BinaryOp\Concat;
    }

    /**
     * Type of an unchanged parameter, null if it has no type or if the method gives it another value.
     */
    private static function parameter(Stmt\ClassMethod $method, Expr\Variable $variable): ?Node
    {
        foreach ($method->params as $param) {
            if (!$param->var instanceof Expr\Variable || !\is_string($variable->name) || $param->var->name !== $variable->name || $param->type === null || $param->variadic || $param->byRef) {
                continue;
            }
            $name = $variable->name;
            $isOnlyRead = (new NodeFinder())->findFirst($method->stmts ?? [], static fn (Node $node): bool => self::mayChange($node, $name)) === null;
            $isNullable = $param->default instanceof Expr\ConstFetch && $param->default->name->toLowerString() === 'null';

            return !$isOnlyRead ? null : ($isNullable && ($param->type instanceof Identifier || $param->type instanceof Name) ? new Node\NullableType($param->type) : $param->type);
        }

        return null;
    }

    /**
     * True if the node gives the variable another value or could do so.
     */
    private static function mayChange(Node $node, string $variable): bool
    {
        $contains = static fn (?Node $part): bool => $part !== null && (new NodeFinder())->findFirst([$part], static fn (Node $child): bool => $child instanceof Expr\Variable && $child->name === $variable) !== null;

        return match (true) {
            $node instanceof Expr\Assign, $node instanceof Expr\AssignOp, $node instanceof Expr\PreInc, $node instanceof Expr\PreDec, $node instanceof Expr\PostInc, $node instanceof Expr\PostDec => $contains($node->var),
            $node instanceof Expr\AssignRef => $contains($node->var) || $contains($node->expr),
            $node instanceof Stmt\Foreach_ => $contains($node->valueVar) || $contains($node->keyVar),
            $node instanceof Stmt\Unset_ => array_filter($node->vars, $contains) !== [],
            $node instanceof Node\ArrayItem, $node instanceof Node\ClosureUse => $node->byRef && $contains($node instanceof Node\ArrayItem ? $node->value : $node->var),
            $node instanceof Expr\CallLike => self::mayTakeReference($node, static fn (Node $value): bool => $value instanceof Expr\Variable && $value->name === $variable),
            default => false,
        };
    }

    private static function root(Node $node): Node
    {
        while ($node instanceof Expr\ArrayDimFetch) {
            $node = $node->var;
        }

        return $node;
    }

    private static function isProperty(Node $node, string $name): bool
    {
        // "$this->$key" may be any property
        return $node instanceof Expr\PropertyFetch && (!$node->name instanceof Identifier || $node->name->toString() === $name);
    }
}
