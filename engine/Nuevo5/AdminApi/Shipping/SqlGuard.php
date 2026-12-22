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
 * and refuses what would break the query around it.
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
        // Passwords and sessions
        's_core_auth', 's_core_auth_config', 's_core_sessions', 's_core_sessions_backend', 's_nuevo5_admin_api_token', 'information_schema', 'performance_schema', 'mysql', 'sys',
    ];

    /**
     * @return array{code: string, term: string|null}|null null if the text may be tried. Codes: "not_allowed" (term: what
     *                                                     is not allowed), "quotes" and "parentheses" (not closed)
     */
    public static function check(string $sql): ?array
    {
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
                // A name in backticks can also be a function
                $words .= $character === '`' ? ' ' . substr($sql, $i + 1, $end - $i - 1) : ' ';
                $i = $end;
                continue;
            }
            $pair = substr($sql, $i, 2);
            if ($pair === '/*') {
                $end = strpos($sql, '*/', $i + 2);
                // The database runs the content of /*! … */
                if ($end === false || preg_match('/^\/\*M?!/', substr($sql, $i, 4)) === 1) {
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
        if (preg_match('/(?<![A-Za-z0-9_$])(' . implode('|', self::WORDS) . ')(?![A-Za-z0-9_$])/i', $words, $match) === 1) {
            return ['code' => 'not_allowed', 'term' => $match[1]];
        }
        if (preg_match('/\b(for\s+(?:update|share)|lock\s+in|next\s+value|previous\s+value)\b/i', $words, $match) === 1) {
            return ['code' => 'not_allowed', 'term' => (string) preg_replace('/\s+/', ' ', $match[1])];
        }

        return trim($words) === '' && !str_contains($sql, "'") && !str_contains($sql, '"') ? ['code' => 'syntax', 'term' => null] : null;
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
