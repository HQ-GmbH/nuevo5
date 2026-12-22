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
use PhpParser\NodeVisitor;

/**
 * Renames that keep the behaviour, configured per rule:
 *  - methods: called methods ("isMasterRequest" → "isMainRequest"); skipped if the plugin declares a method of that
 *    name itself (then the call may target the plugin's own method),
 *  - constants: class constants of a class ("Class::OLD" → "\New\Class::NEW"),
 *  - globalConstants: global constants ("DS" → "DIRECTORY_SEPARATOR").
 */
final class RenameFixer implements Fixer
{
    /**
     * @param array<string, string>                                     $methods         old method name => new name
     * @param array<string, array<string, array{0: string, 1: string}>> $constants       class => old constant => [new class, new constant]
     * @param array<string, string>                                     $globalConstants old name => new name
     */
    public function __construct(
        private readonly array $methods = [],
        private readonly array $constants = [],
        private readonly array $globalConstants = [],
    ) {
    }

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, $context, $this->methods, $this->constants, $this->globalConstants) extends LineVisitor {
            /**
             * @param array<int, string|true>                                   $lines
             * @param array<string, string>                                     $methods
             * @param array<string, array<string, array{0: string, 1: string}>> $constants
             * @param array<string, string>                                     $globalConstants
             */
            public function __construct(
                array $lines,
                private readonly FixContext $context,
                private readonly array $methods,
                private readonly array $constants,
                private readonly array $globalConstants,
            ) {
                parent::__construct($lines);
            }

            public function leaveNode(Node $node): ?Node
            {
                if (!$this->onFindingLine($node)) {
                    return null;
                }
                if (($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) && $node->name instanceof Node\Identifier) {
                    foreach ($this->methods as $old => $new) {
                        if ($node->name->toLowerString() === strtolower($old) && !$this->context->declaresMethod($old)) {
                            $node->name = new Node\Identifier($new);
                            ++$this->changes;
                        }
                    }

                    return null;
                }
                if ($node instanceof Expr\ClassConstFetch && $node->class instanceof Node\Name && $node->name instanceof Node\Identifier) {
                    $class = strtolower(self::resolvedName($node->class));
                    foreach ($this->constants as $owner => $map) {
                        if (strtolower($owner) === $class && isset($map[$node->name->toString()])) {
                            [$newClass, $newConstant] = $map[$node->name->toString()];
                            ++$this->changes;

                            return new Expr\ClassConstFetch(new Node\Name\FullyQualified($newClass), $newConstant);
                        }
                    }

                    return null;
                }
                if ($node instanceof Expr\ConstFetch && \count($node->name->getParts()) === 1 && isset($this->globalConstants[$node->name->toString()])) {
                    ++$this->changes;

                    return new Expr\ConstFetch(new Node\Name($this->globalConstants[$node->name->toString()]));
                }

                return null;
            }
        };
    }
}
