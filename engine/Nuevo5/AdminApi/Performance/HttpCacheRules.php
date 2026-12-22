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

namespace Nuevo5\AdminApi\Performance;

/**
 * Rules of the HTTP cache (plugin "HttpCache"): one per line, "<page> <seconds>" and "<page> <tag>,<tag>". A page is
 * "module/controller" or "module/controller/action". The shop needs exactly one space in every line, therefore the
 * new backend only ever writes that format.
 */
final class HttpCacheRules
{
    public const MAX_RULES = 200;

    /**
     * 30 days; longer times are mistakes in most cases
     */
    public const MAX_SECONDS = 2592000;

    private const PAGE = '~^[a-z][a-z0-9_]*(?:/[a-z][a-z0-9_]*){1,2}$~iD';

    private const TAG = '/^[a-z0-9_-]{1,50}$/iD';

    /**
     * Lines that do not fit the format are not left out: their value is null, so that the user can correct them.
     *
     * @return list<array{page: string, seconds: int|null}>
     */
    public static function readTimes(mixed $stored): array
    {
        return array_map(
            static fn (array $line): array => ['page' => $line[0], 'seconds' => ctype_digit($line[1]) ? (int) $line[1] : null],
            self::lines($stored)
        );
    }

    /**
     * @return list<array{page: string, tags: list<string>}>
     */
    public static function readExceptions(mixed $stored): array
    {
        return array_map(
            static fn (array $line): array => ['page' => $line[0], 'tags' => array_values(array_filter(array_map(trim(...), explode(',', $line[1])), static fn (string $tag): bool => $tag !== ''))],
            self::lines($stored)
        );
    }

    /**
     * @return array{value: string, errors: list<array{field: string, code: string}>}
     */
    public static function writeTimes(mixed $rows, string $field): array
    {
        return self::write($rows, $field, 'seconds', static function (mixed $seconds): string|false {
            return \is_int($seconds) && $seconds >= 0 && $seconds <= self::MAX_SECONDS ? (string) $seconds : false;
        });
    }

    /**
     * @return array{value: string, errors: list<array{field: string, code: string}>}
     */
    public static function writeExceptions(mixed $rows, string $field): array
    {
        return self::write($rows, $field, 'tags', static function (mixed $tags): string|false {
            if (!\is_array($tags) || $tags === [] || \count($tags) > 20) {
                return false;
            }
            foreach ($tags as $tag) {
                if (!\is_string($tag) || preg_match(self::TAG, $tag) !== 1) {
                    return false;
                }
            }

            return implode(',', array_unique($tags));
        });
    }

    /**
     * @param callable(mixed): (string|false) $format
     *
     * @return array{value: string, errors: list<array{field: string, code: string}>}
     */
    private static function write(mixed $rows, string $field, string $key, callable $format): array
    {
        if (!\is_array($rows) || !array_is_list($rows)) {
            return ['value' => '', 'errors' => [['field' => $field, 'code' => 'type']]];
        }
        if (\count($rows) > self::MAX_RULES) {
            return ['value' => '', 'errors' => [['field' => $field, 'code' => 'too_many']]];
        }
        $lines = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $prefix = $field . '.' . $index . '.';
            if (!\is_array($row) || array_diff(array_keys($row), ['page', $key]) !== []) {
                $errors[] = ['field' => $field . '.' . $index, 'code' => 'type'];
                continue;
            }
            $page = $row['page'] ?? null;
            if (!\is_string($page) || preg_match(self::PAGE, $page) !== 1) {
                $errors[] = ['field' => $prefix . 'page', 'code' => 'invalid'];
                continue;
            }
            // The shop compares without upper and lower case, the last line would win
            if (isset($lines[strtolower($page)])) {
                $errors[] = ['field' => $prefix . 'page', 'code' => 'duplicate'];
                continue;
            }
            $value = $format($row[$key] ?? null);
            if ($value === false) {
                $errors[] = ['field' => $prefix . $key, 'code' => 'invalid'];
            }
            $lines[strtolower($page)] = $page . ' ' . $value;
        }

        return ['value' => implode("\n", $lines), 'errors' => $errors];
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private static function lines(mixed $stored): array
    {
        $lines = [];
        foreach (preg_split('/\R/', \is_string($stored) ? $stored : '') ?: [] as $line) {
            $parts = preg_split('/\s+/', trim($line), 2) ?: [''];
            if ($parts[0] !== '') {
                $lines[] = [$parts[0], $parts[1] ?? ''];
            }
        }

        return $lines;
    }
}
