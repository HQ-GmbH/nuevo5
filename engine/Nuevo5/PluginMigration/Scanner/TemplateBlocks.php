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

namespace Nuevo5\PluginMigration\Scanner;

/**
 * The {block} tags of a Smarty template with their nesting. Finds new blocks inside an overridden block that use
 * {$smarty.block.parent}: Smarty 3.1.12 of Shopware 5.7.20 put the content of the overridden outer block there, Smarty 4
 * stops because the new block has no parent.
 */
final class TemplateBlocks
{
    /**
     * @param list<array{name: ?string, plain: bool, line: int, open: array{int, int}, close: array{int, int}}> $blocks
     * @param list<list<int>>                                                                                   $uses   blocks around each use of the parent content, outermost first
     */
    private function __construct(
        private readonly array $blocks,
        private readonly array $uses,
    ) {
    }

    public static function parse(string $template): self
    {
        $text = TemplateAnalyzer::blank($template);
        preg_match_all('/\{block\b(?<attributes>(?:[^{}"\']|"[^"]*"|\'[^\']*\')*)\}|(?<close>\{\/block\})|(?<parent>\$smarty\.block\.parent\b|\{block_parent\})/', $text, $tags, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        $blocks = [];
        $close = [];
        $uses = [];
        $stack = [];
        foreach ($tags as $tag) {
            $offset = $tag[0][1];
            $length = \strlen((string) $tag[0][0]);
            if ($tag['parent'][0] !== null) {
                $uses[] = $stack;
            } elseif ($tag['close'][0] !== null) {
                $index = array_pop($stack);
                if ($index === null) {
                    return new self([], []);
                }
                $close[$index] = [$offset, $length];
            } else {
                [$name, $plain] = self::name((string) $tag['attributes'][0]);
                $blocks[] = ['name' => $name, 'plain' => $plain, 'line' => substr_count($text, "\n", 0, $offset) + 1, 'open' => [$offset, $length]];
                $stack[] = \count($blocks) - 1;
            }
        }

        // Tags that do not match: say nothing about the nesting
        if ($stack !== []) {
            return new self([], []);
        }
        $closed = [];
        foreach ($blocks as $index => $block) {
            $closed[] = $block + ['close' => $close[$index] ?? [0, 0]];
        }

        return new self($closed, $uses);
    }

    /**
     * @return array<string, true> names of the blocks
     */
    public function names(): array
    {
        return array_fill_keys(array_filter(array_column($this->blocks, 'name'), is_string(...)), true);
    }

    /**
     * True if a use of the parent content lies in a block inside another one.
     */
    public function usesParent(): bool
    {
        return array_filter($this->uses, static fn (array $around): bool => \count($around) > 1) !== [];
    }

    /**
     * New blocks (name not known elsewhere) inside a known block that use the content of a parent block.
     *
     * @param array<string, true> $known names of the blocks in the templates of the shop and in other files of the plugin
     *
     * @return list<array{line: int, name: string}>
     */
    public function withoutParent(array $known): array
    {
        $found = [];
        foreach ($this->uses as $around) {
            $new = [];
            foreach (array_reverse($around) as $index) {
                $block = $this->blocks[$index];
                if ($block['name'] === null) {
                    break;
                }
                if (isset($known[$block['name']])) {
                    $found += $new;
                    break;
                }
                $new[$index] = ['line' => $block['line'], 'name' => $block['name']];
            }
        }
        ksort($found);

        return array_values($found);
    }

    /**
     * Removes the tags of blocks and keeps their content and the line numbers. Blocks with further attributes (append,
     * prepend, hide) stay.
     *
     * @param array<int, list<string>> $names names of the blocks by line of their opening tag
     */
    public static function removeTags(string $template, array $names): string
    {
        $tags = [];
        foreach (self::parse($template)->blocks as $block) {
            if ($block['plain'] && \in_array($block['name'], $names[$block['line']] ?? [], true)) {
                $tags[] = $block['open'];
                $tags[] = $block['close'];
            }
        }
        rsort($tags);
        foreach ($tags as [$offset, $length]) {
            $before = substr($template, 0, $offset);
            $after = substr($template, $offset + $length);
            $lineStart = (int) strrpos("\n" . $before, "\n");
            if (trim(substr($before, $lineStart)) === '' && preg_match('/^[ \t]*(?=\r?\n|$)/', $after, $match)) {
                // The tag was alone on its line
                $before = substr($before, 0, $lineStart);
                $after = substr($after, \strlen($match[0]));
            }
            $template = $before . $after;
        }

        return $template;
    }

    /**
     * @return array{?string, bool} name (null: built at runtime) and whether the tag has no other attribute
     */
    private static function name(string $attributes): array
    {
        $attributes = trim($attributes);
        if (!preg_match('/(?:^|\s)name\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\']+)/', $attributes, $match) && !preg_match('/^("[^"]*"|\'[^\']*\'|[^\s"\'=]+)(?=\s|$)/', $attributes, $match)) {
            return [null, false];
        }
        $name = trim($match[1], '"\'');

        return [$name === '' || preg_match('/[$`{]/', $name) ? null : $name, trim(str_replace($match[0], '', $attributes)) === ''];
    }
}
