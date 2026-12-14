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
 * dbal-parameter-colon: removes the leading colon from parameter names ("setParameter(':id', …)" → "'id'", array
 * keys of executeQuery() and similar). DBAL 4 expects the name without colon; the core bridge only translates it.
 */
final class ParameterColonFixer implements Fixer
{
    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines) extends LineVisitor {
            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Node\Identifier || !$this->onFindingLine($node)) {
                    return null;
                }
                $method = $node->name->toLowerString();
                $args = $node->getRawArgs();
                if ($method === 'setparameter' && isset($args[0]) && $args[0] instanceof Node\Arg) {
                    $args[0]->value = $this->strip($args[0]->value);
                } elseif ($method === 'setparameters' && isset($args[0]) && $args[0] instanceof Node\Arg) {
                    $this->stripKeys($args[0]->value);
                } elseif (isset($args[1]) && $args[1] instanceof Node\Arg) {
                    $this->stripKeys($args[1]->value);
                }

                return null;
            }

            private function strip(Expr $value): Expr
            {
                if ($value instanceof String_ && preg_match('/^:[A-Za-z_]\w*$/', $value->value)) {
                    ++$this->changes;

                    return new String_(substr($value->value, 1), ['kind' => $value->getAttribute('kind', String_::KIND_SINGLE_QUOTED)]);
                }

                return $value;
            }

            private function stripKeys(Expr $value): void
            {
                if (!$value instanceof Expr\Array_) {
                    return;
                }
                foreach ($value->items as $item) {
                    if ($item !== null && $item->key !== null) {
                        $item->key = $this->strip($item->key);
                    }
                }
            }
        };
    }
}
