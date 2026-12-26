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
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use ReflectionFunction;

/**
 * Static types of values inside the current function, as far as they are certain: literals, casts, comparisons, calls
 * of PHP functions and of methods with a native return type, variables that only get such values. Used to decide
 * whether a missing return type can be added and whether an argument is a string. Unknown stays unknown (null).
 *
 * Types are lists of atoms: "int", "float", "string", "bool", "true", "false", "null", "array", "static" or class names.
 */
final class ValueTypes
{
    private const MAX_DEPTH = 12;

    /**
     * @var list<Node\FunctionLike>
     */
    private array $functions = [];

    /**
     * @var list<Stmt\ClassLike>
     */
    private array $classes = [];

    /**
     * Variables whose type is being determined (recursion guard).
     *
     * @var array<string, true>
     */
    private array $active = [];

    private int $depth = 0;

    public function __construct(
        private readonly TypeResolver $types,
        private readonly ClassIndex $index,
        private readonly Signatures $signatures,
    ) {
    }

    public function enterClass(Stmt\ClassLike $class): void
    {
        $this->classes[] = $class;
    }

    public function leaveClass(): void
    {
        array_pop($this->classes);
    }

    public function enterFunction(Node\FunctionLike $function): void
    {
        $this->functions[] = $function;
    }

    public function leaveFunction(): void
    {
        array_pop($this->functions);
    }

    /**
     * @return list<string>|null the possible types, null if unknown
     */
    public function of(Expr $expr): ?array
    {
        if ($this->depth >= self::MAX_DEPTH) {
            return null;
        }
        ++$this->depth;
        try {
            return $this->determine($expr);
        } finally {
            --$this->depth;
        }
    }

    /**
     * True if the value is a string or nothing ("?string").
     */
    public function isString(Expr $expr): bool
    {
        $atoms = $this->of($expr);

        return $atoms !== null && \in_array('string', $atoms, true) && array_diff($atoms, ['string', 'null']) === [];
    }

    /**
     * True if the value may be a string but also something else, or if nothing is known about it.
     */
    public function mayBeString(Expr $expr): bool
    {
        $atoms = $this->of($expr);

        return $atoms === null || (\in_array('string', $atoms, true) && !$this->isString($expr));
    }

    /**
     * True if the value certainly is a number, a boolean or null, but not only null.
     */
    public function isNonStringScalar(Expr $expr): bool
    {
        $atoms = $this->of($expr);

        return $atoms !== null && array_diff($atoms, ['int', 'float', 'bool', 'true', 'false', 'null']) === [] && array_diff($atoms, ['null']) !== [];
    }

    /**
     * True if the value certainly is an array.
     */
    public function isArray(Expr $expr): bool
    {
        $function = end($this->functions);
        $name = $expr instanceof Expr\Variable && \is_string($expr->name) ? $expr->name : null;
        $param = $function === false || $name === null ? null : self::parameter($function, $name);
        if ($function !== false && $name !== null && $param?->type instanceof Identifier && $param->type->toLowerString() === 'array'
            && (new NodeFinder())->findFirst($function->getStmts() ?? [], static fn (Node $node): bool => $node->getStartLine() < $expr->getStartLine() && self::writes($node, $name)) === null) {
            // Still the value of the parameter, even if the statement assigns a new one: $record = $processor($record)
            return true;
        }

        return $this->of($expr) === ['array'];
    }

    /**
     * True if every value of the expression fits the native type (without relying on type juggling).
     */
    public function fits(Expr $expr, string $type): bool
    {
        $atoms = $this->of($expr);

        return $atoms !== null && $this->atomsFit($atoms, $type);
    }

    /**
     * True if the expression calls the method that is being checked on its parent or on a wrapped object of the same
     * interface: "return $this->inner->lookup($request)". The value then has the type of the overridden method.
     */
    public function delegates(Expr $expr, string $method, string $owner): bool
    {
        if ($expr instanceof Expr\StaticCall) {
            return $expr->class instanceof Name && $expr->class->toLowerString() === 'parent'
                && $expr->name instanceof Identifier && $expr->name->toLowerString() === strtolower($method);
        }
        if (!$expr instanceof Expr\MethodCall || !$expr->name instanceof Identifier || $expr->name->toLowerString() !== strtolower($method)) {
            return false;
        }
        $receiver = $this->types->resolve($expr->var);

        return $receiver !== null && $receiver !== $this->types->currentClass() && $this->index->isA($receiver, [$owner]);
    }

    /**
     * Atoms of a native type as text ("?Foo", "int|string"), null if it cannot be split (intersection) or says nothing.
     *
     * @return list<string>|null
     */
    public static function atoms(string $type): ?array
    {
        if ($type === '' || str_contains($type, '&')) {
            return null;
        }
        if (str_starts_with($type, '?')) {
            return [substr($type, 1), 'null'];
        }

        return explode('|', $type);
    }

    private static function parameter(Node\FunctionLike $function, string $name): ?Node\Param
    {
        foreach ($function->getParams() as $param) {
            if (self::isVariable($param->var, $name)) {
                return $param;
            }
        }

        return null;
    }

    /**
     * @param list<string> $atoms
     */
    private function atomsFit(array $atoms, string $type): bool
    {
        $allowed = self::atoms($type);
        if ($allowed === null) {
            return false;
        }
        foreach ($atoms as $atom) {
            if (!$this->atomFits($atom, $allowed)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $allowed
     */
    private function atomFits(string $atom, array $allowed): bool
    {
        $lower = array_map('strtolower', $allowed);
        if (\in_array('mixed', $lower, true) || \in_array(strtolower($atom), $lower, true)) {
            return true;
        }
        $accepted = match ($atom) {
            'true', 'false' => ['bool'],
            'int' => ['float'],
            'array' => ['iterable'],
            'float', 'string', 'bool', 'null' => [],
            default => null,
        };
        if ($accepted !== null) {
            return array_intersect($accepted, $lower) !== [];
        }
        $class = $atom === 'static' ? $this->types->currentClass() : $atom;
        if (\in_array('object', $lower, true)) {
            return true;
        }

        return $class !== null && $this->index->isA($class, array_values(array_diff($allowed, ['static'])));
    }

    /**
     * @return list<string>|null
     */
    private function determine(Expr $expr): ?array
    {
        return match (true) {
            $expr instanceof Scalar\String_, $expr instanceof Scalar\InterpolatedString, $expr instanceof Expr\BinaryOp\Concat, $expr instanceof Expr\Cast\String_ => ['string'],
            $expr instanceof Scalar\Int_, $expr instanceof Expr\Cast\Int_, $expr instanceof Expr\BinaryOp\Spaceship, $expr instanceof Scalar\MagicConst\Line => ['int'],
            $expr instanceof Scalar\MagicConst => ['string'],
            $expr instanceof Scalar\Float_, $expr instanceof Expr\Cast\Double => ['float'],
            $expr instanceof Expr\Array_, $expr instanceof Expr\Cast\Array_ => ['array'],
            $expr instanceof Expr\Cast\Bool_, $expr instanceof Expr\BooleanNot, $expr instanceof Expr\Isset_, $expr instanceof Expr\Empty_, $expr instanceof Expr\Instanceof_, self::isComparison($expr) => ['bool'],
            $expr instanceof Expr\Closure, $expr instanceof Expr\ArrowFunction => ['Closure'],
            $expr instanceof Expr\ConstFetch => self::constant($expr),
            $expr instanceof Expr\ClassConstFetch => $this->classConstant($expr),
            $expr instanceof Expr\Ternary => $this->union($expr->if ?? $expr->cond, $expr->else),
            $expr instanceof Expr\BinaryOp\Coalesce => $this->coalesce($expr),
            $expr instanceof Expr\Assign, $expr instanceof Expr\Clone_, $expr instanceof Expr\ErrorSuppress => $this->of($expr->expr),
            $expr instanceof Expr\New_ => $expr->class instanceof Name ? self::one($this->types->className($expr->class)) : null,
            $expr instanceof Expr\Variable => $this->variable($expr),
            $expr instanceof Expr\FuncCall => $this->functionCall($expr),
            $expr instanceof Expr\MethodCall, $expr instanceof Expr\StaticCall => $this->methodCall($expr),
            $expr instanceof Expr\PropertyFetch => $this->property($expr),
            $expr instanceof Expr\UnaryMinus => \in_array($this->of($expr->expr), [['int'], ['float']], true) ? $this->of($expr->expr) : null,
            $expr instanceof Expr\BinaryOp\Plus, $expr instanceof Expr\BinaryOp\Minus, $expr instanceof Expr\BinaryOp\Mul => $this->of($expr->left) === ['int'] && $this->of($expr->right) === ['int'] ? ['int'] : null,
            default => null,
        };
    }

    private static function isComparison(Expr $expr): bool
    {
        return $expr instanceof Expr\BinaryOp && \in_array($expr->getOperatorSigil(), ['==', '!=', '===', '!==', '<', '<=', '>', '>=', '&&', '||', 'and', 'or', 'xor'], true);
    }

    /**
     * @return list<string>|null
     */
    private static function constant(Expr\ConstFetch $expr): ?array
    {
        $name = strtolower($expr->name->getLast());

        return \in_array($name, ['true', 'false', 'null'], true) ? [$name] : null;
    }

    /**
     * @return list<string>|null
     */
    private function classConstant(Expr\ClassConstFetch $expr): ?array
    {
        if (!$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }
        if ($expr->name->toLowerString() === 'class') {
            return ['string'];
        }
        $class = $this->types->className($expr->class);
        if ($class !== null && \in_array($expr->name->toString(), ['SUCCESS', 'FAILURE', 'INVALID'], true) && $this->index->isA($class, ['Symfony\Component\Console\Command\Command'])) {
            return ['int'];
        }

        return null;
    }

    /**
     * @return list<string>|null
     */
    private function union(Expr ...$expressions): ?array
    {
        $atoms = [];
        foreach ($expressions as $expression) {
            $types = $this->of($expression);
            if ($types === null) {
                return null;
            }
            $atoms = array_merge($atoms, $types);
        }

        return array_values(array_unique($atoms));
    }

    /**
     * @return list<string>|null
     */
    private function coalesce(Expr\BinaryOp\Coalesce $expr): ?array
    {
        $left = $this->of($expr->left);
        $right = $this->of($expr->right);

        return $left === null || $right === null ? null : array_values(array_unique(array_merge(array_diff($left, ['null']), $right)));
    }

    /**
     * @return list<string>|null
     */
    private static function one(?string $class): ?array
    {
        return $class === null ? null : [$class];
    }

    /**
     * Type of "$this->name": the native type, else the class known from the docblock or an assignment, else the values that
     * the class gives to its private property.
     *
     * @return list<string>|null
     */
    private function property(Expr\PropertyFetch $expr): ?array
    {
        $class = end($this->classes);
        if ($class === false || !$expr->var instanceof Expr\Variable || $expr->var->name !== 'this' || !$expr->name instanceof Identifier) {
            return self::one($this->types->resolve($expr));
        }
        $name = $expr->name->toString();
        foreach ($class->getProperties() as $property) {
            $type = $property->type;
            if ($type === null) {
                continue;
            }
            foreach ($property->props as $item) {
                if ($item->name->toString() === $name) {
                    return self::known($this->signatures->typeText($type, $this->types));
                }
            }
        }
        foreach ($class->getMethod('__construct')->params ?? [] as $param) {
            if ($param->flags !== 0 && $param->type !== null && self::isVariable($param->var, $name)) {
                return self::known($this->signatures->typeText($param->type, $this->types));
            }
        }

        $known = $this->types->resolve($expr);
        if ($known === null) {
            return $this->privateProperty($class, $name);
        }

        return self::mayBeNull($class, $name) ? [$known, 'null'] : [$known];
    }

    /**
     * True if the docblock of an untyped property names null ("?Foo") or if the class sets the property to null.
     */
    private static function mayBeNull(Stmt\ClassLike $class, string $name): bool
    {
        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                if ($item->name->toString() === $name && preg_match('/@var\s+\?/', (string) $property->getDocComment()?->getText()) === 1) {
                    return true;
                }
            }
        }

        return (new NodeFinder())->findFirst($class->getMethods(), static fn (Node $node): bool => $node instanceof Expr\Assign && $node->var instanceof Expr\PropertyFetch
            && $node->var->name instanceof Identifier && $node->var->name->toString() === $name
            && $node->expr instanceof Expr\ConstFetch && $node->expr->name->toLowerString() === 'null') !== null;
    }

    /**
     * @return list<string>|null
     */
    private function privateProperty(Stmt\ClassLike $class, string $name): ?array
    {
        $writes = PrivateProperty::writes($class, $name);
        if ($writes === null) {
            return null;
        }
        $atoms = $writes['uninitialized'] ? ['null'] : [];
        foreach ([...array_map($this->of(...), $writes['values']), ...array_map(fn (Node $type): ?array => self::known($this->signatures->typeText($type, $this->types)), $writes['types'])] as $types) {
            if ($types === null) {
                return null;
            }
            $atoms = array_merge($atoms, $types);
        }

        return $atoms === [] ? null : array_values(array_unique($atoms));
    }

    /**
     * @return list<string>|null
     */
    private function functionCall(Expr\FuncCall $expr): ?array
    {
        if (!$expr->name instanceof Name || !\function_exists($expr->name->getLast())) {
            return null;
        }
        $function = new ReflectionFunction($expr->name->getLast());

        return $function->isInternal() ? self::known((string) $function->getReturnType()) : null;
    }

    /**
     * @return list<string>|null
     */
    private function methodCall(Expr\MethodCall|Expr\StaticCall $expr): ?array
    {
        if (!$expr->name instanceof Identifier) {
            return null;
        }
        if ($expr instanceof Expr\MethodCall) {
            $class = $this->types->resolve($expr->var);
        } else {
            $class = $expr->class instanceof Name && $expr->class->toLowerString() !== 'parent' ? $this->types->className($expr->class) : null;
        }
        if ($class === null) {
            return null;
        }
        if ($class === $this->types->currentClass() && $this->types->returnsArray($expr->name->toString())) {
            return ['array'];
        }
        $known = self::known($this->signatures->returnType($class, $expr->name->toString())['type'] ?? '');

        return $known === null || $class === $this->types->currentClass()
            ? $known
            : array_map(static fn (string $atom): string => $atom === 'static' ? $class : $atom, $known);
    }

    /**
     * @return list<string>|null
     */
    private static function known(string $type): ?array
    {
        $atoms = self::atoms($type);

        return $atoms === null || array_intersect(['mixed', 'void', 'never', 'object', 'iterable', 'callable'], $atoms) !== [] ? null : $atoms;
    }

    /**
     * Type of a local variable: a parameter with a native type or a variable that gets a first value in the top level of
     * the function; all assignments must have known types.
     *
     * @return list<string>|null
     */
    private function variable(Expr\Variable $expr): ?array
    {
        $function = end($this->functions);
        $name = $expr->name;
        if ($name === 'this') {
            return ['static'];
        }
        if (!\is_string($name) || $function === false || isset($this->active[$name])) {
            return null;
        }
        $atoms = [];
        $defined = false;
        foreach ($function->getParams() as $param) {
            if ($param->var instanceof Expr\Variable && $param->var->name === $name) {
                $type = $param->type === null || $param->variadic ? null : self::known($this->signatures->typeText($param->type, $this->types));
                if ($type === null) {
                    return null;
                }
                $defined = true;
                $atoms = $type;
                if ($param->default instanceof Expr\ConstFetch && $param->default->name->toLowerString() === 'null') {
                    $atoms[] = 'null';
                }
            }
        }
        $statements = $function->getStmts() ?? [];
        foreach ($statements as $statement) {
            if ($statement instanceof Stmt\Expression && $statement->expr instanceof Expr\Assign && self::isVariable($statement->expr->var, $name)) {
                $defined = true;
            }
        }
        if (!$defined) {
            return null;
        }
        $this->active[$name] = true;
        try {
            foreach ((new NodeFinder())->find($statements, static fn (Node $node): bool => self::writes($node, $name)) as $write) {
                $types = match (true) {
                    $write instanceof Expr\Assign => $this->of($write->expr),
                    $write instanceof Expr\AssignOp\Concat => ['string'],
                    default => null,
                };
                if ($types === null) {
                    return null;
                }
                $atoms = array_merge($atoms, $types);
            }
        } finally {
            unset($this->active[$name]);
        }

        return array_values(array_unique($atoms));
    }

    /**
     * True if the node gives the variable a value (assignments, loops, references, destructuring …).
     */
    private static function writes(Node $node, string $name): bool
    {
        return match (true) {
            $node instanceof Expr\Assign && $node->var instanceof Expr\List_,
            $node instanceof Expr\Assign && $node->var instanceof Expr\Array_ => (new NodeFinder())->findFirst($node->var, static fn (Node $part): bool => self::isVariable($part, $name)) !== null,
            $node instanceof Expr\Assign, $node instanceof Expr\AssignOp => self::isVariable($node->var, $name),
            $node instanceof Expr\AssignRef => self::isVariable($node->var, $name) || self::isVariable($node->expr, $name),
            $node instanceof Expr\PreInc, $node instanceof Expr\PreDec, $node instanceof Expr\PostInc, $node instanceof Expr\PostDec => self::isVariable($node->var, $name),
            $node instanceof Stmt\Foreach_ => self::isVariable($node->valueVar, $name) || self::isVariable($node->keyVar, $name) || $node->valueVar instanceof Expr\List_ || $node->valueVar instanceof Expr\Array_,
            $node instanceof Stmt\Global_ => array_filter($node->vars, static fn (Node $var): bool => self::isVariable($var, $name)) !== [],
            $node instanceof Node\StaticVar, $node instanceof Stmt\Catch_ => self::isVariable($node->var, $name),
            $node instanceof Node\ClosureUse => $node->byRef && self::isVariable($node->var, $name),
            $node instanceof Stmt\Unset_ => array_filter($node->vars, static fn (Node $var): bool => self::isVariable($var, $name)) !== [],
            default => false,
        };
    }

    private static function isVariable(?Node $node, string $name): bool
    {
        return $node instanceof Expr\Variable && $node->name === $name;
    }
}
