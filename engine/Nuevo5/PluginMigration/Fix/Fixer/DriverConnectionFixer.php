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
use PhpParser\NodeFinder;
use PhpParser\NodeVisitor;

/**
 * Doctrine\DBAL\Driver\Connection → Doctrine\DBAL\Connection in imports, instanceof and type declarations. Files with a
 * class or interface that builds on the driver interface stay as they are: there the interface is meant.
 */
final class DriverConnectionFixer implements Fixer
{
    public const OLD = 'Doctrine\DBAL\Driver\Connection';

    public const NEW = 'Doctrine\DBAL\Connection';

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            private bool $implemented = false;

            public function beforeTraverse(array $nodes): null
            {
                $this->implemented = (new NodeFinder())->findFirst($nodes, static function (Node $node): bool {
                    $parents = match (true) {
                        $node instanceof Stmt\Class_ => $node->implements,
                        $node instanceof Stmt\Interface_ => $node->extends,
                        default => [],
                    };

                    return array_filter($parents, static fn (Name $name): bool => self::resolvedName($name) === DriverConnectionFixer::OLD) !== [];
                }) !== null;

                return null;
            }

            public function enterNode(Node $node): null
            {
                if (!$this->implemented && $node instanceof Stmt\Use_ && $node->type === Stmt\Use_::TYPE_NORMAL) {
                    foreach ($node->uses as $use) {
                        if ($this->onFindingLine($use) && ltrim($use->name->toString(), '\\') === DriverConnectionFixer::OLD) {
                            $use->name = new Name(DriverConnectionFixer::NEW);
                            ++$this->changes;
                        }
                    }
                }

                return null;
            }

            /**
             * @return Node|list<Stmt>|null
             */
            public function leaveNode(Node $node): Node|array|null
            {
                if ($node instanceof Stmt\GroupUse) {
                    return $this->splitGroup($node);
                }
                // Short names keep working through the import
                if (!$this->implemented && $node instanceof Name && $this->onFindingLine($node) && !$node->isUnqualified() && self::resolvedName($node) === DriverConnectionFixer::OLD) {
                    ++$this->changes;

                    return new Name\FullyQualified(DriverConnectionFixer::NEW);
                }

                return null;
            }

            /**
             * The new class lies outside of "use Doctrine\DBAL\Driver\{Connection, ...}", so it gets an import of its own.
             *
             * @return list<Stmt>|null
             */
            private function splitGroup(Stmt\GroupUse $group): ?array
            {
                $kept = [];
                $moved = [];
                foreach ($group->uses as $use) {
                    if (!$this->implemented && $this->onFindingLine($use) && $group->prefix->toString() . '\\' . $use->name->toString() === DriverConnectionFixer::OLD) {
                        $moved[] = new Stmt\Use_([new Node\UseItem(new Name(DriverConnectionFixer::NEW), $use->alias)]);
                        ++$this->changes;
                    } else {
                        $kept[] = $use;
                    }
                }
                if ($moved === []) {
                    return null;
                }
                $group->uses = $kept;

                return $kept === [] ? $moved : array_merge([$group], $moved);
            }
        };
    }
}
