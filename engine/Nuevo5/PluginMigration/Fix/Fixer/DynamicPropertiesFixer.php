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
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitor;

/**
 * php82-dynamic-property: allows the undeclared properties of the class with #[\AllowDynamicProperties]. The class
 * behaves as before.
 */
final class DynamicPropertiesFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if ($node instanceof Stmt\Class_ && $node->name !== null && $this->onFindingLine($node)) {
                    $node->attrGroups[] = new Node\AttributeGroup([new Node\Attribute(new Name\FullyQualified('AllowDynamicProperties'))]);
                    ++$this->changes;
                }

                return null;
            }
        };
    }
}
