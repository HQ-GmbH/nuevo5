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

namespace Nuevo5\AdminApi\Order;

/**
 * Finds amounts, periods and dates that are written out in the text of a mail template. They stay the same whatever
 * voucher is chosen. What the template takes from variables is not found.
 */
final class FixedVoucherDetails
{
    private const LIMIT = 5;

    private const NUMBER = '\d+(?:[.,]\d+)*';

    private const CURRENCY = '€|EUR\b|Euro\b|\$|USD\b|£|GBP\b|CHF\b';

    private const WORDS = 'ein|einen|eine|einem|einer|zwei|drei|vier|fünf|sechs|sieben|acht|neun|zehn|elf|zwölf|vierzehn|dreißig'
        . '|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|fourteen|thirty';

    private const UNITS = 'Tage?n?|Wochen?|Monate?n?|Jahre?n?|days?|weeks?|months?|years?';

    /**
     * @param list<string> $texts Smarty source, as text or HTML
     *
     * @return list<string> as written in the template, each once
     */
    public static function find(array $texts): array
    {
        $patterns = [
            '/(?<![\w.,])' . self::NUMBER . '\s?(?:' . self::CURRENCY . '|%|Prozent\b|percent\b)/iu',
            '/(?<!\w)(?:' . self::CURRENCY . ')\s?' . self::NUMBER . '/iu',
            '/(?<![\w.,])(?:\d+|' . self::WORDS . ')\s(?:' . self::UNITS . ')\b/iu',
            '/(?<!\d)(?:\d{1,2}\.\s?\d{1,2}\.\s?\d{4}|\d{1,2}\/\d{1,2}\/\d{4}|\d{4}-\d{2}-\d{2})(?!\d)/u',
        ];
        $found = [];
        foreach ($texts as $text) {
            $visible = self::visible($text);
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $visible, $matches);
                foreach ($matches[0] as $match) {
                    $found[mb_strtolower($match)] ??= $match;
                }
            }
        }

        return \array_slice(array_values($found), 0, self::LIMIT);
    }

    /**
     * The text without comments, commands and variables of Smarty and without HTML.
     */
    private static function visible(string $text): string
    {
        $text = (string) preg_replace(['/\{\*.*?\*\}/s', '/<(style|script)\b.*?<\/\1>/is'], ' ', $text);
        do {
            // From the inside to the outside: {include file="string:{config name=emailheaderplain}"}
            $text = (string) preg_replace('/\{[^{}\s][^{}]*\}/', '|', $text, -1, $count);
        } while ($count > 0);
        $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', $text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text);
    }
}
