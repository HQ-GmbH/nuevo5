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
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeVisitor;

/**
 * php-utf8-functions: "utf8_encode($x)" → "mb_convert_encoding($x, 'UTF-8', 'ISO-8859-1')", utf8_decode() the other way
 * round. This is the replacement the PHP manual names.
 */
final class EncodingFunctionFixer implements Fixer
{
    private const ENCODINGS = ['utf8_encode' => ['UTF-8', 'ISO-8859-1'], 'utf8_decode' => ['ISO-8859-1', 'UTF-8']];

    public function createVisitor(array $lines, FixContext $context): NodeVisitor
    {
        return new class($lines, self::ENCODINGS) extends LineVisitor {
            /**
             * @param array<int, string|true>                      $lines
             * @param array<string, array{0: string, 1: string}> $encodings
             */
            public function __construct(array $lines, private readonly array $encodings)
            {
                parent::__construct($lines);
            }

            public function leaveNode(Node $node): null
            {
                if (!$node instanceof Expr\FuncCall || !$node->name instanceof Name || !$this->onFindingLine($node)) {
                    return null;
                }
                $encodings = $this->encodings[$node->name->toLowerString()] ?? null;
                if ($encodings === null || \count($node->args) !== 1 || !$node->args[0] instanceof Arg || $node->args[0]->unpack || $node->args[0]->name !== null) {
                    return null;
                }
                $node->name = $node->name->isFullyQualified() ? new Name\FullyQualified('mb_convert_encoding') : new Name('mb_convert_encoding');
                $node->args[] = new Arg(new String_($encodings[0]));
                $node->args[] = new Arg(new String_($encodings[1]));
                ++$this->changes;

                return null;
            }
        };
    }
}
