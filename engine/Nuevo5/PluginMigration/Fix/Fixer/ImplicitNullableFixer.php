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
use PhpParser\Node;
use PhpParser\NodeVisitor;

/**
 * php84-implicit-nullable: makes a parameter with default null explicitly nullable ("Foo $x = null" → "?Foo $x =
 * null", "A|B $x = null" → "A|B|null $x = null"). Same behaviour, no deprecation on PHP 8.4.
 */
final class ImplicitNullableFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!$node instanceof Node\Param || !$this->onFindingLine($node) || !$node->default instanceof Node\Expr\ConstFetch
                    || $node->default->name->toLowerString() !== 'null') {
                    return null;
                }
                $type = NullableType::of($node->type);
                if ($type !== null) {
                    $node->type = $type;
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
