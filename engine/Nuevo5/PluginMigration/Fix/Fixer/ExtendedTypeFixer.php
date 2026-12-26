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
use PhpParser\Comment\Doc;
use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;
use PhpParser\NodeVisitor;

/**
 * symfony-form-extended-type: "public function getExtendedType() { return X::class; }" → "public static function
 * getExtendedTypes(): iterable { return [X::class]; }". The rule only reports methods that return one name.
 */
final class ExtendedTypeFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!$node instanceof Stmt\ClassMethod || $node->name->toLowerString() !== 'getextendedtype' || !$this->onFindingLine($node)) {
                    return null;
                }
                $return = $node->stmts[0] ?? null;
                if (!$return instanceof Stmt\Return_ || $return->expr === null) {
                    return null;
                }
                $return->expr = new Expr\Array_([new Node\ArrayItem($return->expr)], ['kind' => Expr\Array_::KIND_SHORT]);
                $node->name = new Identifier('getExtendedTypes');
                $node->returnType = new Identifier('iterable');
                $node->flags = ($node->flags & Modifiers::FINAL) | Modifiers::PUBLIC | Modifiers::STATIC;
                $doc = $node->getDocComment();
                if ($doc !== null) {
                    $node->setDocComment(new Doc(preg_replace('/@return\s+string\b/', '@return iterable<string>', $doc->getText()) ?? $doc->getText()));
                }
                ++$this->changes;

                return null;
            }
        };
    }
}
