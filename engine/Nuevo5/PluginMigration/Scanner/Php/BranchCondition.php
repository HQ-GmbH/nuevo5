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
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;

/**
 * Finds the branches of an if statement that never run in nuevo5, e.g. code for Shopware before 5.7. Only conditions
 * with a certain result count: version_compare() of the Shopware version with a literal, assertMinimumVersion() of a
 * legacy bootstrap and class_exists()/interface_exists() of an existing core class, joined with "!", "&&" and "||".
 * Everything else is unknown, and its branches are checked as usual.
 */
final class BranchCondition
{
    /**
     * Without Shopware_Plugins_*: a plugin that is active in this shop may be missing in another one.
     */
    private const CORE_CLASS = '/^(Shopware\\\\|Shopware_(?!Plugins_)|Enlight_)/i';

    private const OPERATORS = ['<', 'lt', '<=', 'le', '>', 'gt', '>=', 'ge', '==', 'eq', '!=', '<>', 'ne'];

    /**
     * @param string|null                $shopwareVersion version that the shop reports to plugins; null: unknown (a checkout
     *                                                    without release information)
     * @param Closure(string): bool|null $classExists     tells whether a class exists in the shop; null: not checked
     */
    public function __construct(
        private readonly TypeResolver $types,
        private readonly ClassIndex $index,
        private readonly ?string $shopwareVersion,
        private readonly ?Closure $classExists,
    ) {
    }

    /**
     * @return list<Node> statements and branches that never run
     */
    public function deadNodes(Stmt\If_ $if): array
    {
        $dead = [];
        $branches = array_merge([[$if->cond, $if->stmts, null]], array_map(static fn (Stmt\ElseIf_ $branch): array => [$branch->cond, $branch->stmts, $branch], $if->elseifs));
        $taken = false;
        foreach ($branches as [$condition, $statements, $node]) {
            if ($taken) {
                $dead[] = $node;
                continue;
            }
            $value = $this->value($condition);
            $taken = $value === true;
            if ($value === false) {
                $dead = array_merge($dead, $statements);
            }
        }
        if ($taken) {
            $dead[] = $if->else;
        }

        return array_values(array_filter($dead, static fn (?Node $node): bool => $node !== null));
    }

    private function value(Expr $expr): ?bool
    {
        if ($expr instanceof Expr\BooleanNot) {
            $value = $this->value($expr->expr);

            return $value === null ? null : !$value;
        }
        if ($expr instanceof Expr\BinaryOp\BooleanAnd || $expr instanceof Expr\BinaryOp\BooleanOr) {
            $decisive = $expr instanceof Expr\BinaryOp\BooleanOr;
            $values = [$this->value($expr->left), $this->value($expr->right)];
            if (\in_array($decisive, $values, true)) {
                return $decisive;
            }

            return \in_array(null, $values, true) ? null : !$decisive;
        }
        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Name) {
            $args = self::args($expr->getRawArgs());

            return match (strtolower($expr->name->getLast())) {
                'version_compare' => \count($args) === 3 && $this->isShopwareVersion($args[0]) ? $this->compare($args[1], $args[2]) : null,
                'class_exists', 'interface_exists' => $this->coreClassExists($args),
                default => null,
            };
        }
        if ($expr instanceof Expr\MethodCall && $expr->name instanceof Identifier && $expr->name->toLowerString() === 'assertminimumversion') {
            $args = self::args($expr->getRawArgs());
            $class = $this->types->resolve($expr->var);

            return \count($args) === 1 && $class !== null && $this->index->isA($class, ['Shopware_Components_Plugin_Bootstrap'])
                ? $this->compare($args[0], new String_('>='))
                : null;
        }

        return null;
    }

    private function compare(Expr $version, Expr $operator): ?bool
    {
        if ($this->shopwareVersion === null || !$version instanceof String_ || !$operator instanceof String_ || !\in_array($operator->value, self::OPERATORS, true)) {
            return null;
        }

        return version_compare($this->shopwareVersion, $version->value, $operator->value);
    }

    /**
     * True for the expressions that read the Shopware version: Config()->get('version'), Config()->version,
     * getParameter('shopware.release.version').
     */
    private function isShopwareVersion(Expr $expr): bool
    {
        if ($expr instanceof Expr\PropertyFetch) {
            return $expr->name instanceof Identifier && $expr->name->toString() === 'version' && self::isShopConfig($expr->var);
        }
        if (!$expr instanceof Expr\MethodCall || !$expr->name instanceof Identifier) {
            return false;
        }
        $id = self::args($expr->getRawArgs())[0] ?? null;
        if (!$id instanceof String_) {
            return false;
        }

        return match ($expr->name->toLowerString()) {
            'get' => $id->value === 'version' && self::isShopConfig($expr->var),
            'getparameter' => $id->value === 'shopware.release.version',
            default => false,
        };
    }

    private static function isShopConfig(Expr $expr): bool
    {
        if (!$expr instanceof Expr\MethodCall || !$expr->name instanceof Identifier) {
            return false;
        }
        if ($expr->name->toLowerString() === 'config') {
            return $expr->var instanceof Expr\FuncCall && $expr->var->name instanceof Name && $expr->var->name->getLast() === 'Shopware';
        }
        $id = self::args($expr->getRawArgs())[0] ?? null;

        return $expr->name->toLowerString() === 'get' && $id instanceof String_ && $id->value === 'config';
    }

    /**
     * True if the class exists; a class that does not exist now is unknown (another plugin may declare it).
     *
     * @param list<Expr> $args
     */
    private function coreClassExists(array $args): ?bool
    {
        $class = \count($args) === 1 ? $args[0] : null;
        $name = match (true) {
            $class instanceof String_ => ltrim($class->value, '\\'),
            $class instanceof Expr\ClassConstFetch && $class->class instanceof Name && $class->name instanceof Identifier && $class->name->toLowerString() === 'class' => (string) $this->types->className($class->class),
            default => '',
        };

        return $this->classExists !== null && preg_match(self::CORE_CLASS, $name) && ($this->classExists)($name) ? true : null;
    }

    /**
     * Values of the arguments; empty if one of them is named or unpacked.
     *
     * @param array<Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder> $args
     *
     * @return list<Expr>
     */
    private static function args(array $args): array
    {
        $values = [];
        foreach ($args as $arg) {
            if (!$arg instanceof Arg || $arg->name !== null || $arg->unpack) {
                return [];
            }
            $values[] = $arg->value;
        }

        return $values;
    }
}
