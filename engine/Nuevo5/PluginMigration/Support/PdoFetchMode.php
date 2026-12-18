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

namespace Nuevo5\PluginMigration\Support;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\Int_;

/**
 * Reads the fetch-mode argument of the DBAL 2 style calls "fetch($mode)", "fetchAll($mode)" and "fetchColumn($index)"
 * as a canonical string, shared by the scanner (matcher "fetchMode") and the fixer for results and statements.
 *
 * Canonical forms: "" (no argument), "FETCH_ASSOC" (a \PDO::FETCH_* constant), "FETCH_ASSOC|FETCH_UNIQUE" (constants
 * joined with "|", sorted), "0" (an integer literal). Everything else (variables, other constants, named or unpacked
 * arguments, more than one argument) is unknown (null); an unknown mode is never rewritten.
 */
final class PdoFetchMode
{
    /**
     * @param array<Node\Arg|Node\ArgPlaceholder|Node\VariadicPlaceholder> $args
     * @param callable(Node\Name): string                                  $className resolves a class name node to its fully qualified name
     */
    public static function canonical(array $args, callable $className): ?string
    {
        if ($args === []) {
            return '';
        }
        $arg = $args[0];
        if (\count($args) > 1 || !$arg instanceof Node\Arg || $arg->name !== null || $arg->unpack) {
            return null;
        }
        $parts = self::parts($arg->value, $className);

        return $parts === null ? null : implode('|', $parts);
    }

    /**
     * @param callable(Node\Name): string $className
     *
     * @return list<string>|null
     */
    private static function parts(Expr $expr, callable $className): ?array
    {
        if ($expr instanceof Int_) {
            return [(string) $expr->value];
        }
        if ($expr instanceof Expr\ClassConstFetch && $expr->class instanceof Node\Name && $expr->name instanceof Node\Identifier) {
            $name = $expr->name->toString();
            if (strcasecmp(ltrim($className($expr->class), '\\'), 'PDO') === 0 && str_starts_with($name, 'FETCH_')) {
                return [$name];
            }

            return null;
        }
        if ($expr instanceof Expr\BinaryOp\BitwiseOr) {
            $left = self::parts($expr->left, $className);
            $right = self::parts($expr->right, $className);
            if ($left === null || $right === null) {
                return null;
            }
            $all = array_merge($left, $right);
            sort($all);

            return $all;
        }

        return null;
    }
}
