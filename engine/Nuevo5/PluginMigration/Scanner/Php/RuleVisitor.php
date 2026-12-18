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

use Nuevo5\PluginMigration\Support\PdoFetchMode;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitorAbstract;

/**
 * Second pass over a PHP file: applies the PHP matchers of the rules (see Nuevo5\PluginMigration\Rule\RuleSet) and
 * records hits as [rule identifier, line, subject]. Runs after the name resolver.
 */
final class RuleVisitor extends NodeVisitorAbstract
{
    /**
     * @var array<string, list<array{rule: string, matcher: array<string, mixed>}>> matchers by type
     */
    private array $matchers = [];

    /**
     * @var array<string, array{rule: string, line: int, subject: ?string}>
     */
    private array $hits = [];

    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}> $matchers
     */
    public function __construct(
        array $matchers,
        private readonly TypeResolver $types,
        private readonly ClassIndex $index,
        private readonly string $file,
    ) {
        foreach ($matchers as $entry) {
            $path = $entry['matcher']['path'] ?? null;
            if (\is_string($path) && !preg_match($path, $this->file)) {
                continue;
            }
            $this->matchers[(string) $entry['matcher']['type']][] = $entry;
        }
    }

    /**
     * @return list<array{rule: string, line: int, subject: ?string}>
     */
    public function hits(): array
    {
        return array_values($this->hits);
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof Stmt\ClassLike) {
            $this->types->enterClass($node);
            $this->checkClassLike($node);
        }
        if ($node instanceof Node\FunctionLike) {
            $this->types->enterFunction($node);
            $this->checkParams($node);
        }
        if ($node instanceof Expr\Assign) {
            $this->types->assign($node);
        }

        match (true) {
            $node instanceof Expr\MethodCall, $node instanceof Expr\NullsafeMethodCall => $this->checkMethodCall($node),
            $node instanceof Expr\StaticCall => $this->checkStaticCall($node),
            $node instanceof Expr\ClassConstFetch => $this->checkClassConstant($node),
            $node instanceof Expr\ConstFetch => $this->checkConstant($node),
            $node instanceof Expr\FuncCall => $this->checkFunctionCall($node),
            $node instanceof Expr\New_ => $this->checkNew($node),
            $node instanceof Expr\PropertyFetch, $node instanceof Expr\NullsafePropertyFetch => $this->checkPropertyFetch($node),
            $node instanceof String_ => $this->checkStringLiteral($node),
            $node instanceof Stmt\ClassMethod => $this->checkClassMethod($node),
            $node instanceof Stmt\Property => $this->checkProperty($node),
            default => null,
        };

        foreach ($this->classNamesOf($node) as $name) {
            $this->checkClassReference($name);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Node\FunctionLike) {
            $this->types->leaveFunction();
        }
        if ($node instanceof Stmt\ClassLike) {
            $this->types->leaveClass();
        }

        return null;
    }

    private function checkMethodCall(Expr\MethodCall|Expr\NullsafeMethodCall $node): void
    {
        if (!$node->name instanceof Identifier) {
            return;
        }
        $method = $node->name->toString();
        foreach ($this->matchers['method_call'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            $canonical = self::listed($method, (array) $matcher['methods'], !empty($matcher['caseSensitive']));
            if ($canonical === null) {
                continue;
            }
            if (isset($matcher['chainedAfter'])) {
                $inner = $node->var;
                if (!($inner instanceof Expr\MethodCall || $inner instanceof Expr\NullsafeMethodCall) || !$inner->name instanceof Identifier) {
                    continue;
                }
                $innerName = self::listed($inner->name->toString(), (array) $matcher['chainedAfter']);
                if ($innerName === null || !$this->receiverMatches($inner->var, $matcher['chainedReceiver'] ?? null, $matcher['unknownReceiver'] ?? true, $innerName)) {
                    continue;
                }
                $this->hit($entry['rule'], $node, $innerName . '()->' . $method . '()');
                continue;
            }
            if (!$this->receiverMatches($node->var, $matcher['receiver'] ?? null, $matcher['unknownReceiver'] ?? false, $canonical)) {
                continue;
            }
            if (!$this->argumentsMatch($node->getRawArgs(), $matcher)) {
                continue;
            }
            if ($canonical === '*') {
                $canonical = $method;
            }
            $this->hit($entry['rule'], $node, $canonical);
        }
        foreach ($this->matchers['closure_argument'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (self::listed($method, (array) $matcher['methods']) === null) {
                continue;
            }
            $first = $node->getRawArgs()[0] ?? null;
            if (!$first instanceof Arg || !($first->value instanceof Expr\Closure || $first->value instanceof Expr\ArrowFunction)) {
                continue;
            }
            $param = $first->value->params[0] ?? null;
            if ($param !== null && $param->type instanceof Identifier && $param->type->toLowerString() === strtolower((string) $matcher['firstParamType'])) {
                $this->hit($entry['rule'], $first->value, null);
            }
        }
    }

    private function checkStaticCall(Expr\StaticCall $node): void
    {
        $class = $node->class;
        $name = $node->name;
        if (!$class instanceof Name || !$name instanceof Identifier) {
            return;
        }
        foreach ($this->matchers['static_call'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (self::listed($class->toString(), (array) $matcher['classes']) === null) {
                continue;
            }
            $method = self::listed($name->toString(), (array) $matcher['methods']);
            if ($method !== null && $this->argumentsMatch($node->getRawArgs(), $matcher)) {
                $this->hit($entry['rule'], $node, $method);
            }
        }
    }

    private function checkClassConstant(Expr\ClassConstFetch $node): void
    {
        $class = $node->class;
        $name = $node->name;
        if (!$class instanceof Name || !$name instanceof Identifier || $name->toLowerString() === 'class') {
            return;
        }
        foreach ($this->matchers['class_constant'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (self::listed($class->toString(), (array) $matcher['classes']) === null) {
                continue;
            }
            $constant = $name->toString();
            $listed = \in_array('*', (array) $matcher['constants'], true) ? $constant : self::listed($constant, (array) $matcher['constants'], true);
            if ($listed !== null) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
    }

    private function checkConstant(Expr\ConstFetch $node): void
    {
        $name = $node->name->getLast();
        foreach ($this->matchers['constant'] ?? [] as $entry) {
            $listed = self::listed($name, (array) $entry['matcher']['names'], true);
            if ($listed !== null && \count($node->name->getParts()) === 1) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
    }

    private function checkFunctionCall(Expr\FuncCall $node): void
    {
        if (!$node->name instanceof Name || \count($node->name->getParts()) !== 1) {
            return;
        }
        $function = $node->name->getLast();
        foreach ($this->matchers['function_call'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            $listed = self::listed($function, (array) ($matcher['functions'] ?? []));
            if ($listed === null) {
                foreach ((array) ($matcher['prefixes'] ?? []) as $prefix) {
                    if (stripos($function, (string) $prefix) === 0) {
                        $listed = strtolower($function);
                    }
                }
            }
            if ($listed !== null && $this->argumentsMatch($node->getRawArgs(), $matcher)) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
    }

    private function checkNew(Expr\New_ $node): void
    {
        $class = $node->class;
        if (!$class instanceof Name) {
            return;
        }
        foreach ($this->matchers['new'] ?? [] as $entry) {
            $listed = self::listed($class->toString(), (array) $entry['matcher']['classes']);
            if ($listed !== null && $this->argumentsMatch($node->getRawArgs(), $entry['matcher'])) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
    }

    private function checkPropertyFetch(Expr\PropertyFetch|Expr\NullsafePropertyFetch $node): void
    {
        $name = $node->name;
        if (!$name instanceof Identifier) {
            return;
        }
        foreach ($this->matchers['property_fetch'] ?? [] as $entry) {
            $listed = self::listed($name->toString(), (array) $entry['matcher']['properties'], true);
            if ($listed !== null) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
    }

    private function checkStringLiteral(String_ $node): void
    {
        foreach ($this->matchers['string_literal'] ?? [] as $entry) {
            if (preg_match((string) $entry['matcher']['pattern'], $node->value)) {
                $this->hit($entry['rule'], $node, null);
            }
        }
    }

    private function checkClassMethod(Stmt\ClassMethod $node): void
    {
        $class = $this->types->currentClass();
        if ($class === null) {
            return;
        }
        foreach ($this->matchers['class_method'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            $method = self::listed($node->name->toString(), (array) $matcher['methods']);
            if ($method === null || !$this->index->isA($class, self::strings($matcher['parents'] ?? []), self::strings($matcher['parentPrefixes'] ?? []))) {
                continue;
            }
            if (!empty($matcher['missingReturnType']) && $node->returnType !== null) {
                continue;
            }
            if (isset($matcher['firstParamType'])) {
                $type = $node->params[0]->type ?? null;
                if (!$type instanceof Identifier || $type->toLowerString() !== strtolower((string) $matcher['firstParamType'])) {
                    continue;
                }
            }
            $this->hit($entry['rule'], $node, $method);
        }
        $this->checkDocblock($node->getDocComment(), 'method');
    }

    private function checkProperty(Stmt\Property $node): void
    {
        $class = $this->types->currentClass();
        foreach ($this->matchers['class_property'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if ($class === null || !$this->index->isA($class, self::strings($matcher['parents'] ?? []))) {
                continue;
            }
            if (!empty($matcher['static']) && !$node->isStatic()) {
                continue;
            }
            foreach ($node->props as $property) {
                $listed = self::listed($property->name->toString(), (array) $matcher['properties'], true);
                if ($listed !== null) {
                    $this->hit($entry['rule'], $property, '$' . $listed);
                }
            }
        }
        $this->checkDocblock($node->getDocComment(), 'property');
    }

    private function checkClassLike(Stmt\ClassLike $node): void
    {
        $name = $node->namespacedName instanceof Name ? $node->namespacedName->toString() : null;
        if ($name !== null) {
            foreach ($this->matchers['class_declaration'] ?? [] as $entry) {
                foreach ((array) $entry['matcher']['prefixes'] as $prefix) {
                    if (stripos($name, (string) $prefix) === 0) {
                        $this->hit($entry['rule'], $node, $name);
                        break;
                    }
                }
            }
        }
        $this->checkDocblock($node->getDocComment(), 'class');
    }

    private function checkDocblock(?Doc $doc, string $on): void
    {
        if ($doc === null) {
            return;
        }
        foreach ($this->matchers['docblock'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (!\in_array($on, (array) $matcher['on'], true)) {
                continue;
            }
            if (preg_match((string) $matcher['pattern'], $doc->getText(), $match, \PREG_OFFSET_CAPTURE)) {
                $line = $doc->getStartLine() + substr_count(substr($doc->getText(), 0, (int) $match[0][1]), "\n");
                $this->hits[$entry['rule'] . ':' . $line] = ['rule' => $entry['rule'], 'line' => $line, 'subject' => null];
            }
        }
    }

    private function checkParams(Node\FunctionLike $node): void
    {
        if (!isset($this->matchers['implicit_nullable'])) {
            return;
        }
        foreach ($node->getParams() as $param) {
            if ($param->type === null || !$param->default instanceof Expr\ConstFetch || $param->default->name->toLowerString() !== 'null') {
                continue;
            }
            $type = $param->type;
            if ($type instanceof Node\NullableType) {
                continue;
            }
            if ($type instanceof Identifier && \in_array($type->toLowerString(), ['mixed', 'null'], true)) {
                continue;
            }
            if ($type instanceof Node\UnionType) {
                $nullable = false;
                foreach ($type->types as $part) {
                    if ($part instanceof Identifier && $part->toLowerString() === 'null') {
                        $nullable = true;
                    }
                }
                if ($nullable) {
                    continue;
                }
            }
            foreach ($this->matchers['implicit_nullable'] as $entry) {
                $name = $param->var instanceof Expr\Variable && \is_string($param->var->name) ? '$' . $param->var->name : null;
                $this->hit($entry['rule'], $param, $name);
            }
        }
    }

    private function checkClassReference(Name $name): void
    {
        $class = $name->toString();
        if (\in_array(strtolower($class), ['self', 'static', 'parent'], true)) {
            return;
        }
        foreach ($this->matchers['class_reference'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            $listed = self::listed($class, (array) ($matcher['classes'] ?? []));
            if ($listed === null) {
                foreach ((array) ($matcher['prefixes'] ?? []) as $prefix) {
                    if (stripos($class, (string) $prefix) === 0) {
                        $listed = $class;
                    }
                }
            }
            if ($listed !== null) {
                $this->hit($entry['rule'], $name, $listed);
            }
        }
    }

    /**
     * Class names referenced by a node (after name resolution): instantiation, static access, inheritance, type
     * declarations, catch, instanceof, imports and traits.
     *
     * @return list<Name>
     */
    private function classNamesOf(Node $node): array
    {
        if (!isset($this->matchers['class_reference'])) {
            return [];
        }
        $names = [];
        if ($node instanceof Expr\New_ || $node instanceof Expr\StaticCall || $node instanceof Expr\ClassConstFetch || $node instanceof Expr\StaticPropertyFetch || $node instanceof Expr\Instanceof_) {
            $names[] = $node->class;
        } elseif ($node instanceof Stmt\Catch_) {
            $names = $node->types;
        } elseif ($node instanceof Stmt\Class_) {
            $names = array_merge([$node->extends], $node->implements);
        } elseif ($node instanceof Stmt\Interface_) {
            $names = $node->extends;
        } elseif ($node instanceof Stmt\Enum_) {
            $names = $node->implements;
        } elseif ($node instanceof Stmt\TraitUse) {
            $names = $node->traits;
        } elseif ($node instanceof Node\Param || $node instanceof Stmt\Property) {
            $names = self::typeNames($node->type);
        } elseif ($node instanceof Node\FunctionLike) {
            $names = self::typeNames($node->getReturnType());
        } elseif ($node instanceof Stmt\Use_ && $node->type === Stmt\Use_::TYPE_NORMAL) {
            foreach ($node->uses as $use) {
                $names[] = $use->name;
            }
        } elseif ($node instanceof Stmt\GroupUse && $node->type === Stmt\Use_::TYPE_NORMAL) {
            foreach ($node->uses as $use) {
                if ($use->type === Stmt\Use_::TYPE_NORMAL || $use->type === Stmt\Use_::TYPE_UNKNOWN) {
                    $names[] = Name::concat($node->prefix, $use->name, $use->name->getAttributes());
                }
            }
        }

        return array_values(array_filter($names, static fn ($name): bool => $name instanceof Name));
    }

    /**
     * @return list<Name>
     */
    private static function typeNames(?Node $type): array
    {
        if ($type instanceof Name) {
            return [$type];
        }
        if ($type instanceof Node\NullableType) {
            return self::typeNames($type->type);
        }
        if ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
            $names = [];
            foreach ($type->types as $part) {
                $names = array_merge($names, self::typeNames($part));
            }

            return $names;
        }

        return [];
    }

    /**
     * @param list<string>|null $receivers
     * @param bool|list<string> $unknown   behaviour for an unknown receiver: true = report, false = skip, list = report
     *                                     these names only
     */
    private function receiverMatches(Expr $receiver, ?array $receivers, bool|array $unknown, string $method): bool
    {
        if ($receivers === null) {
            return true;
        }
        $type = $this->types->resolve($receiver);
        if ($type !== null) {
            return $this->index->isA($type, $receivers);
        }
        if (\is_array($unknown)) {
            return self::listed($method, $unknown) !== null;
        }

        return $unknown;
    }

    /**
     * @param array<Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder> $args
     * @param array<string, mixed>                                    $matcher
     */
    private function argumentsMatch(array $args, array $matcher): bool
    {
        $count = \count($args);
        if (isset($matcher['minArgs']) && $count < (int) $matcher['minArgs']) {
            return false;
        }
        if (isset($matcher['maxArgs']) && $count > (int) $matcher['maxArgs']) {
            return false;
        }
        if (isset($matcher['argString'])) {
            $value = self::argValue($args, (int) $matcher['argString']['index']);
            if (!$value instanceof String_ || !preg_match((string) $matcher['argString']['pattern'], $value->value)) {
                return false;
            }
        }
        if (isset($matcher['argStringIn'])) {
            $value = self::argValue($args, (int) $matcher['argStringIn']['index']);
            if (!$value instanceof String_ || !\in_array($value->value, (array) $matcher['argStringIn']['values'], true)) {
                return false;
            }
        }
        if (isset($matcher['argArrayKey'])) {
            $value = self::argValue($args, (int) $matcher['argArrayKey']['index']);
            if (!$value instanceof Expr\Array_) {
                return false;
            }
            $found = false;
            foreach ($value->items as $item) {
                if ($item !== null && $item->key instanceof String_ && preg_match((string) $matcher['argArrayKey']['pattern'], $item->key->value)) {
                    $found = true;
                }
            }
            if (!$found) {
                return false;
            }
        }
        if (isset($matcher['fetchMode']) || isset($matcher['fetchModeNot'])) {
            $mode = PdoFetchMode::canonical($args, fn (Name $name): string => (string) $this->types->className($name));
            if ($mode === null) {
                return false;
            }
            if (isset($matcher['fetchMode']) && !\in_array($mode, (array) $matcher['fetchMode'], true)) {
                return false;
            }
            if (isset($matcher['fetchModeNot']) && ($mode === '' || \in_array($mode, (array) $matcher['fetchModeNot'], true))) {
                return false;
            }
        }
        if (isset($matcher['argKind'])) {
            $value = self::argValue($args, (int) $matcher['argKind']['index']);
            $ok = match ((string) $matcher['argKind']['kind']) {
                'string' => $value instanceof String_ || $value instanceof Node\Scalar\InterpolatedString || $value instanceof Expr\BinaryOp\Concat,
                'literal_string' => $value instanceof String_,
                'array' => $value instanceof Expr\Array_,
                'list' => $value instanceof Expr\Array_ && $value->items !== [] && array_filter($value->items, static fn ($item): bool => $item !== null && $item->key !== null) === [],
                default => false,
            };
            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder> $args
     */
    private static function argValue(array $args, int $index): ?Expr
    {
        $arg = $args[$index] ?? null;

        return $arg instanceof Arg && $arg->name === null && !$arg->unpack ? $arg->value : null;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        return array_values(array_map('strval', array_filter((array) $value, 'is_scalar')));
    }

    /**
     * The entry of the list that equals the name (without case unless case-sensitive), "*" for a wildcard list, or null.
     *
     * @param array<mixed> $list
     */
    private static function listed(string $name, array $list, bool $caseSensitive = false): ?string
    {
        $name = ltrim($name, '\\');
        foreach ($list as $entry) {
            $entry = (string) $entry;
            if ($entry === '*') {
                return '*';
            }
            if ($caseSensitive ? $entry === $name : strcasecmp($entry, $name) === 0) {
                return $entry;
            }
        }

        return null;
    }

    private function hit(string $rule, Node $node, ?string $subject): void
    {
        $line = $node->getStartLine();
        $this->hits[$rule . ':' . $line . ':' . $subject] = ['rule' => $rule, 'line' => $line, 'subject' => $subject];
    }
}
