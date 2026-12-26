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

use Nuevo5\PluginMigration\Support\ReceiverName;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

/**
 * Base visitor of the fixers: limits changes to the lines with findings and counts the changes.
 */
abstract class LineVisitor extends NodeVisitorAbstract
{
    public int $changes = 0;

    /**
     * @param array<int, string|true> $lines
     */
    public function __construct(private readonly array $lines)
    {
    }

    protected function onFindingLine(Node $node): bool
    {
        return isset($this->lines[$node->getStartLine()]);
    }

    /**
     * Argument of the finding on the line of the node (e.g. the return type to add), null if there is none or if the
     * findings on the line have different arguments.
     */
    protected function argument(Node $node): ?string
    {
        $arguments = $this->arguments($node);

        return \count($arguments) === 1 ? $arguments[0] : null;
    }

    /**
     * Arguments of all findings on the line of the node.
     *
     * @return list<string>
     */
    protected function arguments(Node $node): array
    {
        $argument = $this->lines[$node->getStartLine()] ?? null;

        return \is_string($argument) ? explode("\n", $argument) : [];
    }

    /**
     * True if a finding on the line of the call names this receiver: other calls of a method with the same name stay.
     */
    protected function isReportedReceiver(Node $call, Node\Expr $receiver): bool
    {
        return \in_array(ReceiverName::orOther($receiver), $this->arguments($call), true);
    }

    /**
     * Fully qualified name of a class name node (name resolver with replaceNodes = false).
     */
    protected static function resolvedName(Node\Name $name): string
    {
        $resolved = $name->getAttribute('resolvedName');

        return $resolved instanceof Node\Name ? $resolved->toString() : $name->toString();
    }
}
