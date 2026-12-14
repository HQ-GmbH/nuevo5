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

namespace Nuevo5\PluginMigration\Scanner\Php;

use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;

/**
 * Parses PHP files of a plugin (never executes them) and applies the PHP matchers of the rules. Files are parsed
 * twice: first to build the class index of the whole plugin, then to check them, so that the inheritance of classes
 * declared in other files of the plugin is known.
 */
final class PhpFileAnalyzer
{
    private readonly Parser $parser;

    private readonly ClassIndex $index;

    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}>                                                                                                                                                   $matchers
     * @param array{services?: array<string, string>, servicePatterns?: array<string, string>, returns?: array<string, array<string, string>>, functions?: array<string, string>, parents?: array<string, list<string>>} $types
     */
    public function __construct(
        private readonly array $matchers,
        private readonly array $types,
    ) {
        $this->parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3));
        $this->index = new ClassIndex($types['parents'] ?? []);
    }

    /**
     * First pass: records the classes declared in a file. Files with syntax errors are ignored here.
     */
    public function collect(string $code): void
    {
        $statements = $this->parse($code);
        if (\is_array($statements)) {
            $traverser = new NodeTraverser(new NameResolver(), new ClassCollector($this->index));
            $traverser->traverse($statements);
        }
    }

    /**
     * Second pass: checks a file.
     *
     * @param string $file path relative to the plugin root (for path-restricted matchers)
     *
     * @return list<array{rule: string, line: int, subject: ?string}>|int hits, or the line of the syntax error
     */
    public function analyze(string $code, string $file): array|int
    {
        $statements = $this->parse($code);
        if (\is_int($statements)) {
            return $statements;
        }
        $nameResolver = new NameResolver();
        $visitor = new RuleVisitor(
            $this->matchers,
            new TypeResolver($this->types, $this->index, $nameResolver->getNameContext()),
            $this->index,
            $file
        );
        (new NodeTraverser($nameResolver, $visitor))->traverse($statements);

        return $visitor->hits();
    }

    /**
     * @return array<Stmt>|int statements, or the line of the syntax error
     */
    private function parse(string $code): array|int
    {
        try {
            return $this->parser->parse($code) ?? [];
        } catch (Error $error) {
            return max(1, $error->getStartLine());
        }
    }
}
