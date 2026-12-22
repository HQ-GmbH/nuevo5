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

namespace Nuevo5\PluginMigration\Fix\Fixer;

use Nuevo5\PluginMigration\Fix\FixContext;
use Nuevo5\PluginMigration\Scanner\Php\ReturnTypeCheck;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Adds the native return type of the overridden method (argument of the finding). The rule only reports methods whose
 * returned values fit (Nuevo5\PluginMigration\Scanner\Php\ReturnTypeCheck); returns are only rewritten where the value
 * was ignored: values of void methods, and missing values, null and booleans in execute() of a console command.
 */
final class ReturnTypeFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): ?Node
            {
                if (!$node instanceof Stmt\ClassMethod || $node->returnType !== null) {
                    return null;
                }
                $type = $this->argument($node);
                if ($type === null) {
                    return null;
                }
                $node->returnType = self::typeNode($type);
                $isCommand = ReturnTypeCheck::isCommandExecute($node, $type);
                if ($node->stmts !== null && ($type === 'void' || $isCommand)) {
                    $node->stmts = self::rewriteReturns($node->stmts, $isCommand);
                    if ($isCommand && !ReturnTypeCheck::endsWithValue($node->stmts)) {
                        $node->stmts[] = new Stmt\Return_(new Node\Scalar\Int_(0));
                    }
                }
                ++$this->changes;

                return $node;
            }

            private static function typeNode(string $type): Identifier|Name|Node\NullableType|Node\UnionType
            {
                $single = static fn (string $name): Identifier|Name => match (true) {
                    \in_array($name, ['int', 'float', 'string', 'bool', 'array', 'mixed', 'void', 'iterable', 'callable', 'object', 'null', 'false', 'true'], true) => new Identifier($name),
                    $name === 'static' => new Name('static'),
                    default => new Name\FullyQualified($name),
                };
                if (str_starts_with($type, '?')) {
                    return new Node\NullableType($single(substr($type, 1)));
                }
                $parts = array_map($single, explode('|', $type));

                return \count($parts) === 1 ? $parts[0] : new Node\UnionType($parts);
            }

            /**
             * @param array<Stmt> $statements
             *
             * @return array<Stmt>
             */
            private static function rewriteReturns(array $statements, bool $isCommand): array
            {
                $visitor = new class($isCommand) extends NodeVisitorAbstract {
                    public function __construct(private readonly bool $isCommand)
                    {
                    }

                    public function enterNode(Node $node): ?int
                    {
                        return $node instanceof Node\FunctionLike || $node instanceof Stmt\ClassLike ? NodeVisitor::DONT_TRAVERSE_CHILDREN : null;
                    }

                    /**
                     * @return Node|list<Node>|null
                     */
                    public function leaveNode(Node $node): Node|array|null
                    {
                        if (!$node instanceof Stmt\Return_) {
                            return null;
                        }
                        $isConstant = $node->expr instanceof Expr\ConstFetch && \in_array($node->expr->name->toLowerString(), ['null', 'true', 'false'], true);
                        if ($this->isCommand) {
                            if ($node->expr === null || $isConstant) {
                                $node->expr = new Node\Scalar\Int_(0);
                            }

                            return $node;
                        }
                        if ($node->expr === null) {
                            return null;
                        }
                        if ($isConstant || $node->expr instanceof Expr\Variable || $node->expr instanceof Node\Scalar) {
                            $node->expr = null;

                            return $node;
                        }

                        return [new Stmt\Expression($node->expr, ['comments' => $node->getComments()]), new Stmt\Return_()];
                    }
                };

                return array_values(array_filter(
                    (new NodeTraverser($visitor))->traverse($statements),
                    static fn (Node $node): bool => $node instanceof Stmt
                ));
            }
        };
    }
}
