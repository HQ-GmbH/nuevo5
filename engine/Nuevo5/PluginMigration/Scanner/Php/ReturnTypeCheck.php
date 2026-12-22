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
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Decides whether a missing native return type can be added to a method without changing what it does: every path must
 * return a value of that type, and nothing may be guessed.
 */
final class ReturnTypeCheck
{
    private const CONSOLE_COMMAND = 'Symfony\Component\Console\Command\Command';

    public function __construct(private readonly ValueTypes $values, private readonly ClassIndex $index)
    {
    }

    /**
     * @param array{owner: string, parameters: int, type: string} $signature signature of the overridden method
     */
    public function canAdd(Stmt\ClassMethod $method, string $class, array $signature): bool
    {
        if (\count($method->params) < $signature['parameters'] && !self::isVariadic($method)) {
            return false;
        }
        $returns = self::returns($method);
        if ($returns === null) {
            return false;
        }
        $type = $signature['type'];
        if ($type === 'void') {
            // The fixer turns "return $value;" into "$value; return;": nobody can use the value of a void method.
            return true;
        }
        if ($type === 'never') {
            return false;
        }
        $isCommand = self::isCommandExecute($method, $type) && $this->index->isA($class, [self::CONSOLE_COMMAND]);
        foreach ($returns as $return) {
            if ($return->expr === null) {
                if (!$isCommand) {
                    return false;
                }
                continue;
            }
            if (!$this->values->fits($return->expr, $type)
                && !$this->values->delegates($return->expr, $method->name->toString(), $signature['owner'])
                && !($isCommand && $this->isExitCodeZero($return->expr))) {
                return false;
            }
        }

        return $isCommand || ($method->stmts === null || self::endsWithValue($method->stmts));
    }

    /**
     * True for execute() of a console command: Symfony used to treat a missing value, null and booleans as exit code 0 or
     * cast them; the fixer writes the number.
     */
    public static function isCommandExecute(Stmt\ClassMethod $method, string $type): bool
    {
        return $type === 'int' && $method->name->toLowerString() === 'execute';
    }

    /**
     * The return statements of the method itself, without nested functions; null for a generator.
     *
     * @return list<Stmt\Return_>|null
     */
    public static function returns(Stmt\ClassMethod $method): ?array
    {
        $visitor = new class() extends NodeVisitorAbstract {
            /**
             * @var list<Stmt\Return_>
             */
            public array $returns = [];

            public bool $generator = false;

            public function enterNode(Node $node): ?int
            {
                if ($node instanceof Node\FunctionLike || $node instanceof Stmt\ClassLike) {
                    return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                }
                if ($node instanceof Expr\Yield_ || $node instanceof Expr\YieldFrom) {
                    $this->generator = true;
                }
                if ($node instanceof Stmt\Return_) {
                    $this->returns[] = $node;
                }

                return null;
            }
        };
        (new NodeTraverser($visitor))->traverse($method->stmts ?? []);

        return $visitor->generator ? null : $visitor->returns;
    }

    /**
     * True if the end of the statements cannot be reached.
     *
     * @param array<Stmt> $statements
     */
    public static function endsWithValue(array $statements): bool
    {
        $statements = array_values(array_filter($statements, static fn (Stmt $statement): bool => !$statement instanceof Stmt\Nop));
        $last = end($statements);
        if ($last instanceof Stmt\Return_) {
            return true;
        }
        if ($last instanceof Stmt\Expression) {
            return $last->expr instanceof Expr\Throw_ || $last->expr instanceof Expr\Exit_;
        }
        if ($last instanceof Stmt\Block) {
            return self::endsWithValue($last->stmts);
        }
        if ($last instanceof Stmt\If_) {
            if ($last->else === null || !self::endsWithValue($last->stmts) || !self::endsWithValue($last->else->stmts)) {
                return false;
            }
            foreach ($last->elseifs as $elseif) {
                if (!self::endsWithValue($elseif->stmts)) {
                    return false;
                }
            }

            return true;
        }
        if ($last instanceof Stmt\TryCatch) {
            if ($last->finally !== null && self::endsWithValue($last->finally->stmts)) {
                return true;
            }
            foreach ($last->catches as $catch) {
                if (!self::endsWithValue($catch->stmts)) {
                    return false;
                }
            }

            return self::endsWithValue($last->stmts);
        }

        return false;
    }

    private function isExitCodeZero(Expr $expr): bool
    {
        return $expr instanceof Expr\ConstFetch && \in_array($expr->name->toLowerString(), ['null', 'true', 'false'], true);
    }

    private static function isVariadic(Stmt\ClassMethod $method): bool
    {
        $last = end($method->params);

        return $last instanceof Node\Param && $last->variadic;
    }
}
