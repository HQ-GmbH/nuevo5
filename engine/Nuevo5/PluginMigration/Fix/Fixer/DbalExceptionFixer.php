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
 * Doctrine\DBAL\DBALException → Doctrine\DBAL\Exception in imports, catch, instanceof and type declarations. An import
 * keeps the old short name as alias, so the rest of the file stays as it is.
 */
final class DbalExceptionFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            // Imports on entering, so that their names are not taken for names in the code below
            public function enterNode(Node $node): null
            {
                if (!$this->onFindingLine($node)) {
                    return null;
                }
                if ($node instanceof Stmt\Use_ && $node->type === Stmt\Use_::TYPE_NORMAL) {
                    foreach ($node->uses as $use) {
                        if (ltrim($use->name->toString(), '\\') === 'Doctrine\DBAL\DBALException') {
                            $use->name = new Name('Doctrine\DBAL\Exception');
                            $use->alias ??= new Identifier('DBALException');
                            ++$this->changes;
                        }
                    }
                }
                if ($node instanceof Stmt\GroupUse) {
                    foreach ($node->uses as $use) {
                        if ($node->prefix->toString() . '\\' . $use->name->toString() === 'Doctrine\DBAL\DBALException') {
                            $use->name = new Name(preg_replace('/DBALException$/', 'Exception', $use->name->toString()) ?? 'Exception');
                            $use->alias ??= new Identifier('DBALException');
                            ++$this->changes;
                        }
                    }
                }

                return null;
            }

            public function leaveNode(Node $node): ?Node
            {
                // Short names keep working through the import
                if ($node instanceof Name && $this->onFindingLine($node) && !$node->isUnqualified() && self::resolvedName($node) === 'Doctrine\DBAL\DBALException') {
                    ++$this->changes;

                    return new Name\FullyQualified('Doctrine\DBAL\Exception');
                }

                return null;
            }
        };
    }
}
