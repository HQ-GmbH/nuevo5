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

namespace Nuevo5\Tools\PluginApi;

use Closure;
use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;

/**
 * Replaces the names in a type of a comment: aliases by their type, classes by their full name.
 */
final class DocTypeVisitor extends AbstractNodeVisitor
{
    /**
     * @var list<string> full names of the classes found
     */
    public array $classes = [];

    /**
     * @param array<string, TypeNode> $aliases
     * @param Closure(string): string $fullName
     */
    public function __construct(private readonly array $aliases, private readonly Closure $fullName)
    {
    }

    public function leaveNode(Node $node): ?Node
    {
        if (!$node instanceof IdentifierTypeNode) {
            return null;
        }
        if (isset($this->aliases[$node->name])) {
            return $this->aliases[$node->name];
        }
        // Names of classes begin with a capital letter, everything else is a keyword of PHPDoc
        if (preg_match('/^\\\\?[A-Z]/', $node->name) !== 1) {
            return null;
        }
        $name = ($this->fullName)($node->name);
        $this->classes[] = $name;

        return new IdentifierTypeNode($name);
    }
}
