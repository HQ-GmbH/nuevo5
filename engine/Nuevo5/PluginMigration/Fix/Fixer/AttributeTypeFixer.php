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
 * Attribute type 'int' → 'string' as third argument of CrudService::update() or third entry of a list with table,
 * column and type. The shop creates a text column for the unknown type 'int'; 'integer' would change existing columns to
 * INT(11) and turn values such as payment IDs into 0.
 */
final class AttributeTypeFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!$this->onFindingLine($node)) {
                    return null;
                }
                $third = match (true) {
                    $node instanceof Expr\MethodCall && $node->name instanceof Node\Identifier && $node->name->toLowerString() === 'update' => $node->args[2] ?? null,
                    $node instanceof Expr\Array_ && ($node->items[0]->value ?? null) instanceof String_ && preg_match('/^s_\w+_attributes$/', $node->items[0]->value->value) => $node->items[2] ?? null,
                    default => null,
                };
                if (($third instanceof Node\Arg || $third instanceof Node\ArrayItem) && $third->value instanceof String_ && $third->value->value === 'int') {
                    $third->value = new String_('string', $third->value->getAttributes());
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
