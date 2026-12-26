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

use Nuevo5\Components\Dbal\GroupedResult;
use Nuevo5\PluginMigration\Fix\FixContext;
use Nuevo5\PluginMigration\Support\PdoFetchMode;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeVisitor;

/**
 * dbal-result-fetch, dbal-result-fetch-removed: "fetch()", "fetchAll()" and "fetchColumn()" of a DBAL result get the
 * methods of DBAL 4, and the PDO fetch mode argument is removed:
 *  - fetchAll(): () and FETCH_ASSOC → fetchAllAssociative(), FETCH_NUM → fetchAllNumeric(), FETCH_COLUMN →
 *    fetchFirstColumn(), FETCH_KEY_PAIR → fetchAllKeyValue(), FETCH_UNIQUE (also with
 *    FETCH_ASSOC or FETCH_GROUP, whose bit it contains) → fetchAllAssociativeIndexed(),
 *  - fetch(): () and FETCH_ASSOC → fetchAssociative(), FETCH_NUM → fetchNumeric(), FETCH_COLUMN → fetchOne(),
 *  - fetchColumn() (no argument or 0) → fetchOne().
 *  - fetchAll(FETCH_GROUP), also with FETCH_ASSOC → GroupedResult::fetchAllAssociativeGrouped($result), with
 *    FETCH_COLUMN → GroupedResult::fetchAllColumnGrouped($result) of the core.
 * Every other mode (FETCH_OBJ, FETCH_BOTH, variables) stays untouched. "execute()->fetchAll()" becomes
 * "executeQuery()->fetchFirstColumn()": the query builder and the statement of nuevo5 both have executeQuery().
 * The fixer works on the lines the rules reported; calls with an unknown receiver on such a line are only changed if
 * the receiver is a variable, a property or one of the calls that produce a result.
 */
final class DbalResultFetchFixer implements Fixer
{
    /**
     * method (lower case) => canonical mode (see PdoFetchMode) => new method
     */
    public const METHODS = [
        'fetchall' => [
            '' => 'fetchAllAssociative',
            'FETCH_ASSOC' => 'fetchAllAssociative',
            'FETCH_NUM' => 'fetchAllNumeric',
            'FETCH_COLUMN' => 'fetchFirstColumn',
            'FETCH_KEY_PAIR' => 'fetchAllKeyValue',
            'FETCH_UNIQUE' => 'fetchAllAssociativeIndexed',
            'FETCH_ASSOC|FETCH_UNIQUE' => 'fetchAllAssociativeIndexed',
            'FETCH_GROUP|FETCH_UNIQUE' => 'fetchAllAssociativeIndexed',
            'FETCH_ASSOC|FETCH_GROUP|FETCH_UNIQUE' => 'fetchAllAssociativeIndexed',
        ],
        'fetch' => [
            '' => 'fetchAssociative',
            'FETCH_ASSOC' => 'fetchAssociative',
            'FETCH_NUM' => 'fetchNumeric',
            'FETCH_COLUMN' => 'fetchOne',
        ],
        'fetchcolumn' => [
            '' => 'fetchOne',
            '0' => 'fetchOne',
        ],
    ];

    /**
     * canonical mode of fetchAll() => method of Nuevo5\Components\Dbal\GroupedResult
     */
    public const GROUPED = [
        'FETCH_GROUP' => 'fetchAllAssociativeGrouped',
        'FETCH_ASSOC|FETCH_GROUP' => 'fetchAllAssociativeGrouped',
        'FETCH_COLUMN|FETCH_GROUP' => 'fetchAllColumnGrouped',
    ];

    /**
     * Calls that return a result; execute() is renamed because only executeQuery() exists in DBAL 4.
     */
    public const RESULT_PRODUCERS = ['execute', 'executequery', 'executecachequery', 'query'];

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

            public function leaveNode(Node $node): ?Node
            {
                if (!($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Node\Identifier || !$this->onFindingLine($node)) {
                    return null;
                }
                $old = $node->name->toLowerString();
                if (!isset(DbalResultFetchFixer::METHODS[$old]) || $this->context->declaresMethod($old)) {
                    return null;
                }
                $producer = $this->producer($node->var);
                if ($producer === false) {
                    return null;
                }
                $mode = PdoFetchMode::canonical($node->getRawArgs(), static fn (Node\Name $name): string => self::resolvedName($name));
                $new = $mode === null ? null : (DbalResultFetchFixer::METHODS[$old][$mode] ?? null);
                $grouped = $mode === null || $old !== 'fetchall' || !$node instanceof Expr\MethodCall ? null : (DbalResultFetchFixer::GROUPED[$mode] ?? null);
                if ($new === null && $grouped === null) {
                    return null;
                }
                if ($producer !== null && $producer->name instanceof Node\Identifier && $producer->name->toLowerString() === 'execute') {
                    $producer->name = new Node\Identifier('executeQuery');
                }
                ++$this->changes;
                if ($grouped !== null) {
                    return new Expr\StaticCall(new Node\Name\FullyQualified(GroupedResult::class), $grouped, [new Node\Arg($node->var)]);
                }
                $node->name = new Node\Identifier((string) $new);
                $node->args = [];

                return null;
            }

            /**
             * The producing call of the receiver (null: the receiver is a variable or property), false if the receiver
             * is something else and the call is left alone.
             */
            private function producer(Expr $receiver): Expr\MethodCall|Expr\NullsafeMethodCall|false|null
            {
                if ($receiver instanceof Expr\Variable || $receiver instanceof Expr\PropertyFetch || $receiver instanceof Expr\NullsafePropertyFetch) {
                    return null;
                }
                if (($receiver instanceof Expr\MethodCall || $receiver instanceof Expr\NullsafeMethodCall) && $receiver->name instanceof Node\Identifier
                    && \in_array($receiver->name->toLowerString(), DbalResultFetchFixer::RESULT_PRODUCERS, true)) {
                    return $receiver;
                }

                return false;
            }
        };
    }
}
