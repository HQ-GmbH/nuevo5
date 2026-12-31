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

namespace Nuevo5\PluginMigration\Scanner\Php;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\NodeVisitorAbstract;

/**
 * First pass over the files of a plugin: records the parents and interfaces of every declared class and the names
 * of all methods in the index.
 * Runs after the name resolver.
 */
final class ClassCollector extends NodeVisitorAbstract
{
    public function __construct(private readonly ClassIndex $index)
    {
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof ClassMethod) {
            $this->index->addMethod($node->name->toString());
        }
        if ($node instanceof ClassLike && $node->namespacedName instanceof Name) {
            $this->index->declare($node->namespacedName->toString());
        }
        if (($node instanceof Class_ || $node instanceof Interface_ || $node instanceof Enum_) && $node->namespacedName instanceof Name) {
            $parents = [];
            if ($node instanceof Class_) {
                if (ClassFacts::isEntity($node) && !ClassFacts::hasInheritanceType($node)) {
                    $this->index->addEntity($node->namespacedName->toString());
                }
                if ($node->extends instanceof Name) {
                    $parents[] = $node->extends->toString();
                }
                foreach ($node->implements as $interface) {
                    $parents[] = $interface->toString();
                }
            } elseif ($node instanceof Interface_) {
                foreach ($node->extends as $interface) {
                    $parents[] = $interface->toString();
                }
            } else {
                foreach ($node->implements as $interface) {
                    $parents[] = $interface->toString();
                }
            }
            $this->index->add($node->namespacedName->toString(), $parents);
        }

        return null;
    }
}
