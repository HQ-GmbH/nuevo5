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
use PhpParser\Node\Name;
use PhpParser\NodeVisitor;

/**
 * "new DBALException(…)" → "new \Doctrine\DBAL\Exception\InvalidArgumentException(…)". Doctrine\DBAL\Exception is an
 * interface since DBAL 4; this class implements it, so every catch block for the exceptions of DBAL still takes it.
 */
final class DbalExceptionNewFixer implements Fixer
{
    private const OLD = ['Doctrine\DBAL\DBALException', 'Doctrine\DBAL\Exception'];

    public const REPLACEMENT = 'Doctrine\DBAL\Exception\InvalidArgumentException';

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, self::OLD, self::REPLACEMENT) extends LineVisitor {
            /**
             * @param array<int, string|true> $lines
             * @param list<string>            $old
             */
            public function __construct(array $lines, private readonly array $old, private readonly string $replacement)
            {
                parent::__construct($lines);
            }

            // On entering: the visitor for the imports and type declarations has not seen the name yet
            public function enterNode(Node $node): null
            {
                if ($node instanceof Expr\New_ && $node->class instanceof Name && $this->onFindingLine($node)
                    && \in_array(self::resolvedName($node->class), $this->old, true)) {
                    $node->class = new Name\FullyQualified($this->replacement);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
