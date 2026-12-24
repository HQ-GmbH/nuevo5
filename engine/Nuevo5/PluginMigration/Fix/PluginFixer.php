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

namespace Nuevo5\PluginMigration\Fix;

use Nuevo5\PluginMigration\Fix\Fixer\TextFixer;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Report\ScanReport;
use Nuevo5\PluginMigration\Rule\Rule;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PhpVersion;
use PhpParser\PrettyPrinter\Standard;

/**
 * Applies the fixers of the rules with findings to the files of a scanned plugin (PHP, services.xml, templates). Returns the
 * changed contents; writing them (into a copy of the plugin) is up to the caller. Unchanged code keeps its formatting
 * (format-preserving printer of nikic/php-parser).
 */
final class PluginFixer
{
    private readonly Parser $parser;

    public function __construct(private readonly FixerRegistry $fixers)
    {
        $this->parser = (new ParserFactory())->createForVersion(PhpVersion::fromComponents(8, 3));
    }

    public static function createDefault(): self
    {
        return new self(FixerRegistry::createDefault());
    }

    /**
     * @param string $directory the directory that was scanned (the plugin root or a directory above it)
     *
     * @return list<FilePatch>
     */
    public function fix(ScanReport $report, string $directory): array
    {
        $root = PluginInfoReader::findRoot($directory);
        $lines = [];
        $rules = [];
        foreach ($report->findings as $finding) {
            $fixer = self::fixerKey($finding->rule);
            if ($fixer === null || (!$this->fixers->get($fixer) instanceof TextFixer && !str_ends_with(strtolower($finding->file), '.php'))) {
                continue;
            }
            $known = $lines[$finding->file][$fixer][$finding->line] ?? null;
            $lines[$finding->file][$fixer][$finding->line] = Finding::joinArguments(\is_string($known) ? $known : null, $finding->fixArgument) ?? true;
            $rules[$finding->file][$fixer][$finding->rule->id] = true;
        }
        if ($lines === []) {
            return [];
        }

        $context = new FixContext($this->declaredMethods($report, $root), $report->plugin->name, $report->plugin->version);
        $patches = [];
        ksort($lines);
        foreach ($lines as $file => $byFixer) {
            $path = $root . '/' . $file;
            $code = is_file($path) && !is_link($path) ? file_get_contents($path) : false;
            if ($code === false) {
                continue;
            }
            $fixed = $this->fixCode($code, $byFixer, $context);
            if ($fixed !== null && $fixed !== $code) {
                $ids = [];
                foreach ($rules[$file] as $ruleIds) {
                    $ids = array_merge($ids, array_keys($ruleIds));
                }
                sort($ids);
                $patches[] = new FilePatch($file, $code, $fixed, $ids);
            }
        }

        return $patches;
    }

    /**
     * @param array<string, array<int, string|true>> $linesByFixer lines with findings by fixer; the value is the argument
     *                                                             of the finding, if any
     */
    public function fixCode(string $code, array $linesByFixer, FixContext $context): ?string
    {
        $text = $code;
        foreach ($linesByFixer as $key => $lines) {
            $fixer = $this->fixers->get($key);
            if ($fixer instanceof TextFixer) {
                $text = $fixer->fixText($text, $lines, $context);
                unset($linesByFixer[$key]);
            }
        }
        $changed = $text === $code ? null : $text;
        if ($linesByFixer === []) {
            return $changed;
        }

        try {
            $oldStatements = $this->parser->parse($text) ?? [];
        } catch (\PhpParser\Error) {
            return $changed;
        }
        $oldTokens = $this->parser->getTokens();
        $statements = (new NodeTraverser(new CloningVisitor()))->traverse($oldStatements);
        (new NodeTraverser(new NameResolver(null, ['replaceNodes' => false])))->traverse($statements);

        $changes = 0;
        foreach ($linesByFixer as $key => $lines) {
            $fixer = $this->fixers->get($key);
            if (!$fixer instanceof Fixer\Fixer) {
                continue;
            }
            $visitor = $fixer->createVisitor($lines, $context);
            $statements = (new NodeTraverser($visitor))->traverse($statements);
            $changes += $visitor instanceof Fixer\LineVisitor ? $visitor->changes : 0;
        }
        if ($changes === 0) {
            return $changed;
        }

        return (new Standard())->printFormatPreserving($statements, $oldStatements, $oldTokens);
    }

    private static function fixerKey(Rule $rule): ?string
    {
        $key = $rule->fix['fixer'] ?? null;

        return \is_string($key) ? $key : null;
    }

    /**
     * @return array<string, true>
     */
    private function declaredMethods(ScanReport $report, string $root): array
    {
        $methods = [];
        $finder = new NodeFinder();
        foreach ($report->phpFiles as $file) {
            $code = @file_get_contents($root . '/' . $file);
            if ($code === false) {
                continue;
            }
            try {
                $statements = $this->parser->parse($code) ?? [];
            } catch (\PhpParser\Error) {
                continue;
            }
            foreach ($finder->findInstanceOf($statements, Node\Stmt\ClassMethod::class) as $method) {
                $methods[$method->name->toLowerString()] = true;
            }
        }

        return $methods;
    }
}
