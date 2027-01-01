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

namespace Nuevo5\AdminApi\Shipping;

/**
 * Reads own SQL of a shipping method before the database sees it. The shop puts it between parentheses into a larger
 * query, so it must be one complete expression that only reads.
 *
 * This is no protection against the author, who needs the privilege "sql_rule": it keeps the trial free of side effects
 * and refuses what would break the query around it. It also keeps passwords, keys and sessions out of the result, as the
 * privilege is no right to read those. Own SQL of product exports and the additional columns of the basket use the same
 * rules. Tables and columns of plugins are only recognised by their names.
 */
final class SqlGuard
{
    /**
     * Functions and keywords that wait, lock, write, read files or change the session, although a query that only reads
     * may contain them.
     */
    private const WORDS = [
        'sleep', 'benchmark', 'get_lock', 'release_lock', 'release_all_locks', 'is_free_lock', 'is_used_lock', 'load_file', 'outfile', 'dumpfile', 'into',
        'last_insert_id', 'nextval', 'lastval', 'setval', 'master_pos_wait', 'source_pos_wait', 'master_gtid_wait', 'wait_for_executed_gtid_set',
        'wait_until_sql_thread_after_gtids', 'sys_exec', 'sys_eval', 'sys_get', 'sys_set', 'procedure', 'xmltype',
        // "TABLE name" stands for "SELECT * FROM name"
        'table',
        // Passwords, sessions, keys, bank data and mails with links to confirm something
        's_core_auth', 's_core_auth_attributes', 's_core_auth_config', 's_core_sessions', 's_core_sessions_backend', 's_core_optin', 's_core_config_values', 's_core_licenses',
        's_core_payment_data', 's_core_payment_instance', 's_benchmark_config', 's_mail_log', 's_nuevo5_webhook', 's_order_basket_signatures',
        'information_schema', 'performance_schema', 'mysql', 'sys',
        // Columns; s_user itself is needed. Technical identifiers such as temporaryID and sUniqueID are no part of a condition
        'confirmationkey', 'hash', 'temporaryid', 'suniqueid',
    ];

    /**
     * Names of tables and columns that contain one of these words
     */
    private const SECRET = '[\w$]*(?:password|passwd|passwort|secret|token|api_?key)[\w$]*';

    /**
     * Tables that own SQL may use, but not with "*", as they have a column with a password, key or session
     */
    private const NOT_AS_A_WHOLE = ['s_user', 's_order', 's_order_basket', 's_order_comparisons', 's_order_documents', 's_order_notes', 's_emarketing_lastarticles', 's_emotion', 's_export'];

    /**
     * Letters the database takes for an ASCII letter in a name
     */
    private const LIKE_ASCII = ["\u{212A}" => 'k', "\u{17F}" => 's', "\u{130}" => 'i', "\u{131}" => 'i'];

    /**
     * @return array{code: string, term: string|null}|null null if the text may be tried. Codes: "not_allowed" (term: what
     *                                                     is not allowed), "quotes" and "parentheses" (not closed)
     */
    public static function check(string $sql): ?array
    {
        if (!mb_check_encoding($sql, 'UTF-8')) {
            return ['code' => 'not_allowed', 'term' => null];
        }
        $length = \strlen($sql);
        $depth = 0;
        $words = '';
        for ($i = 0; $i < $length; ++$i) {
            $character = $sql[$i];
            if ($character === "'" || $character === '"' || $character === '`') {
                $end = self::endOfQuote($sql, $i);
                if ($end === null) {
                    return ['code' => 'quotes', 'term' => $character];
                }
                // A name in backticks can also be a function. It ends with the quote: the next word may follow directly
                $words .= $character === '`' ? ' ' . self::name(substr($sql, $i + 1, $end - $i - 1)) . ' ' : "''";
                $i = $end;
                continue;
            }
            $pair = substr($sql, $i, 2);
            if ($pair === '/*') {
                $end = strpos($sql, '*/', $i + 2);
                // The database runs the content of /*! … */ and follows the hints in /*+ … */
                if ($end === false || preg_match('/^\/\*(?:M?!|\+)/', substr($sql, $i, 4)) === 1) {
                    return ['code' => 'not_allowed', 'term' => '/*'];
                }
                $words .= ' ';
                $i = $end + 1;
                continue;
            }
            if ($character === '#' || ($pair === '--' && ($i + 2 >= $length || ctype_space($sql[$i + 2]) || ctype_cntrl($sql[$i + 2])))) {
                return ['code' => 'not_allowed', 'term' => $character === '#' ? '#' : '--'];
            }
            // End of the query, placeholders and variables of the session
            if (str_contains(";?:@\0", $character)) {
                return ['code' => 'not_allowed', 'term' => $character === "\0" ? null : $character];
            }
            if ($character === '(') {
                ++$depth;
            } elseif ($character === ')' && --$depth < 0) {
                return ['code' => 'parentheses', 'term' => ')'];
            }
            $words .= $character;
        }
        if ($depth > 0) {
            return ['code' => 'parentheses', 'term' => '('];
        }
        if (trim($words) === '') {
            return ['code' => 'syntax', 'term' => null];
        }
        $words = strtr($words, self::LIKE_ASCII);
        // A word may follow a number directly: "1.5INTO"
        $words = preg_replace('/(?<![\w$])((?:\d+\.\d*|\.\d+)(?:e[+-]?\d+)?|\d+e[+-]?\d+)(?=[a-z_])/i', '$1 ', $words);
        if ($words === null) {
            return ['code' => 'not_allowed', 'term' => null];
        }
        if (preg_match('/(?<![\w$])(' . implode('|', self::WORDS) . '|' . self::SECRET . ')(?![\w$])/i', $words, $match) === 1) {
            return ['code' => 'not_allowed', 'term' => $match[1]];
        }
        if (preg_match('/\b(for\s+(?:update|share)|lock\s+in|next\s+value|previous\s+value)\b/i', $words, $match) === 1) {
            return ['code' => 'not_allowed', 'term' => (string) preg_replace('/\s+/', ' ', $match[1])];
        }
        $term = self::readsWholeRow($words) ? '*' : self::readsSession($words);

        return $term !== null ? ['code' => 'not_allowed', 'term' => $term] : null;
    }

    /**
     * Whether "*" stands for the columns of a table that must not be read completely. Outside of a subquery these are the
     * tables of the query around it.
     */
    private static function readsWholeRow(string $words): bool
    {
        if (preg_match('/\b(?:union|intersect|except|minus)\b/i', $words) !== 1) {
            // EXISTS does not use the values
            $words = (string) preg_replace('/\b(exists\s*\(\s*select)\s*(?:[\w$]+\s*\.\s*)?\*(?=\s*from\b)/i', '$1 1 ', $words);
        }
        // A number with a point is no table: "1.*2"
        $name = '(?=\d*[a-z_$\x80-\xFF])[\w$\x80-\xFF]++';
        preg_match_all('/(?:^|,|(?<![\w$.])(?:select|distinct|distinctrow|all|straight_join|high_priority|sql_\w+)|(?<![\w$\x80-\xFF])' . $name . '\s*\.)\s*\*/i', $words, $matches, \PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [, $offset]) {
            if (substr_count($words, '(', 0, $offset) === substr_count($words, ')', 0, $offset)) {
                return true;
            }
        }

        return $matches[0] !== [] && preg_match('/(?<![\w$])(?:' . implode('|', self::NOT_AS_A_WHOLE) . ')(?![\w$])/i', $words) === 1;
    }

    /**
     * The session belongs to a basket and connects its rows, so it can be compared with that of another row, but not read.
     */
    private static function readsSession(string $words): ?string
    {
        $column = '(?<![\w$])(?:[\w$]++\s*\.\s*){0,2}sessionid(?![\w$])';
        $rest = (string) preg_replace([
            '/' . $column . '\s*(?:=|<=>|<>|!=)\s*' . $column . '/i',
            '/' . $column . '\s+(?:not\s+)?in\s*\(\s*select\s+(?:distinct\s+)?' . $column . '(?=\s+from\b)/i',
            '/' . $column . '\s+is\s+(?:not\s+)?null\b/i',
            '/\bgroup\s+by\s+' . $column . '/i',
            '/\busing\s*\(\s*sessionid\s*\)/i',
        ], ' ', $words);

        return preg_match('/(?<![\w$])sessionid(?![\w$])/i', $rest, $match) === 1 ? $match[0] : null;
    }

    /**
     * Name from backticks without the characters that mean something outside of them.
     */
    private static function name(string $quoted): string
    {
        return (ctype_digit($quoted[0] ?? '') ? '_' : '') . strtr($quoted, '(),*', '____');
    }

    private static function endOfQuote(string $sql, int $start): ?int
    {
        $quote = $sql[$start];
        $length = \strlen($sql);
        for ($i = $start + 1; $i < $length; ++$i) {
            if ($sql[$i] === '\\' && $quote !== '`') {
                ++$i;
            } elseif ($sql[$i] === $quote) {
                if (($sql[$i + 1] ?? '') !== $quote) {
                    return $i;
                }
                ++$i;
            }
        }

        return null;
    }
}
