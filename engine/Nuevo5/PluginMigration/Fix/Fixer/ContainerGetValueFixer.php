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
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitor;

/**
 * Reads services that are no objects with getValue() instead of get(); the argument of a finding is the service ID.
 * "$this->get()" of a controller becomes "$this->container->getValue()", controllers have no getValue().
 */
final class ContainerGetValueFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): ?Node
            {
                if (!$node instanceof Expr\MethodCall || !$node->name instanceof Node\Identifier || $node->name->toLowerString() !== 'get') {
                    return null;
                }
                $id = $node->args[0] ?? null;
                if (!$id instanceof Node\Arg || !$id->value instanceof String_ || !\in_array($id->value->value, $this->arguments($node), true)) {
                    return null;
                }
                $node->name = new Node\Identifier('getValue');
                if ($node->var instanceof Expr\Variable && $node->var->name === 'this') {
                    $node->var = new Expr\PropertyFetch($node->var, 'container');
                }
                ++$this->changes;

                return $node;
            }
        };
    }
}
