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

use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;

/**
 * Text of a simple receiver of a method call ("$args", "$this->args"), so that the scanner can tell a fixer which call on
 * a line it means.
 */
final class ReceiverName
{
    /**
     * Stands for a receiver without a simple name: "(new Foo())->a()", "$this->get('logger')->a()".
     */
    public const OTHER = '?';

    public static function of(Expr $receiver): ?string
    {
        if ($receiver instanceof Expr\Variable && \is_string($receiver->name)) {
            return '$' . $receiver->name;
        }
        if ($receiver instanceof Expr\PropertyFetch && $receiver->name instanceof Identifier) {
            $owner = self::of($receiver->var);

            return $owner === null ? null : $owner . '->' . $receiver->name->toString();
        }

        return null;
    }

    public static function orOther(Expr $receiver): string
    {
        return self::of($receiver) ?? self::OTHER;
    }
}
