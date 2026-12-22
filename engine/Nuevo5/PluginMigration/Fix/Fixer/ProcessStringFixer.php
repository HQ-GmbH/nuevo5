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
 * "new Process($string, …)" → "Process::fromShellCommandline($string, …)": same behaviour (a shell runs the command).
 */
final class ProcessStringFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): ?Node
            {
                if (!$node instanceof Expr\New_ || !$this->onFindingLine($node) || !$node->class instanceof Node\Name
                    || self::resolvedName($node->class) !== 'Symfony\Component\Process\Process'
                    || $node->args === [] || \count($node->args) > 5 || ($node->args[0] instanceof Node\Arg && $node->args[0]->value instanceof Expr\Array_)) {
                    return null;
                }
                ++$this->changes;

                return new Expr\StaticCall($node->class, 'fromShellCommandline', $node->args);
            }
        };
    }
}
