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
use PhpParser\NodeVisitor;

/**
 * php83-get-class-without-argument: "get_class()" → "self::class" (both name the class that declares the method).
 */
final class GetClassFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            private int $classDepth = 0;

            public function enterNode(Node $node): null
            {
                if ($node instanceof Node\Stmt\ClassLike) {
                    ++$this->classDepth;
                }

                return null;
            }

            public function leaveNode(Node $node): ?Node
            {
                if ($node instanceof Node\Stmt\ClassLike) {
                    --$this->classDepth;

                    return null;
                }
                if ($this->classDepth > 0 && $node instanceof Expr\FuncCall && $node->name instanceof Node\Name
                    && $node->name->toLowerString() === 'get_class' && $node->getRawArgs() === [] && $this->onFindingLine($node)) {
                    ++$this->changes;

                    return new Expr\ClassConstFetch(new Node\Name('self'), 'class');
                }

                return null;
            }
        };
    }
}
