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
use Nuevo5\PluginMigration\Support\PdoFetchMode;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeVisitor;

/**
 * dbal-fetch-methods: the removed fetch methods of the DBAL connection get their DBAL 3/4 names (fetchAll →
 * fetchAllAssociative, fetchAssoc → fetchAssociative, fetchArray → fetchNumeric, fetchColumn → fetchOne).
 *
 * The call is only renamed if the arguments stay valid: "($sql, $params, $types)" for the first three methods and
 * "($sql, $params)" for fetchColumn(). More arguments (the column index of fetchColumn()) cannot be converted safely
 * and stay untouched. Calls on the result of a query (statement, result) have the receiver of a call and are skipped,
 * as well as method names that the plugin declares itself.
 */
final class DbalFetchMethodsFixer implements Fixer
{
    /**
     * old method (lower case) => [new name, highest number of arguments that can be kept]
     */
    public const METHODS = [
        'fetchall' => ['fetchAllAssociative', 3],
        'fetchassoc' => ['fetchAssociative', 3],
        'fetcharray' => ['fetchNumeric', 3],
        'fetchcolumn' => ['fetchOne', 2],
    ];

    /**
     * Methods whose result is a statement or result object, not the connection.
     */
    public const RESULT_PRODUCERS = ['execute', 'executequery', 'query', 'prepare', 'getresult'];

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, $context) extends LineVisitor {
            /**
             * @param array<int, string|true> $lines
             */
            public function __construct(array $lines, private readonly FixContext $context)
            {
                parent::__construct($lines);
            }

            public function leaveNode(Node $node): null
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Node\Identifier || !$this->onFindingLine($node)) {
                    return null;
                }
                $old = $node->name->toLowerString();
                if (!isset(DbalFetchMethodsFixer::METHODS[$old]) || $this->context->declaresMethod($old) || $this->isResultReceiver($node->var)) {
                    return null;
                }
                [$new, $maxArgs] = DbalFetchMethodsFixer::METHODS[$old];
                $args = $node->getRawArgs();
                if (\count($args) > $maxArgs) {
                    return null;
                }
                // A PDO fetch mode is the argument of a call on a result (DbalResultFetchFixer), not of the connection.
                $mode = PdoFetchMode::canonical($args, static fn (Node\Name $name): string => self::resolvedName($name));
                if ($mode !== null && $mode !== '') {
                    return null;
                }
                foreach ($args as $arg) {
                    if (!$arg instanceof Node\Arg || $arg->name !== null || $arg->unpack) {
                        return null;
                    }
                }
                $node->name = new Node\Identifier($new);
                ++$this->changes;

                return null;
            }

            private function isResultReceiver(Expr $receiver): bool
            {
                return ($receiver instanceof Expr\MethodCall || $receiver instanceof Expr\NullsafeMethodCall)
                    && $receiver->name instanceof Node\Identifier
                    && \in_array($receiver->name->toLowerString(), DbalFetchMethodsFixer::RESULT_PRODUCERS, true);
            }
        };
    }
}
