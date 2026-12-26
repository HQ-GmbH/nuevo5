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
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Arguments "null" of PHP functions whose parameter takes a string, a number or a boolean but not null, e.g.
 * "http_build_query($data, null, '&')": deprecated since PHP 8.1. PHP turns null into the empty value of the type; the
 * same value written out behaves the same.
 */
final class NullArguments
{
    /**
     * @return array<int, Expr> value to write by position of the argument
     */
    public static function replacements(Expr\FuncCall $call): array
    {
        if (!$call->name instanceof Name || \count($call->name->getParts()) !== 1 || !\function_exists($call->name->getLast())) {
            return [];
        }
        $function = new ReflectionFunction($call->name->getLast());
        if (!$function->isInternal()) {
            return [];
        }
        $parameters = $function->getParameters();
        $replacements = [];
        foreach ($call->args as $index => $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->name !== null) {
                break;
            }
            $parameter = $parameters[$index] ?? null;
            if ($parameter === null || $parameter->isVariadic()) {
                break;
            }
            $type = $parameter->getType();
            if (!$arg->value instanceof Expr\ConstFetch || $arg->value->name->toLowerString() !== 'null'
                || !$type instanceof ReflectionNamedType || $type->allowsNull() || $parameter->isPassedByReference()) {
                continue;
            }
            $value = match ($type->getName()) {
                'string' => new Scalar\String_(''),
                'int' => new Scalar\Int_(0),
                'float' => new Scalar\Float_(0.0),
                'bool' => new Expr\ConstFetch(new Name('false')),
                default => null,
            };
            if ($value !== null) {
                $replacements[$index] = $value;
            }
        }

        return $replacements;
    }
}
