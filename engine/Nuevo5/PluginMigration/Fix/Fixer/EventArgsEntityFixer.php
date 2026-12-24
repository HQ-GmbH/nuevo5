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
use Nuevo5\PluginMigration\Support\ReceiverName;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\NodeVisitor;

/**
 * getEntity() → getObject() and getEntityManager() → getObjectManager() of Doctrine event arguments. Models often have a
 * getEntity() of their own, so only calls on the receiver named by the finding are changed.
 */
final class EventArgsEntityFixer implements Fixer
{
    public const METHODS = ['getentity' => 'getObject', 'getentitymanager' => 'getObjectManager'];

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Identifier) {
                    return null;
                }
                $new = EventArgsEntityFixer::METHODS[$node->name->toLowerString()] ?? null;
                if ($new !== null && $this->onFindingLine($node) && \in_array(ReceiverName::of($node->var), $this->arguments($node), true)) {
                    $node->name = new Identifier($new);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
