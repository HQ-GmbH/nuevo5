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
use Nuevo5\PluginMigration\Support\DiscardedCall;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitor;

/**
 * php-functions-without-effect: removes statements like "curl_close($handle);". Comments of the statement stay.
 */
final class DiscardedCallFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): Node|int|null
            {
                if (!$node instanceof Stmt\Expression || !$this->onFindingLine($node)) {
                    return null;
                }
                $call = DiscardedCall::of($node);
                if ($call === null || !\in_array($call->name instanceof Node\Name ? $call->name->toLowerString() : '', DiscardedCall::WITHOUT_EFFECT, true)) {
                    return null;
                }
                ++$this->changes;

                return $node->getComments() === [] ? NodeVisitor::REMOVE_NODE : new Stmt\Nop(['comments' => $node->getComments()]);
            }
        };
    }
}
