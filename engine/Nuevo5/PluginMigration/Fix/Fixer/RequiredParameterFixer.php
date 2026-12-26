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
use Nuevo5\PluginMigration\Support\NullableType;
use Nuevo5\PluginMigration\Support\OptionalParameters;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeVisitor;

/**
 * php80-optional-before-required: removes the default value ("function f(Foo $a = null, $b)" → "function f(?Foo $a,
 * $b)"). PHP already requires the argument; null stays allowed.
 */
final class RequiredParameterFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!$node instanceof Node\FunctionLike) {
                    return null;
                }
                foreach (OptionalParameters::beforeRequired($node) as $param) {
                    if (!$this->onFindingLine($param)) {
                        continue;
                    }
                    if ($param->default instanceof Expr\ConstFetch && $param->default->name->toLowerString() === 'null') {
                        $param->type = NullableType::of($param->type) ?? $param->type;
                    }
                    $param->default = null;
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
