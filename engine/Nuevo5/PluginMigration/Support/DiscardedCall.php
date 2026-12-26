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

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;

/**
 * Statements that only call a function whose single argument is a variable or a property: "curl_close($handle);".
 * Removing them changes nothing if the function does nothing, because the argument has no side effects either.
 */
final class DiscardedCall
{
    /**
     * Functions without any effect since PHP 8.0 (resources became objects), deprecated since PHP 8.0 or 8.5
     */
    public const WITHOUT_EFFECT = ['curl_close', 'curl_share_close', 'finfo_close', 'imagedestroy', 'openssl_free_key', 'openssl_pkey_free', 'openssl_x509_free', 'xml_parser_free'];

    public static function of(Stmt\Expression $statement): ?Expr\FuncCall
    {
        $call = $statement->expr instanceof Expr\ErrorSuppress ? $statement->expr->expr : $statement->expr;
        if (!$call instanceof Expr\FuncCall || \count($call->args) !== 1 || !$call->args[0] instanceof Arg) {
            return null;
        }
        $value = $call->args[0]->value;
        while ($value instanceof Expr\PropertyFetch) {
            $value = $value->var;
        }

        return $value instanceof Expr\Variable && \is_string($value->name) ? $call : null;
    }
}
