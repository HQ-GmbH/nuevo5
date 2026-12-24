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
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitor;

/**
 * "getMetadataCacheImpl()" (also query and result cache) → "getDoctrineCache()" of the Doctrine configuration of
 * Shopware. The new method may return null, so calls on the result get the nullsafe operator, directly and on the
 * variable the result is assigned to in the same function.
 */
final class DoctrineCacheFixer implements Fixer
{
    public const METHODS = ['getmetadatacacheimpl', 'getquerycacheimpl', 'getresultcacheimpl'];

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            /**
             * @var list<array<string, true>> names of the variables with the cache, by function
             */
            private array $scopes = [[]];

            public function enterNode(Node $node): null
            {
                if ($node instanceof Node\FunctionLike) {
                    $this->scopes[] = [];
                }

                return null;
            }

            public function leaveNode(Node $node): ?Node
            {
                if ($node instanceof Node\FunctionLike) {
                    array_pop($this->scopes);

                    return null;
                }
                $scope = array_key_last($this->scopes);
                if ($node instanceof Expr\Assign && $node->var instanceof Expr\Variable && \is_string($node->var->name) && $scope !== null) {
                    if (self::isCache($node->expr)) {
                        $this->scopes[$scope][$node->var->name] = true;
                    } else {
                        unset($this->scopes[$scope][$node->var->name]);
                    }

                    return null;
                }
                if (!$node instanceof Expr\MethodCall) {
                    return null;
                }
                if ($node->name instanceof Identifier && \in_array($node->name->toLowerString(), DoctrineCacheFixer::METHODS, true) && $this->onFindingLine($node)) {
                    $node->name = new Identifier('getDoctrineCache');
                    ++$this->changes;

                    return null;
                }
                if (self::isCache($node->var) || ($node->var instanceof Expr\Variable && \is_string($node->var->name) && isset($this->scopes[$scope ?? 0][$node->var->name]))) {
                    ++$this->changes;

                    return new Expr\NullsafeMethodCall($node->var, $node->name, $node->args);
                }

                return null;
            }

            private static function isCache(Expr $expr): bool
            {
                return $expr instanceof Expr\MethodCall && $expr->name instanceof Identifier && $expr->name->toString() === 'getDoctrineCache';
            }
        };
    }
}
