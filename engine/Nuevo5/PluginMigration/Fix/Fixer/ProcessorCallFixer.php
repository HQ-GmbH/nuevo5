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

use Nuevo5\Components\Log\LogRecordFactory;
use Nuevo5\PluginMigration\Fix\FixContext;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeVisitor;

/**
 * monolog-processor-array-call: "$processor($record)" with an array → "$processor(LogRecordFactory::fromArray($record))
 * ->toArray()". The processor is still called from the same place, which the IntrospectionProcessor needs.
 */
final class ProcessorCallFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): ?Node
            {
                $processor = match (true) {
                    $node instanceof Expr\MethodCall && $node->name instanceof Identifier && $node->name->toLowerString() === '__invoke' => $node->var,
                    $node instanceof Expr\FuncCall && $node->name instanceof Expr => $node->name,
                    default => null,
                };
                if ($processor === null || !($node instanceof Expr\CallLike) || !$this->isReportedReceiver($node, $processor) || \count($node->getRawArgs()) !== 1 || !$node->getRawArgs()[0] instanceof Arg) {
                    return null;
                }
                $record = $node->getRawArgs()[0];
                $record->value = new Expr\StaticCall(new Name\FullyQualified(LogRecordFactory::class), 'fromArray', [new Arg($record->value)]);
                ++$this->changes;

                return new Expr\MethodCall($node, 'toArray');
            }
        };
    }
}
