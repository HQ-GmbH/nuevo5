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

namespace Nuevo5\AdminApi\Form;

/**
 * Cross-selling, links and downloads of an article (step C3c8, docs/BACKEND-ARCHITEKTUR.md): checks the request body
 * of PUT /articles/{id}/cross-selling. Each part is optional; a part that is sent replaces the stored list.
 *
 * Links only with http or https (decided 19.12.2026): the shop puts them into href attributes, so "javascript:",
 * "data:" and similar schemes are refused on the server. The Ext JS module checked the URL only in the browser
 * (vtype "url").
 */
final class ArticleCrossSellingInput
{
    public const PARTS = ['accessories', 'similar', 'streams', 'links', 'downloads'];

    /**
     * Entries per list, as a limit against oversized bodies.
     */
    public const MAX_ROWS = 500;

    /**
     * Length of s_articles_information.description, .link and s_articles_downloads.description, .filename.
     */
    public const TEXT_LENGTH = 255;

    /**
     * @param array<string, mixed> $body
     *
     * @return array{
     *     accessories: list<array{id: int, mutual: bool}>|null,
     *     similar: list<array{id: int, mutual: bool}>|null,
     *     streams: list<int>|null,
     *     links: list<array{id: int|null, name: string, link: string, newWindow: bool}>|null,
     *     downloads: list<array{id: int|null, name: string, file: string}>|null,
     *     errors: list<array{field: string, code: string}>
     * }
     */
    public static function check(array $body): array
    {
        $result = ['accessories' => null, 'similar' => null, 'streams' => null, 'links' => null, 'downloads' => null, 'errors' => []];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, self::PARTS, true)) {
                $result['errors'][] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        foreach (self::PARTS as $part) {
            if (!\array_key_exists($part, $body)) {
                continue;
            }
            $rows = $body[$part];
            if (!\is_array($rows) || !array_is_list($rows)) {
                $result['errors'][] = ['field' => $part, 'code' => 'type'];
                continue;
            }
            if (\count($rows) > self::MAX_ROWS) {
                $result['errors'][] = ['field' => $part, 'code' => 'too_many'];
                continue;
            }
            if ($part === 'accessories') {
                $checked = self::references($rows, $part);
                $result['accessories'] = $checked['rows'];
            } elseif ($part === 'similar') {
                $checked = self::references($rows, $part);
                $result['similar'] = $checked['rows'];
            } elseif ($part === 'streams') {
                $checked = self::streams($rows);
                $result['streams'] = $checked['rows'];
            } elseif ($part === 'links') {
                $checked = self::links($rows);
                $result['links'] = $checked['rows'];
            } else {
                $checked = self::downloads($rows);
                $result['downloads'] = $checked['rows'];
            }
            array_push($result['errors'], ...$checked['errors']);
        }

        return $result;
    }

    /**
     * True for an absolute http or https URL with a host and without spaces or control characters.
     */
    public static function isWebLink(string $link): bool
    {
        if ($link === '' || preg_match('/[\s\x00-\x1f\x7f]/u', $link) === 1) {
            return false;
        }
        $parts = parse_url($link);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        return \in_array(strtolower($parts['scheme']), ['http', 'https'], true) && $parts['host'] !== '';
    }

    /**
     * @param list<mixed> $rows
     *
     * @return array{rows: list<array{id: int, mutual: bool}>, errors: list<array{field: string, code: string}>}
     */
    private static function references(array $rows, string $part): array
    {
        $result = [];
        $errors = [];
        $seen = [];
        foreach ($rows as $index => $row) {
            $field = $part . '.' . $index;
            $id = \is_array($row) ? ArticlePropertyInput::id($row['id'] ?? null) : null;
            if ($id === null) {
                $errors[] = ['field' => $field . '.id', 'code' => 'required'];
                continue;
            }
            $mutual = $row['mutual'] ?? false;
            if (!\is_bool($mutual)) {
                $errors[] = ['field' => $field . '.mutual', 'code' => 'type'];
                continue;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $result[] = ['id' => $id, 'mutual' => $mutual];
        }

        return ['rows' => $result, 'errors' => $errors];
    }

    /**
     * @param list<mixed> $rows
     *
     * @return array{rows: list<int>, errors: list<array{field: string, code: string}>}
     */
    private static function streams(array $rows): array
    {
        $result = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $id = ArticlePropertyInput::id(\is_array($row) ? ($row['id'] ?? null) : $row);
            if ($id === null) {
                $errors[] = ['field' => 'streams.' . $index . '.id', 'code' => 'required'];
                continue;
            }
            if (!\in_array($id, $result, true)) {
                $result[] = $id;
            }
        }

        return ['rows' => $result, 'errors' => $errors];
    }

    /**
     * @param list<mixed> $rows
     *
     * @return array{rows: list<array{id: int|null, name: string, link: string, newWindow: bool}>, errors: list<array{field: string, code: string}>}
     */
    private static function links(array $rows): array
    {
        $result = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $field = 'links.' . $index;
            if (!\is_array($row)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $id = self::optionalId($row, $field, $errors);
            $name = self::text($row['name'] ?? '', $field . '.name', false, $errors);
            $link = self::text($row['link'] ?? null, $field . '.link', true, $errors);
            if ($link !== null && !self::isWebLink($link)) {
                $errors[] = ['field' => $field . '.link', 'code' => 'web_link'];
                $link = null;
            }
            $newWindow = $row['newWindow'] ?? true;
            if (!\is_bool($newWindow)) {
                $errors[] = ['field' => $field . '.newWindow', 'code' => 'type'];
                continue;
            }
            if ($id === false || $name === null || $link === null) {
                continue;
            }
            $result[] = ['id' => $id, 'name' => $name, 'link' => $link, 'newWindow' => $newWindow];
        }

        return ['rows' => $result, 'errors' => $errors];
    }

    /**
     * @param list<mixed> $rows
     *
     * @return array{rows: list<array{id: int|null, name: string, file: string}>, errors: list<array{field: string, code: string}>}
     */
    private static function downloads(array $rows): array
    {
        $result = [];
        $errors = [];
        foreach ($rows as $index => $row) {
            $field = 'downloads.' . $index;
            if (!\is_array($row)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $id = self::optionalId($row, $field, $errors);
            $name = self::text($row['name'] ?? '', $field . '.name', false, $errors);
            $file = self::text($row['file'] ?? null, $field . '.file', true, $errors);
            if ($id === false || $name === null || $file === null) {
                continue;
            }
            $result[] = ['id' => $id, 'name' => $name, 'file' => $file];
        }

        return ['rows' => $result, 'errors' => $errors];
    }

    /**
     * Id of a stored row, null for a new row, false if invalid (error added).
     *
     * @param array<mixed>                             $row
     * @param list<array{field: string, code: string}> $errors
     */
    private static function optionalId(array $row, string $field, array &$errors): int|false|null
    {
        if (!\array_key_exists('id', $row) || $row['id'] === null) {
            return null;
        }
        $id = ArticlePropertyInput::id($row['id']);
        if ($id === null) {
            $errors[] = ['field' => $field . '.id', 'code' => 'type'];

            return false;
        }

        return $id;
    }

    /**
     * Trimmed text; null if invalid (error added).
     *
     * @param list<array{field: string, code: string}> $errors
     */
    private static function text(mixed $value, string $field, bool $required, array &$errors): ?string
    {
        if (!\is_string($value)) {
            $errors[] = ['field' => $field, 'code' => $value === null && $required ? 'required' : 'type'];

            return null;
        }
        $value = trim($value);
        if ($required && $value === '') {
            $errors[] = ['field' => $field, 'code' => 'required'];

            return null;
        }
        if (mb_strlen($value) > self::TEXT_LENGTH) {
            $errors[] = ['field' => $field, 'code' => 'too_long'];

            return null;
        }

        return $value;
    }
}
