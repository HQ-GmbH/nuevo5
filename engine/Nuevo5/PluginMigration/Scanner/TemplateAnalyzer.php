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
 * Applies the template matchers (regular expressions) to Smarty templates. Smarty comments and {literal} blocks are
 * blanked out first (line breaks are kept, so line numbers stay correct).
 */
final class TemplateAnalyzer
{
    /**
     * @param list<array{rule: string, matcher: array<string, mixed>}> $matchers
     */
    public function __construct(private readonly array $matchers)
    {
    }

    /**
     * @return list<array{rule: string, line: int, subject: ?string}>
     */
    public function analyze(string $content): array
    {
        $content = self::blank($content);
        $hits = [];
        foreach ($this->matchers as $entry) {
            if (!preg_match_all((string) $entry['matcher']['pattern'], $content, $matches, \PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as [, $offset]) {
                $line = substr_count($content, "\n", 0, $offset) + 1;
                $hits[$entry['rule'] . ':' . $line] = ['rule' => $entry['rule'], 'line' => $line, 'subject' => null];
            }
        }

        return array_values($hits);
    }

    /**
     * The template with Smarty comments and {literal} blocks replaced by spaces.
     */
    public static function blank(string $content): string
    {
        $replace = static fn (array $match): string => preg_replace('/[^\n]/', ' ', $match[0]) ?? '';

        $content = preg_replace_callback('/\{\*.*?\*\}/s', $replace, $content) ?? $content;

        return preg_replace_callback('/\{literal\}.*?\{\/literal\}/s', $replace, $content) ?? $content;
    }
}
