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
use PhpParser\Node\Scalar;
use PhpParser\NodeVisitor;

/**
 * Passes the value of QueryBuilder::set() and setValue() as string, as DBAL 4 declares it. The SQL stays the same:
 * numbers and true become a string literal, everything else gets a cast (strval() around operators). Only false changes:
 * DBAL 2 left the value empty, which is invalid SQL, now it is '0'.
 */
final class QueryBuilderValueFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Node\Identifier
                    || !\in_array($node->name->toLowerString(), ['set', 'setvalue'], true) || !$this->onFindingLine($node)) {
                    return null;
                }
                $arg = $node->args[1] ?? null;
                if (!$arg instanceof Node\Arg || $arg->value instanceof Scalar\String_ || $arg->value instanceof Expr\Cast\String_) {
                    return null;
                }
                $arg->value = self::asString($arg->value);
                ++$this->changes;

                return null;
            }

            private static function asString(Expr $value): Expr
            {
                $constant = $value instanceof Expr\ConstFetch ? $value->name->toLowerString() : null;

                return match (true) {
                    $value instanceof Scalar\Int_, $value instanceof Scalar\Float_ => new Scalar\String_((string) $value->value),
                    $constant === 'true' => new Scalar\String_('1'),
                    $constant === 'false' => new Scalar\String_('0'),
                    $value instanceof Expr\Variable, $value instanceof Expr\PropertyFetch, $value instanceof Expr\ArrayDimFetch, $value instanceof Expr\MethodCall,
                    $value instanceof Expr\StaticCall, $value instanceof Expr\FuncCall, $value instanceof Expr\ClassConstFetch => new Expr\Cast\String_($value),
                    default => new Expr\FuncCall(new Node\Name\FullyQualified('strval'), [new Node\Arg($value)]),
                };
            }
        };
    }
}
