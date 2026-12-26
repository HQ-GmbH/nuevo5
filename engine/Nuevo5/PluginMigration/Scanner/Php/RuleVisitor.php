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
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Support\DiscardedCall;
use Nuevo5\PluginMigration\Support\NullArguments;
use Nuevo5\PluginMigration\Support\OptionalParameters;
use Nuevo5\PluginMigration\Support\PdoFetchMode;
use Nuevo5\PluginMigration\Support\ReceiverName;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use SplObjectStorage;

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
     * @var array<string, array{rule: string, line: int, subject: ?string, argument?: ?string}>
     */
    private array $hits = [];

    /**
     * Library classes used without being installed, by lower-case class name: keys of their hits.
     *
     * @var array<string, list<string>>
     */
    private array $missingClasses = [];

    /**
     * Lower-case names of classes that the file checks with class_exists() or interface_exists().
     *
     * @var array<string, true>
     */
    private array $guardedClasses = [];

    /**
     * Service IDs that the file reads from the container.
     *
     * @var array<string, true>
     */
    private array $requestedServices = [];

    /**
     * Lower-case names of classes that the code uses, apart from imports.
     *
     * @var array<string, true>
     */
    private array $usedClasses = [];

    /**
     * Imports reported only if the class is used in the code, or only if it is not.
     *
     * @var list<array{rule: string, name: Name, subject: string, used: bool}>
     */
    private array $imports = [];

    /**
     * Branches that never run in nuevo5.
     *
     * @var SplObjectStorage<Node, null>
     */
    private readonly SplObjectStorage $dead;

    private bool $strictTypes = false;

    /**
     * The call of the current statement if its value is not used and its argument has no side effects.
     */
    private ?Expr\FuncCall $discardedCall = null;

    private readonly ReturnTypeCheck $returnTypes;

    /**
     * @var list<Stmt\ClassLike>
     */
    private array $classes = [];

    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}> $matchers
     * @param list<string>                                             $valueServices services of the plugin that are no objects
     * @param Closure(string): bool|null                               $classExists   tells whether a library class is installed; null: not checked
     */
    public function __construct(
        array $matchers,
        private readonly TypeResolver $types,
        private readonly ClassIndex $index,
        private readonly string $file,
        private readonly Signatures $signatures,
        private readonly ValueTypes $values,
        private readonly array $valueServices = [],
        private readonly ?Closure $classExists = null,
        private readonly ?BranchCondition $branches = null,
    ) {
        $this->dead = new SplObjectStorage();
        $this->returnTypes = new ReturnTypeCheck($values, $index);
        foreach ($matchers as $entry) {
            $path = $entry['matcher']['path'] ?? null;
            if (\is_string($path) && !preg_match($path, $this->file)) {
                continue;
            }
            $this->matchers[(string) $entry['matcher']['type']][] = $entry;
        }
    }

    /**
     * @return list<array{rule: string, line: int, subject: ?string, argument?: ?string}>
     */
    public function hits(): array
    {
        $hits = $this->hits;
        foreach (array_intersect_key($this->missingClasses, $this->guardedClasses) as $keys) {
            $hits = array_diff_key($hits, array_flip($keys));
        }

        return array_values($hits);
    }

    /**
     * @return list<string>
     */
    public function requestedServices(): array
    {
        return array_map('strval', array_keys($this->requestedServices));
    }

    public function enterNode(Node $node): ?int
    {
        if ($this->dead->offsetExists($node)) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN;
        }
        if ($node instanceof Stmt\If_) {
            foreach ($this->branches?->deadNodes($node) ?? [] as $dead) {
                $this->dead->offsetSet($dead);
            }
        }
        if ($node instanceof Node\DeclareItem && $node->key->toLowerString() === 'strict_types') {
            $this->strictTypes = $node->value instanceof Node\Scalar\Int_ && $node->value->value === 1;
        }
        if ($node instanceof Stmt\ClassLike) {
            if ($node instanceof Stmt\Class_ && $node->namespacedName === null) {
                $this->nameAnonymousClass($node);
            }
            $this->types->enterClass($node);
            $this->values->enterClass($node);
            $this->classes[] = $node;
            if ($this->types->currentClass() !== null) {
                $this->signatures->addClass($this->types->currentClass(), $node, $this->types);
            }
            $this->checkClassLike($node);
        }
        if ($node instanceof Node\FunctionLike) {
            $this->types->enterFunction($node);
            $this->values->enterFunction($node);
            $this->checkParams($node);
        }
        if ($node instanceof Expr\Assign) {
            $this->types->assign($node);
        }
        if ($node instanceof Stmt\Catch_) {
            $this->types->catch($node);
        }
        if ($node instanceof Stmt\Foreach_) {
            $this->types->forget($node->keyVar, $node->valueVar);
        }
        if ($node instanceof Stmt\Expression) {
            $this->discardedCall = DiscardedCall::of($node);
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
            $this->checkClassReference($name, $node instanceof Stmt\Class_ && $name === $node->extends ? 'extends' : self::referenceContext($node));
        }
        $this->checkInstalledClasses($node);
        $this->checkAttributeType($node);

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($this->dead->offsetExists($node)) {
            return null;
        }
        if ($node instanceof Stmt\ClassMethod) {
            // On leaving: the types of properties and variables assigned in the method are known now
            $this->checkReturnType($node);
        }
        if ($node instanceof Node\FunctionLike) {
            $this->types->leaveFunction();
            $this->values->leaveFunction();
        }
        if ($node instanceof Stmt\ClassLike) {
            $this->types->leaveClass();
            $this->values->leaveClass();
            array_pop($this->classes);
        }

        return null;
    }

    public function afterTraverse(array $nodes): null
    {
        foreach ($this->imports as $import) {
            if ($import['used'] === isset($this->usedClasses[strtolower($import['subject'])])) {
                $this->hit($import['rule'], $import['name'], $import['subject']);
            }
        }

        return null;
    }

    private function checkMethodCall(Expr\MethodCall|Expr\NullsafeMethodCall $node): void
    {
        if (!$node->name instanceof Identifier) {
            return;
        }
        $method = $node->name->toString();
        $isContainer = strcasecmp($method, 'get') === 0 ? $this->isContainer($node->var) : null;
        if ($isContainer === true) {
            $this->collectRequestedService($node);
        }
        foreach ($this->matchers['method_call'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (isset($matcher['container']) && $isContainer !== ($matcher['container'] === 'known' ? true : null)) {
                continue;
            }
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
            if (isset($matcher['producedBy']) && !$this->isProducedBy($node->var, (array) $matcher['producedBy'])) {
                continue;
            }
            if (!empty($matcher['strictTypes']) && !$this->strictTypes) {
                continue;
            }
            if (!$this->argumentsMatch($node->getRawArgs(), $matcher)) {
                continue;
            }
            if ($canonical === '*') {
                $canonical = $method;
            }
            $service = isset($matcher['argStringIn']) ? self::argValue($node->getRawArgs(), (int) $matcher['argStringIn']['index']) : null;
            $argument = empty($matcher['receiverArgument']) ? null : ReceiverName::orOther($node->var);
            $this->hit($entry['rule'], $node, $canonical, $service instanceof String_ ? $service->value : $argument);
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

    /**
     * True for "$x->execute()" and the like if neither the type of the call nor the type of $x is known.
     *
     * @param array<mixed> $methods
     */
    private function isProducedBy(Expr $receiver, array $methods): bool
    {
        return ($receiver instanceof Expr\MethodCall || $receiver instanceof Expr\NullsafeMethodCall)
            && $receiver->name instanceof Identifier
            && self::listed($receiver->name->toString(), $methods) !== null
            && $this->types->resolve($receiver) === null
            && $this->types->resolve($receiver->var) === null;
    }

    /**
     * Type of an attribute column: third argument of CrudService::update(), or third entry of a list that starts with the
     * name of an attribute table.
     */
    private function checkAttributeType(Node $node): void
    {
        if (!isset($this->matchers['attribute_type'])) {
            return;
        }
        $values = [];
        $isAttribute = false;
        if ($node instanceof Expr\MethodCall && $node->name instanceof Identifier && $node->name->toLowerString() === 'update') {
            $values = array_map(fn (int $index): ?Expr => self::argValue($node->getRawArgs(), $index), [0, 1, 2]);
            $isAttribute = $this->receiverMatches($node->var, ['Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface'], false, 'update');
        } elseif ($node instanceof Expr\Array_ && \count($node->items) > 2) {
            $values = array_map(static fn (?Node\ArrayItem $item): ?Expr => $item === null || $item->key !== null || $item->unpack ? null : $item->value, \array_slice($node->items, 0, 3));
        }
        [$table, $column, $type] = $values + [null, null, null];
        $isAttribute = $isAttribute || ($table instanceof String_ && $column !== null && preg_match('/^s_\w+_attributes$/', $table->value));
        if (!$isAttribute || !$type instanceof String_) {
            return;
        }
        foreach ($this->matchers['attribute_type'] as $entry) {
            if (\in_array($type->value, (array) $entry['matcher']['names'], true)) {
                $this->hit($entry['rule'], $node, $type->value);
            }
        }
    }

    private function checkDecimalColumns(?Doc $doc, Node\Param|Stmt\Property $node): void
    {
        foreach ($this->matchers['decimal_column'] ?? [] as $entry) {
            foreach (DecimalColumns::find($doc, $node->attrGroups) as $line => $missing) {
                $this->hits[$entry['rule'] . ':' . $line] = ['rule' => $entry['rule'], 'line' => $line, 'subject' => implode(', ', $missing), 'argument' => implode(',', $missing)];
            }
        }
    }

    /**
     * "$processor($record)": the methods listed as __invoke.
     */
    private function checkInvocation(Expr $callee, Expr\FuncCall $node): void
    {
        foreach ($this->matchers['method_call'] ?? [] as $entry) {
            $matcher = $entry['matcher'];
            if (self::listed('__invoke', array_diff((array) $matcher['methods'], ['*'])) !== null
                && $this->receiverMatches($callee, $matcher['receiver'] ?? null, false, '__invoke')
                && $this->argumentsMatch($node->getRawArgs(), $matcher)) {
                $this->hit($entry['rule'], $node, '__invoke', empty($matcher['receiverArgument']) ? null : ReceiverName::orOther($callee));
            }
        }
    }

    private function checkFunctionCall(Expr\FuncCall $node): void
    {
        if ($node->name instanceof Expr) {
            $this->checkInvocation($node->name, $node);
        }
        if (!$node->name instanceof Name || \count($node->name->getParts()) !== 1) {
            return;
        }
        $function = $node->name->getLast();
        if (\in_array(strtolower($function), ['class_exists', 'interface_exists', 'trait_exists'], true)) {
            $class = self::argValue($node->getRawArgs(), 0);
            if ($class instanceof String_) {
                $this->guardedClasses[strtolower(ltrim($class->value, '\\'))] = true;
            } elseif ($class instanceof Expr\ClassConstFetch && $class->class instanceof Name) {
                $this->guardedClasses[strtolower((string) $this->types->className($class->class))] = true;
            }
        }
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
            if (self::listed($function, (array) ($matcher['except'] ?? [])) !== null) {
                continue;
            }
            $isDiscarded = $node === $this->discardedCall;
            if ((!empty($matcher['discarded']) && !$isDiscarded) || ($isDiscarded && self::listed($function, (array) ($matcher['unlessDiscarded'] ?? [])) !== null)) {
                continue;
            }
            if ($listed !== null && $this->argumentsMatch($node->getRawArgs(), $matcher)) {
                $this->hit($entry['rule'], $node, $listed);
            }
        }
        foreach (isset($this->matchers['null_argument']) && NullArguments::replacements($node) !== [] ? $this->matchers['null_argument'] : [] as $entry) {
            $this->hit($entry['rule'], $node, $function);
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
            if (isset($matcher['unlessMethod']) && $this->currentClassHas((string) $matcher['unlessMethod'])) {
                continue;
            }
            if (isset($matcher['returnsName']) && self::returnsName($node) !== (bool) $matcher['returnsName']) {
                continue;
            }
            $this->hit($entry['rule'], $node, $method);
        }
        if ($node->name->toLowerString() === 'getwhitelistedcsrfactions') {
            $this->checkCsrfWhitelist($node);
        }
        $this->checkDocblock($node->getDocComment(), 'method');
    }

    /**
     * True for a method that only returns a class name or another string.
     */
    private static function returnsName(Stmt\ClassMethod $node): bool
    {
        $statement = $node->stmts[0] ?? null;

        return \count($node->stmts ?? []) === 1 && $statement instanceof Stmt\Return_ && $node->params === []
            && ($statement->expr instanceof String_ || ($statement->expr instanceof Expr\ClassConstFetch && $statement->expr->name instanceof Identifier && $statement->expr->name->toLowerString() === 'class'));
    }

    private function currentClassHas(string $method): bool
    {
        $class = end($this->classes);

        return $class !== false && $class->getMethod($method) !== null;
    }

    /**
     * Names of writing actions in getWhitelistedCSRFActions().
     */
    private function checkCsrfWhitelist(Stmt\ClassMethod $node): void
    {
        foreach ($this->matchers['csrf_whitelist'] ?? [] as $entry) {
            foreach ((new NodeFinder())->findInstanceOf($node->stmts ?? [], Node\ArrayItem::class) as $item) {
                if ($item->value instanceof String_ && !$item->key instanceof String_ && preg_match((string) $entry['matcher']['pattern'], $item->value->value)) {
                    $this->hit($entry['rule'], $item, $item->value->value);
                }
            }
        }
    }

    /**
     * Anonymous classes get a name for the class index, so that methods they override are checked as well.
     */
    private function nameAnonymousClass(Stmt\Class_ $node): void
    {
        $name = 'class@anonymous:' . $this->file . ':' . $node->getStartFilePos();
        $node->namespacedName = new Name\FullyQualified($name);
        $this->index->add($name, array_values(array_filter(array_map(
            fn (Name $parent): string => (string) $this->types->className($parent),
            array_merge($node->extends === null ? [] : [$node->extends], $node->implements)
        ))));
    }

    private function checkEntityParent(Stmt\Class_ $node): void
    {
        $parent = $node->extends === null ? null : $this->types->className($node->extends);
        if ($parent === null || !isset($this->matchers['entity_parent']) || !ClassFacts::isEntity($node)) {
            return;
        }
        foreach ($this->matchers['entity_parent'] as $entry) {
            if ($this->index->isEntity($parent) || self::listed($parent, (array) $entry['matcher']['classes']) !== null) {
                $this->hit($entry['rule'], $node, $parent);
            }
        }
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
        $this->checkDecimalColumns($node->getDocComment(), $node);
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
        if ($node instanceof Stmt\Class_) {
            $this->checkEntityParent($node);
            foreach ($this->matchers['dynamic_property'] ?? [] as $entry) {
                $names = ClassFacts::undeclaredProperties($node);
                if ($names !== []) {
                    $this->hit($entry['rule'], $node, '$' . implode(', $', $names));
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
        foreach ($node->getParams() as $param) {
            if ($param->flags !== 0) {
                $this->checkDecimalColumns($param->getDocComment(), $param);
            }
        }
        foreach (isset($this->matchers['optional_before_required']) ? OptionalParameters::beforeRequired($node) : [] as $param) {
            foreach ($this->matchers['optional_before_required'] as $entry) {
                $this->hit($entry['rule'], $param, $param->var instanceof Expr\Variable && \is_string($param->var->name) ? '$' . $param->var->name : null);
            }
        }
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

    private function checkClassReference(Name $name, string $context): void
    {
        $class = $name->toString();
        if (\in_array(strtolower($class), ['self', 'static', 'parent'], true)) {
            return;
        }
        if ($context !== 'import') {
            $this->usedClasses[strtolower($class)] = true;
        }
        foreach ($this->matchers['class_reference'] ?? [] as $entry) {
            $contexts = $entry['matcher']['contexts'] ?? null;
            if (\is_array($contexts) && !\in_array($context, $contexts, true) && !(\in_array($context, ['extends', 'static'], true) && \in_array('code', $contexts, true))) {
                continue;
            }
            $listed = self::referenced($class, $entry['matcher']);
            if ($listed !== null && $context === 'import' && isset($entry['matcher']['importUsed'])) {
                $this->imports[] = ['rule' => $entry['rule'], 'name' => $name, 'subject' => $listed, 'used' => (bool) $entry['matcher']['importUsed']];
            } elseif ($listed !== null) {
                $this->hit($entry['rule'], $name, $listed);
            }
        }
    }

    /**
     * How a node uses a class name: "import", "catch", "instanceof", "type" (declaration), "new" or "code" (constants,
     * interfaces, traits). "extends" (parent class) and "static" (static call) belong to "code" as well.
     */
    private static function referenceContext(Node $node): string
    {
        return match (true) {
            $node instanceof Stmt\Use_, $node instanceof Stmt\GroupUse => 'import',
            $node instanceof Stmt\Catch_ => 'catch',
            $node instanceof Expr\Instanceof_ => 'instanceof',
            $node instanceof Expr\New_ => 'new',
            $node instanceof Expr\StaticCall => 'static',
            $node instanceof Node\Param, $node instanceof Stmt\Property, $node instanceof Node\FunctionLike => 'type',
            default => 'code',
        };
    }

    /**
     * @param array<string, mixed> $matcher
     */
    private static function referenced(string $class, array $matcher): ?string
    {
        $listed = self::listed($class, (array) ($matcher['classes'] ?? []));
        foreach ($listed === null ? (array) ($matcher['prefixes'] ?? []) : [] as $prefix) {
            if (stripos($class, (string) $prefix) === 0) {
                $listed = $class;
            }
        }

        return $listed;
    }

    /**
     * Classes of libraries that the code loads although they are not installed. Names that another rule reports, names
     * the plugin declares itself and names checked with class_exists() are left out.
     */
    private function checkInstalledClasses(Node $node): void
    {
        if ($this->classExists === null || !isset($this->matchers['library_class'])) {
            return;
        }
        $names = match (true) {
            $node instanceof Expr\New_, $node instanceof Expr\StaticCall, $node instanceof Expr\StaticPropertyFetch => [$node->class],
            $node instanceof Expr\ClassConstFetch => $node->name instanceof Identifier && $node->name->toLowerString() === 'class' ? [] : [$node->class],
            $node instanceof Stmt\Class_ => array_merge([$node->extends], $node->implements),
            $node instanceof Stmt\Interface_ => $node->extends,
            $node instanceof Stmt\TraitUse => $node->traits,
            default => [],
        };
        foreach ($names as $name) {
            $class = $name instanceof Name ? $this->types->className($name) : null;
            if ($class === null || $this->index->isDeclared($class)) {
                continue;
            }
            foreach ($this->matchers['library_class'] as $entry) {
                if (self::referenced($class, $entry['matcher']) === null || $this->isReportedReference($class) || ($this->classExists)($class)) {
                    continue;
                }
                $this->missingClasses[strtolower($class)][] = $this->hit($entry['rule'], $node, $class);
            }
        }
    }

    private function isReportedReference(string $class): bool
    {
        foreach ($this->matchers['class_reference'] ?? [] as $entry) {
            if (self::referenced($class, $entry['matcher']) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Methods that override a method with a native return type without declaring one themselves.
     */
    private function checkReturnType(Stmt\ClassMethod $node): void
    {
        $class = $this->types->currentClass();
        if ($class === null || !isset($this->matchers['return_type']) || $node->returnType !== null || $node->isPrivate()) {
            return;
        }
        $signature = $this->signatures->inheritedReturnType($class, $node->name->toString());
        if ($signature === null || $signature['type'] === '') {
            return;
        }
        $reported = [];
        foreach ($this->hits as $hit) {
            if ($hit['line'] === $node->getStartLine()) {
                $reported[$hit['rule']] = true;
            }
        }
        foreach ($this->matchers['class_method'] ?? [] as $entry) {
            // A more specific rule has reported the signature
            if (isset($reported[$entry['rule']])) {
                return;
            }
        }
        $safe = $this->returnTypes->canAdd($node, $class, $signature);
        foreach ($this->matchers['return_type'] as $entry) {
            $matcher = $entry['matcher'];
            if ((bool) $matcher['safe'] !== $safe || !$this->isListedOverride($node, $class, $matcher)) {
                continue;
            }
            $this->hit($entry['rule'], $node, $node->name->toString() . '(): ' . $signature['type'], $signature['type']);
        }
    }

    /**
     * @param array<string, mixed> $matcher
     */
    private function isListedOverride(Stmt\ClassMethod $node, string $class, array $matcher): bool
    {
        $method = $node->name->toString();
        if (isset($matcher['parents'])) {
            return self::listed($method, (array) $matcher['methods']) !== null && $this->index->isA($class, self::strings($matcher['parents']));
        }
        foreach ($this->matchers['return_type'] as $entry) {
            if (isset($entry['matcher']['parents']) && $this->isListedOverride($node, $class, $entry['matcher'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * True if the expression is certainly the service container, false if it is certainly something else, null if
     * unknown.
     */
    private function isContainer(Expr $expr): ?bool
    {
        $type = $this->types->resolve($expr);
        if ($type !== null) {
            if ($expr instanceof Expr\Variable && $expr->name === 'this') {
                return $this->index->isA($type, ['Enlight_Controller_Action', 'Symfony\Component\DependencyInjection\ContainerInterface']);
            }

            return $this->index->isA($type, ['Symfony\Component\DependencyInjection\ContainerInterface', 'Psr\Container\ContainerInterface'])
                && !$this->index->isA($type, ['Symfony\Component\DependencyInjection\ContainerBuilder']);
        }
        $name = $expr instanceof Expr\MethodCall || $expr instanceof Expr\PropertyFetch || $expr instanceof Expr\Variable ? $expr->name : null;
        $name = $name instanceof Identifier ? $name->toString() : $name;

        return \is_string($name) && \in_array(strtolower($name), ['container', 'getcontainer'], true) ? true : null;
    }

    private function collectRequestedService(Expr\MethodCall|Expr\NullsafeMethodCall $node): void
    {
        $id = self::argValue($node->getRawArgs(), 0);
        if ($id instanceof String_) {
            $this->requestedServices[$id->value] = true;
        } elseif ($id instanceof Expr\ClassConstFetch && $id->class instanceof Name && $id->name instanceof Identifier && $id->name->toLowerString() === 'class') {
            $this->requestedServices[(string) $this->types->className($id->class)] = true;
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
        } elseif ($node instanceof Stmt\GroupUse && \in_array($node->type, [Stmt\Use_::TYPE_NORMAL, Stmt\Use_::TYPE_UNKNOWN], true)) {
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
            $values = array_merge((array) $matcher['argStringIn']['values'], empty($matcher['argStringIn']['pluginServices']) ? [] : $this->valueServices);
            if (!$value instanceof String_ || !\in_array($value->value, $values, true)) {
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
                'string' => $value !== null && $this->values->isString($value),
                'unknown' => $value !== null && $this->values->mayBeString($value),
                'literal_string' => $value instanceof String_,
                'non_string_scalar' => $value !== null && $this->values->isNonStringScalar($value),
                'array_value' => $value !== null && $this->values->isArray($value),
                'array' => $value instanceof Expr\Array_,
                'throwable' => $value instanceof Expr\Variable && $this->isThrowable($value),
                'list' => $value instanceof Expr\Array_ && $value->items !== [] && array_filter($value->items, static fn ($item): bool => $item !== null && $item->key !== null) === [],
                default => false,
            };
            if (!$ok) {
                return false;
            }
        }
        if (isset($matcher['money']) && !self::isMoney($args, $matcher['money'])) {
            return false;
        }

        return true;
    }

    private function isThrowable(Expr\Variable $variable): bool
    {
        $type = $this->types->resolve($variable);

        return $type !== null && ($this->index->isA($type, ['Throwable', 'Exception', 'Error']) || preg_match('/(?:Exception|Error)$/', $type) === 1);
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
     * Guesses from the names in the first argument (variables, properties, methods, array keys) whether a money amount is
     * rounded; without such a name only two decimal places count, unless a name speaks of something else.
     *
     * @param array<Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder> $args
     * @param array{names: string, otherNames: string}                $names regular expressions
     */
    private static function isMoney(array $args, array $names): bool
    {
        $value = self::argValue($args, 0);
        if ($value === null) {
            return false;
        }
        $found = [];
        foreach ((new NodeFinder())->find($value, static fn (Node $node): bool => $node instanceof Expr\Variable || $node instanceof Identifier || $node instanceof String_) as $node) {
            $name = $node instanceof String_ ? $node->value : ($node instanceof Expr\Variable || $node instanceof Identifier ? $node->name : '');
            if (\is_string($name)) {
                $found[] = $name;
            }
        }
        $text = implode(' ', $found);
        if (preg_match($names['names'], $text)) {
            return true;
        }
        $precision = self::argValue($args, 1);

        return $precision instanceof Node\Scalar\Int_ && $precision->value === 2 && !preg_match($names['otherNames'], $text);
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

    /**
     * @param string|null $argument value the fixer of the rule needs (e.g. the return type)
     */
    private function hit(string $rule, Node $node, ?string $subject, ?string $argument = null): string
    {
        $line = $node->getStartLine();
        $key = $rule . ':' . $line . ':' . $subject;
        // The same finding twice on a line, e.g. get('a') and get('b')
        $argument = Finding::joinArguments($this->hits[$key]['argument'] ?? null, $argument);
        $this->hits[$key] = ['rule' => $rule, 'line' => $line, 'subject' => $subject, 'argument' => $argument];

        return $key;
    }
}
