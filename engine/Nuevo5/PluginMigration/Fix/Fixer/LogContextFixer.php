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
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitor;

/**
 * psr3-exception-context: "$logger->error($message, $exception)" → "$logger->error($message, ['exception' =>
 * $exception])", as PSR-3 names it.
 */
final class LogContextFixer implements Fixer
{
    public const METHODS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Identifier
                    || !\in_array($node->name->toLowerString(), LogContextFixer::METHODS, true) || !$this->isReportedReceiver($node, $node->var)) {
                    return null;
                }
                $arg = $node->args[1] ?? null;
                if ($arg instanceof Arg && $arg->value instanceof Expr\Variable) {
                    $arg->value = new Expr\Array_([new Node\ArrayItem($arg->value, new String_('exception'))], ['kind' => Expr\Array_::KIND_SHORT]);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
