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

use PhpParser\Comment\Doc;
use PhpParser\NameContext;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;

/**
 * Static, deliberately simple type inference for receivers of method calls: parameter and property types, @var
 * docblocks of properties, assignments in the same function, service IDs of the container and known return types
 * (Resources/types.php, @return docblocks of the class itself). Unknown stays unknown (null); the rules decide what to do then.
 */
final class TypeResolver
{
    /**
     * @var list<array{name: ?string, properties: array<string, string>, returns: array<string, string>, arrays: array<string, true>}>
     */
    private array $classes = [];

    /**
     * @var list<array<string, string>>
     */
    private array $scopes = [[]];

    /**
     * @param array{services?: array<string, string>, servicePatterns?: array<string, string>, returns?: array<string, array<string, string>>, functions?: array<string, string>, parents?: array<string, list<string>>, signatures?: array{parents: array<string, list<string>>, methods: array<string, array<string, string>>}} $types
     */
    public function __construct(
        private readonly array $types,
        private readonly ClassIndex $index,
        private readonly NameContext $nameContext,
        private readonly ?Signatures $signatures = null,
        private readonly string $file = '',
    ) {
    }

    public function enterClass(Stmt\ClassLike $class): void
    {
        $properties = [];
        $returns = [];
        $arrays = [];
        foreach ($class->stmts as $statement) {
            if ($statement instanceof Stmt\Property) {
                $type = $this->typeName($statement->type) ?? $this->docType($statement->getDocComment(), 'var');
                if ($type !== null) {
                    foreach ($statement->props as $property) {
                        $properties[$property->name->toString()] = $type;
                    }
                }
            }
            if ($statement instanceof Stmt\ClassMethod && $statement->returnType === null) {
                $type = $this->docType($statement->getDocComment(), 'return');
                if ($type !== null) {
                    $returns[$statement->name->toLowerString()] = $type;
                }
                if ($statement->isPrivate() && self::returnsArrayLiterals($statement)) {
                    $arrays[$statement->name->toLowerString()] = true;
                }
            }
            if ($statement instanceof Stmt\ClassMethod && $statement->name->toLowerString() === '__construct') {
                foreach ($statement->params as $param) {
                    if ($param->flags !== 0 && $param->var instanceof Expr\Variable && \is_string($param->var->name)) {
                        $type = $this->typeName($param->type);
                        if ($type !== null) {
                            $properties[$param->var->name] = $type;
                        }
                    }
                }
            }
        }
        $name = $class->namespacedName instanceof Name ? $class->namespacedName->toString() : null;
        $this->classes[] = ['name' => $name, 'properties' => $properties, 'returns' => $returns, 'arrays' => $arrays];
    }

    public function leaveClass(): void
    {
        array_pop($this->classes);
    }

    public function enterFunction(Node\FunctionLike $function): void
    {
        $scope = $function instanceof Expr\ArrowFunction ? end($this->scopes) : [];
        if ($scope === false) {
            $scope = [];
        }
        foreach ($function->getParams() as $param) {
            if ($param->var instanceof Expr\Variable && \is_string($param->var->name)) {
                $type = $this->typeName($param->type);
                if ($type !== null) {
                    $scope[$param->var->name] = $type;
                } else {
                    unset($scope[$param->var->name]);
                }
            }
        }
        $this->scopes[] = $scope;
    }

    public function leaveFunction(): void
    {
        if (\count($this->scopes) > 1) {
            array_pop($this->scopes);
        }
    }

    /**
     * Records the type of the assigned value for later uses of the variable or property.
     */
    public function assign(Expr\Assign $assign): void
    {
        $type = $this->resolve($assign->expr);
        $var = $assign->var;
        if ($var instanceof Expr\List_ || $var instanceof Expr\Array_) {
            $this->forget($var);

            return;
        }
        if ($var instanceof Expr\Variable && \is_string($var->name)) {
            $last = \count($this->scopes) - 1;
            if ($type !== null) {
                $this->scopes[$last][$var->name] = $type;
            } else {
                unset($this->scopes[$last][$var->name]);
            }

            return;
        }
        if ($type !== null && $var instanceof Expr\PropertyFetch && $this->isThis($var->var) && $var->name instanceof Identifier) {
            $last = array_key_last($this->classes);
            if ($last !== null && !isset($this->classes[$last]['properties'][$var->name->toString()])) {
                $this->classes[$last]['properties'][$var->name->toString()] = $type;
            }
        }
    }

    /**
     * The variable of a catch block; several types count as Throwable.
     */
    public function catch(Stmt\Catch_ $catch): void
    {
        if ($catch->var instanceof Expr\Variable && \is_string($catch->var->name)) {
            $this->scopes[\count($this->scopes) - 1][$catch->var->name] = \count($catch->types) === 1 ? (string) $this->className($catch->types[0]) : 'Throwable';
        }
    }

    /**
     * Variables that get a value of unknown type: in a loop or by destructuring.
     */
    public function forget(?Expr ...$targets): void
    {
        foreach ((new NodeFinder())->findInstanceOf(array_values(array_filter($targets)), Expr\Variable::class) as $variable) {
            if (\is_string($variable->name)) {
                unset($this->scopes[\count($this->scopes) - 1][$variable->name]);
            }
        }
    }

    public function currentClass(): ?string
    {
        $last = array_key_last($this->classes);

        return $last === null ? null : $this->classes[$last]['name'];
    }

    /**
     * True for a private method of the current class without return type that returns an array literal everywhere.
     */
    public function returnsArray(string $method): bool
    {
        $last = array_key_last($this->classes);

        return $last !== null && isset($this->classes[$last]['arrays'][strtolower($method)]);
    }

    /**
     * Class or interface name of an expression, or null if unknown.
     */
    public function resolve(Expr $expr): ?string
    {
        if ($expr instanceof Expr\Variable && \is_string($expr->name)) {
            if ($expr->name === 'this') {
                return $this->currentClass();
            }
            $scope = end($this->scopes);

            return \is_array($scope) ? ($scope[$expr->name] ?? null) : null;
        }
        if (($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch) && $this->isThis($expr->var) && $expr->name instanceof Identifier) {
            $last = array_key_last($this->classes);

            return $last === null ? null : ($this->classes[$last]['properties'][$expr->name->toString()] ?? null);
        }
        if ($expr instanceof Expr\New_ && $expr->class instanceof Name) {
            return $this->className($expr->class);
        }
        if ($expr instanceof Expr\New_ && $expr->class instanceof Stmt\Class_) {
            return $this->anonymousClass($expr->class);
        }
        if ($expr instanceof Expr\Assign) {
            return $this->resolve($expr->expr);
        }
        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Name) {
            return $this->types['functions'][$expr->name->getLast()] ?? null;
        }
        if (($expr instanceof Expr\MethodCall || $expr instanceof Expr\NullsafeMethodCall) && $expr->name instanceof Identifier) {
            return $this->resolveMethodCall($expr);
        }

        return null;
    }

    /**
     * Name of an anonymous class for the class index, with its parents, so that it is checked like a class with a name.
     */
    public function anonymousClass(Stmt\Class_ $class): string
    {
        $name = 'class@anonymous:' . $this->file . ':' . $class->getStartFilePos();
        $this->index->add($name, array_values(array_filter(array_map(
            fn (Name $parent): string => (string) $this->className($parent),
            array_merge($class->extends === null ? [] : [$class->extends], $class->implements)
        ))));

        return $name;
    }

    /**
     * Name of a type declaration if it is exactly one class or interface (nullable allowed).
     */
    public function typeName(?Node $type): ?string
    {
        if ($type instanceof NullableType) {
            return $this->typeName($type->type);
        }
        if ($type instanceof UnionType) {
            $names = [];
            foreach ($type->types as $part) {
                if ($part instanceof Name) {
                    $names[] = $this->className($part);
                }
            }

            return \count($names) === 1 ? $names[0] : null;
        }
        if ($type instanceof Name) {
            return $this->className($type);
        }

        return null;
    }

    /**
     * Fully qualified name of a class name node. The name resolver replaces names only when it enters their node, so
     * names inside a class or an assignment that is being entered are resolved here with the current name context.
     */
    public function className(Name $name): ?string
    {
        $lower = $name->toLowerString();
        if ($lower === 'self' || $lower === 'static') {
            return $this->currentClass();
        }
        if ($lower === 'parent') {
            return null;
        }
        if ($name instanceof Name\FullyQualified) {
            return $name->toString();
        }

        return $this->nameContext->getResolvedClassName($name)->toString();
    }

    private function resolveMethodCall(Expr\MethodCall|Expr\NullsafeMethodCall $call): ?string
    {
        $name = $call->name instanceof Identifier ? $call->name->toString() : '';
        $args = $call->getRawArgs();

        if (strcasecmp($name, 'get') === 0 && isset($args[0]) && $args[0] instanceof Node\Arg) {
            $id = $args[0]->value;
            if ($id instanceof String_) {
                $service = $this->serviceType($id->value);
                if ($service !== null) {
                    return $service;
                }
            }
            if ($id instanceof Expr\ClassConstFetch && $id->class instanceof Name && $id->name instanceof Identifier && $id->name->toLowerString() === 'class') {
                return $this->className($id->class);
            }
        }

        $receiver = $this->resolve($call->var);
        $returns = $this->types['returns'] ?? [];
        if ($receiver !== null) {
            foreach (array_merge([$receiver], $this->index->ancestors($receiver)) as $class) {
                foreach ($returns as $owner => $methods) {
                    if (strcasecmp($owner, $class) !== 0) {
                        continue;
                    }
                    foreach ($methods as $method => $type) {
                        if (strcasecmp($method, $name) === 0) {
                            return $type === 'mixed' ? null : $type;
                        }
                    }
                }
            }
        }
        $signature = $receiver === null ? null : $this->signatures?->returnType($receiver, $name);
        if ($receiver !== null && $signature !== null && preg_match('/^\??([A-Za-z_][A-Za-z0-9_\\\\]*)$/', $signature['type'], $match)) {
            if ($match[1] === 'static') {
                return $receiver;
            }

            return str_contains($match[1], '\\') || preg_match('/^[A-Z]/', $match[1]) ? $match[1] : null;
        }
        $last = array_key_last($this->classes);
        if ($receiver !== null && $last !== null && $receiver === $this->classes[$last]['name'] && isset($this->classes[$last]['returns'][strtolower($name)])) {
            return $this->classes[$last]['returns'][strtolower($name)];
        }
        if ($args === []) {
            foreach ($returns['*'] ?? [] as $method => $type) {
                if (strcasecmp($method, $name) === 0) {
                    return $type;
                }
            }
        }

        return null;
    }

    private static function returnsArrayLiterals(Stmt\ClassMethod $method): bool
    {
        $statements = $method->stmts ?? [];
        $last = end($statements);
        if (!$last instanceof Stmt\Return_) {
            return false;
        }

        return (new NodeFinder())->findFirst($statements, static fn (Node $node): bool => $node instanceof Node\FunctionLike || $node instanceof Expr\Yield_ || $node instanceof Expr\YieldFrom
            || ($node instanceof Stmt\Return_ && !$node->expr instanceof Expr\Array_)) === null;
    }

    private function serviceType(string $id): ?string
    {
        if (isset($this->types['services'][$id])) {
            return $this->types['services'][$id];
        }
        if (preg_match('/^[A-Z][A-Za-z0-9_]*(\\\\[A-Za-z0-9_]+)+$/', $id)) {
            // Service IDs that are class names (e.g. Doctrine\DBAL\Connection).
            return ltrim($id, '\\');
        }
        foreach ($this->types['servicePatterns'] ?? [] as $pattern => $type) {
            if (preg_match($pattern, $id)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Class name in the "@var" or "@return" of a docblock, null if it is something else.
     */
    private function docType(?Doc $doc, string $tag): ?string
    {
        if ($doc === null || !preg_match('/@' . $tag . '\s+\??(\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*)(\s|\*|$)/', $doc->getText(), $match)) {
            return null;
        }
        $name = $match[1];
        if (\in_array(strtolower(ltrim($name, '\\')), ['int', 'string', 'bool', 'float', 'array', 'mixed', 'callable', 'iterable', 'object', 'null', 'false', 'true', 'resource', 'void', 'never', 'self', 'static', 'iterator', 'numeric', 'scalar'], true)) {
            return null;
        }

        return $this->nameContext->getResolvedClassName(self::docName($name))->toString();
    }

    private static function docName(string $name): Name
    {
        return str_starts_with($name, '\\') ? new Name\FullyQualified(substr($name, 1)) : new Name($name);
    }

    private function isThis(Expr $expr): bool
    {
        return $expr instanceof Expr\Variable && $expr->name === 'this';
    }
}
