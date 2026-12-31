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

use Closure;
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

    private readonly Signatures $signatures;

    /**
     * @var array<string, true>
     */
    private array $requestedServices = [];

    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}>                                                                                                                                                                                                                                                            $matchers
     * @param array{services?: array<string, string>, servicePatterns?: array<string, string>, returns?: array<string, array<string, string>>, functions?: array<string, string>, parents?: array<string, list<string>>, signatures?: array{parents: array<string, list<string>>, methods: array<string, array<string, string>>}} $types
     * @param Closure(string): bool|null                                                                                                                                                                                                                                                                                          $classExists     tells whether a library class is installed; null: not checked
     * @param string|null                                                                                                                                                                                                                                                                                                         $shopwareVersion version that the shop reports to plugins; null: unknown
     * @param Closure(string): bool|null                                                                                                                                                                                                                                                                                          $coreClassExists tells whether a class of the shop exists; null: not checked
     */
    public function __construct(
        private readonly array $matchers,
        private readonly array $types,
        private readonly ?Closure $classExists = null,
        private readonly ?string $shopwareVersion = null,
        private readonly ?Closure $coreClassExists = null,
    ) {
        $this->parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3));
        $this->index = new ClassIndex($types['signatures']['parents'] ?? []);
        foreach ($types['parents'] ?? [] as $class => $parents) {
            $this->index->add($class, $parents);
        }
        $this->signatures = new Signatures($types['signatures']['methods'] ?? [], $this->index);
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
     * Whether one of the collected files declares the class.
     */
    public function isDeclared(string $class): bool
    {
        return $this->index->isDeclared($class);
    }

    /**
     * @return array<string, true> lower-case names of all methods the collected files declare
     */
    public function declaredMethods(): array
    {
        return $this->index->methods();
    }

    /**
     * Second pass: checks a file.
     *
     * @param string       $file          path relative to the plugin root (for path-restricted matchers)
     * @param list<string> $valueServices services of the plugin that are no objects
     *
     * @return list<array{rule: string, line: int, subject: ?string, argument?: ?string}>|int hits, or the line of the syntax error
     */
    public function analyze(string $code, string $file, array $valueServices = []): array|int
    {
        $statements = $this->parse($code);
        if (\is_int($statements)) {
            return $statements;
        }
        $nameResolver = new NameResolver();
        $types = new TypeResolver($this->types, $this->index, $nameResolver->getNameContext(), $this->signatures, $file);
        $visitor = new RuleVisitor(
            $this->matchers,
            $types,
            $this->index,
            $file,
            $this->signatures,
            new ValueTypes($types, $this->index, $this->signatures),
            $valueServices,
            $this->classExists,
            new BranchCondition($types, $this->index, $this->shopwareVersion, $this->coreClassExists)
        );
        (new NodeTraverser($nameResolver, $visitor))->traverse($statements);
        foreach ($visitor->requestedServices() as $id) {
            $this->requestedServices[$id] = true;
        }

        return $visitor->hits();
    }

    /**
     * Service IDs that the analysed files read from the container.
     *
     * @return array<string, true>
     */
    public function requestedServices(): array
    {
        return $this->requestedServices;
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
