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
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitor;

/**
 * "implode($array, ',')" → "implode(',', $array)".
 */
final class ImplodeOrderFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): ?Node
            {
                if (!$node instanceof Expr\FuncCall || !$this->onFindingLine($node) || !$node->name instanceof Node\Name
                    || !\in_array($node->name->toLowerString(), ['implode', 'join'], true) || \count($node->args) !== 2) {
                    return null;
                }
                [$first, $second] = $node->args;
                if (!$first instanceof Arg || !$second instanceof Arg || !$second->value instanceof String_ || $first->value instanceof String_
                    || $first->name !== null || $second->name !== null || $first->unpack) {
                    return null;
                }
                $node->args = [$second, $first];
                ++$this->changes;

                return $node;
            }
        };
    }
}
