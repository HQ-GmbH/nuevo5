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
 * Renames methods whose names other classes have as well, e.g. getEntity() or getException(): only calls on the receiver
 * that the finding names are changed.
 */
final class ReceiverRenameFixer implements Fixer
{
    /**
     * @param array<string, string> $methods old name in lower case => new name
     */
    public function __construct(private readonly array $methods)
    {
    }

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, $this->methods) extends LineVisitor {
            /**
             * @param array<int, string|true> $lines
             * @param array<string, string>   $methods
             */
            public function __construct(array $lines, private readonly array $methods)
            {
                parent::__construct($lines);
            }

            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Identifier) {
                    return null;
                }
                $new = $this->methods[$node->name->toLowerString()] ?? null;
                if ($new !== null && $this->isReportedReceiver($node, $node->var)) {
                    $node->name = new Identifier($new);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
