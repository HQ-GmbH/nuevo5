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

namespace Nuevo5\Tools\AdminApi;

use RuntimeException;

/**
 * Merges the OpenAPI description of the Admin API: docs/admin-api/openapi/_common.yaml (head, tags, shared
 * components) and one file per module (tags, paths, components) become docs/admin-api/openapi.yaml.
 *
 * Works on the text, not on parsed data: wording, order and folded texts of the parts stay as written, and values such
 * as "{}" and "[]" cannot be mixed up by a YAML dumper. The parts must be indented with two spaces.
 */
final class OpenApiMerger
{
    public const COMMON = '_common';

    private const HEADER = <<<'YAML'
        # nuevo5 Admin API – OpenAPI description
        # SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
        # Generated from docs/admin-api/openapi/*.yaml: do not edit, change the file of the module and run
        #     php tools/admin-api/openapi.php
        # After a merge conflict in this file run the command, too. tests/Unit/AdminApi/OpenApiDocumentationTest.php
        # reports an outdated file and routes that are missing here.

        YAML;

    private const COMMON_KEYS = ['openapi', 'info', 'servers', 'tags', 'security', 'components'];

    private const MODULE_KEYS = ['tags', 'paths', 'components'];

    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @return list<string> module names, sorted, without the common part
     */
    public function modules(): array
    {
        $modules = [];
        foreach (glob($this->directory . '/*.yaml') ?: [] as $file) {
            $name = basename($file, '.yaml');
            if ($name !== self::COMMON) {
                $modules[] = $name;
            }
        }
        sort($modules);

        return $modules;
    }

    /**
     * @throws RuntimeException if a part has an unexpected structure or two parts define the same tag, path or component
     */
    public function merge(): string
    {
        $common = $this->read(self::COMMON, self::COMMON_KEYS);
        foreach (self::COMMON_KEYS as $key) {
            if (!isset($common[$key])) {
                throw new RuntimeException(sprintf('%s.yaml: "%s" is missing', self::COMMON, $key));
            }
        }

        $tags = [$common['tags']];
        $paths = [];
        $components = [];
        $origin = [];
        self::claimTags($origin, $this->body($common['tags']), self::COMMON);
        $this->collectComponents(self::COMMON, $common['components'], $components, $origin);

        foreach ($this->modules() as $module) {
            $part = $this->read($module, self::MODULE_KEYS);
            if (isset($part['tags'])) {
                $body = $this->body($part['tags']);
                self::claimTags($origin, $body, $module);
                $tags[] = $body;
            }
            if (isset($part['paths'])) {
                foreach (self::blocks($this->body($part['paths']), 2, $module) as $path => $block) {
                    self::claim($origin, 'path ' . $path, $module);
                    $paths[] = $block;
                }
            }
            if (isset($part['components'])) {
                $this->collectComponents($module, $part['components'], $components, $origin);
            }
        }

        $merged = self::HEADER . $common['openapi'] . $common['info'] . $common['servers'] . implode('', $tags)
            . "paths:\n" . implode('', $paths) . $common['security'] . "components:\n";
        foreach ($components as $section => $blocks) {
            $merged .= '  ' . $section . ":\n" . implode('', $blocks);
        }

        return $merged;
    }

    /**
     * @param list<string> $allowed
     *
     * @return array<string, string> top-level key => its lines
     */
    private function read(string $name, array $allowed): array
    {
        $file = $this->directory . '/' . $name . '.yaml';
        $text = is_file($file) ? file_get_contents($file) : false;
        if ($text === false) {
            throw new RuntimeException(sprintf('Cannot read %s', $file));
        }
        // The comment at the top of the file describes the part and is not merged
        $text = (string) preg_replace('/\A(?:#[^\n]*\n|\n)+/', '', rtrim(str_replace("\r\n", "\n", $text)) . "\n");

        $blocks = self::blocks($text, 0, $name);
        $unknown = array_diff(array_keys($blocks), $allowed);
        if ($unknown !== []) {
            throw new RuntimeException(sprintf('%s.yaml: only %s allowed, found: %s', $name, implode(', ', $allowed), implode(', ', $unknown)));
        }

        return $blocks;
    }

    /**
     * @param array<string, list<string>> $components
     * @param array<string, string>       $origin
     */
    private function collectComponents(string $name, string $block, array &$components, array &$origin): void
    {
        foreach (self::blocks($this->body($block), 2, $name) as $section => $sectionBlock) {
            foreach (self::blocks($this->body($sectionBlock), 4, $name) as $component => $lines) {
                self::claim($origin, $section . ' ' . $component, $name);
                $components[$section][] = $lines;
            }
        }
    }

    /**
     * Lines below the key of a block.
     */
    private function body(string $block): string
    {
        [$first, $body] = explode("\n", $block, 2);
        if (!str_ends_with($first, ':')) {
            throw new RuntimeException(sprintf('Leave out empty sections and write the content below the key: "%s"', trim($first)));
        }

        return $body;
    }

    /**
     * Splits lines into blocks by the keys at one level of indentation. Comments belong to the key that follows.
     *
     * @return array<string, string>
     */
    private static function blocks(string $text, int $indent, string $name): array
    {
        $blocks = [];
        $current = null;
        $pending = '';
        foreach (explode("\n", rtrim($text, "\n")) as $line) {
            $depth = \strlen($line) - \strlen(ltrim($line, ' '));
            $content = ltrim($line, ' ');
            if ($content === '' || ($depth === $indent && $content[0] === '#')) {
                $pending .= $line . "\n";
                continue;
            }
            if ($depth === $indent && preg_match('/^([^\s:#\'"-][^\s:]*):(?:\s|$)/', $content, $match) === 1) {
                $current = $match[1];
                if (isset($blocks[$current])) {
                    throw new RuntimeException(sprintf('%s.yaml: "%s" is defined twice', $name, $current));
                }
                $blocks[$current] = $pending . $line . "\n";
                $pending = '';
                continue;
            }
            if ($current === null || $depth <= $indent) {
                throw new RuntimeException(sprintf('%s.yaml: unexpected line, a key with %d spaces was expected: "%s"', $name, $indent, $line));
            }
            $blocks[$current] .= $pending . $line . "\n";
            $pending = '';
        }
        if ($current !== null) {
            $blocks[$current] .= $pending;
        }

        return $blocks;
    }

    /**
     * Tag names are unique in an OpenAPI document. Every entry starts with its name, so no YAML parser is needed here.
     *
     * @param array<string, string> $origin
     */
    private static function claimTags(array &$origin, string $body, string $name): void
    {
        $found = false;
        foreach (explode("\n", $body) as $line) {
            $content = ltrim($line, ' ');
            if ($content === '' || $content[0] === '#' || ($found && str_starts_with($line, '   '))) {
                continue;
            }
            if (preg_match('/^  - name: ([a-z0-9]+(?:-[a-z0-9]+)*)$/', $line, $match) !== 1) {
                throw new RuntimeException(sprintf('%s.yaml: a tag must start with "  - name: <lower case, digits, hyphens>", found: "%s"', $name, $line));
            }
            self::claim($origin, 'tag ' . $match[1], $name);
            $found = true;
        }
    }

    /**
     * @param array<string, string> $origin
     */
    private static function claim(array &$origin, string $what, string $name): void
    {
        if (isset($origin[$what])) {
            throw new RuntimeException(sprintf('The %s is defined in %s.yaml and in %s.yaml', $what, $origin[$what], $name));
        }
        $origin[$what] = $name;
    }
}
