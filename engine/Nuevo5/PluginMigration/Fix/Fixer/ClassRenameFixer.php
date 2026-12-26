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
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitor;

/**
 * Renames classes in imports, catch, instanceof and type declarations, e.g. Doctrine\DBAL\DBALException →
 * Doctrine\DBAL\Exception. An import keeps the old short name as alias, so the rest of the file stays as it is.
 */
final class ClassRenameFixer implements Fixer
{
    /**
     * @param array<string, string> $classes old name => new name
     */
    public function __construct(private readonly array $classes)
    {
    }

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, $this->classes) extends LineVisitor {
            /**
             * @param array<int, string|true> $lines
             * @param array<string, string>   $classes
             */
            public function __construct(array $lines, private readonly array $classes)
            {
                parent::__construct($lines);
            }

            // Imports on entering, so that their names are not taken for names in the code below
            public function enterNode(Node $node): null
            {
                if (!$this->onFindingLine($node)) {
                    return null;
                }
                if ($node instanceof Stmt\Use_ && $node->type === Stmt\Use_::TYPE_NORMAL) {
                    foreach ($node->uses as $use) {
                        $this->rename($use, '');
                    }
                }
                if ($node instanceof Stmt\GroupUse) {
                    foreach ($node->uses as $use) {
                        $this->rename($use, $node->prefix->toString() . '\\');
                    }
                }

                return null;
            }

            public function leaveNode(Node $node): ?Node
            {
                // Short names keep working through the import
                if (!$node instanceof Name || !$this->onFindingLine($node) || $node->isUnqualified()) {
                    return null;
                }
                $new = $this->classes[self::resolvedName($node)] ?? null;
                if ($new === null) {
                    return null;
                }
                ++$this->changes;

                return new Name\FullyQualified($new);
            }

            private function rename(Node\UseItem $use, string $prefix): void
            {
                $new = $this->classes[$prefix . ltrim($use->name->toString(), '\\')] ?? null;
                // A group import can only take names below its prefix
                if ($new === null || ($prefix !== '' && !str_starts_with($new, $prefix))) {
                    return;
                }
                $old = $use->name->getLast();
                $use->name = new Name(substr($new, \strlen($prefix)));
                if ($use->alias === null && $use->name->getLast() !== $old) {
                    $use->alias = new Identifier($old);
                }
                ++$this->changes;
            }
        };
    }
}
