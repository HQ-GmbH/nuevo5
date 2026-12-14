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
 * zend-db-select-order-expression: wraps a sort or group expression with a function call in Zend_Db_Expr
 * ("->order('RAND()')" → "->order(new \Zend_Db_Expr('RAND()'))"), as zf1-future expects.
 */
final class ZendDbExprFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!$node instanceof Expr\MethodCall || !$node->name instanceof Node\Identifier || !$this->onFindingLine($node)) {
                    return null;
                }
                $index = match ($node->name->toLowerString()) {
                    'order', 'group' => 0,
                    'fetchall', 'fetchrow' => 1,
                    default => null,
                };
                $args = $node->getRawArgs();
                if ($index === null || !isset($args[$index]) || !$args[$index] instanceof Node\Arg) {
                    return null;
                }
                $value = $args[$index]->value;
                if ($value instanceof String_ && preg_match('/^\s*[A-Za-z_]\w*\s*\(.*\)\s*(ASC|DESC)?\s*$/is', $value->value)) {
                    $args[$index]->value = new Expr\New_(new Node\Name\FullyQualified('Zend_Db_Expr'), [new Node\Arg($value)]);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
