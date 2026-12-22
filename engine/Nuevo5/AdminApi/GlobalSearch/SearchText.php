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

namespace Nuevo5\AdminApi\GlobalSearch;

/**
 * Patterns for LIKE from the text the user typed.
 */
final class SearchText
{
    /**
     * "abc%": only this form uses an index.
     */
    public static function prefix(string $text): string
    {
        return addcslashes($text, '%_\\') . '%';
    }

    public static function contains(string $text): string
    {
        return '%' . self::prefix($text);
    }

    /**
     * First and last name in both orders for "Miriam Beispiel" and "Beispiel, Miriam"; one word is the last name.
     *
     * @return list<array{last: string, first: string}> prefixes; an empty first name matches all
     */
    public static function names(string $term): array
    {
        $words = preg_split('/[\s,]+/u', $term, -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if (\count($words) < 2) {
            return $words === [] ? [] : [['last' => self::prefix($words[0]), 'first' => '%']];
        }
        $first = array_shift($words);
        $rest = implode(' ', $words);
        $last = array_pop($words);
        $start = trim($first . ' ' . implode(' ', $words));

        $names = [
            // "Miriam Beispiel", "Anna Maria Beispiel"
            ['last' => self::prefix((string) $last), 'first' => self::prefix($start)],
            // "Beispiel Miriam"
            ['last' => self::prefix($first), 'first' => self::prefix($rest)],
            // "van der Beispiel" as last name only
            ['last' => self::prefix($first . ' ' . $rest), 'first' => '%'],
        ];
        if ($start !== $first) {
            // "Miriam van der Beispiel"
            $names[] = ['last' => self::prefix($rest), 'first' => self::prefix($first)];
        }

        return $names;
    }
}
