<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Dbal;

use Closure;
use PDOException;
use Throwable;

/**
 * Comparisons with characters above U+FFFF, e.g. emojis.
 *
 * The connection uses utf8mb4, most columns are utf8mb3. To compare, the database converts a text to the character set
 * of the column, so that the index fits; for an emoji this is impossible and the statement fails ("Illegal mix of
 * collations"). Only then it is run again, with these texts marked as utf8mb4 expressions: now the database converts the
 * column instead. A utf8mb3 column never matches, a utf8mb4 column matches as usual. All other statements stay as they
 * are, with their indexes.
 *
 * Nothing is stored differently: of INSERT, REPLACE and UPDATE only the condition is marked, and the database refuses
 * a statement with this error before it changes a row.
 *
 * Used by the DBAL connection ({@see WideTextConnection}) and by Zend_Db ({@see ZendStatement}), which share one PDO.
 */
final class WideText
{
    /**
     * Illegal mix of two, three or more collations; MySQL 8: string or parameter that cannot be converted
     */
    private const ERRORS = [1267, 1270, 1271, 3854, 3988];

    /**
     * Strings, identifiers and comments as a whole; placeholders, brackets and WHERE
     */
    private const TOKENS = <<<'REGEX'
        ~'(?:[^'\\]++|\\.|'')*+'|"(?:[^"\\]++|\\.|"")*+"|`[^`]*+`|--[^\r\n]*+|/\*.*?\*/|::++|:\w++|\?|[()]|\bWHERE\b~is
        REGEX;

    /**
     * @template T
     *
     * @param array<mixed>       $values of the placeholders, by position from 0 or by name, with or without a colon
     * @param Closure(string): T $run
     *
     * @return T
     */
    public static function run(string $sql, array $values, Closure $run): mixed
    {
        try {
            return $run($sql);
        } catch (Throwable $exception) {
            $marked = self::isRefusedMix($exception) ? self::mark($sql, $values) : $sql;
            if ($marked === $sql) {
                throw $exception;
            }
            try {
                return $run($marked);
            } catch (Throwable) {
                // E.g. a text at a place that takes no expression
                throw $exception;
            }
        }
    }

    private static function isRefusedMix(Throwable $exception): bool
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof PDOException) {
                return \in_array((int) ($cause->errorInfo[1] ?? 0), self::ERRORS, true);
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $values
     */
    private static function mark(string $sql, array $values): string
    {
        $writes = preg_match('~^\s*+(?:/\*.*?\*/\s*+)*+(?:INSERT|REPLACE|UPDATE)\b~is', $sql) === 1;
        $inCondition = false;
        $depth = 0;
        $position = 0;

        return preg_replace_callback(self::TOKENS, static function (array $match) use ($values, $writes, &$inCondition, &$depth, &$position): string {
            $token = $match[0];
            $text = match ($token[0]) {
                '?' => $values[$position++] ?? null,
                ':' => $values[$token] ?? $values[substr($token, 1)] ?? null,
                "'", '"' => $token,
                default => null,
            };
            $depth += match ($token) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $inCondition = $inCondition || ($depth === 0 && strcasecmp($token, 'WHERE') === 0);

            // Lead bytes of the characters above U+FFFF
            return \is_string($text) && preg_match('/[\xF0-\xF4]/', $text) === 1 && ($inCondition || !$writes)
                ? '(CONVERT(' . $token . ' USING utf8mb4) COLLATE utf8mb4_unicode_ci)'
                : $token;
        }, $sql) ?? $sql;
    }
}
