<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Input;

use Closure;
use DateTimeImmutable;

/**
 * Checks a synonym group with its synonyms (tables s_plugin_hq_enterprise_search_synonym_groups and …_synonyms),
 * with the fields of the Ext JS module (view/detail/synonym_group/synonym_group.js).
 *
 * The synonyms end up comma-separated in the synonym filter of the Elasticsearch index (AnalyzerSettings), so commas,
 * "=>" and line breaks are not allowed in a synonym. The redirect URL and the banner links are sent to the visitor's
 * browser: only http(s) addresses and paths in the shop.
 */
final class SynonymGroupInput
{
    public const MAX_SYNONYMS = 1000;
    public const MAX_TEXT = 255;
    public const MAX_HTML = 65535;
    public const DATE_FORMAT = 'Y-m-d H:i:s';

    /** Fields of the answer that are ignored when sent back */
    private const READ_ONLY = ['id', 'shopName', 'synonymCount'];

    private const TEXT_FIELDS = ['normalSearchHeader', 'normalSearchDescription', 'ajaxSearchHeader', 'ajaxSearchDescription'];
    private const URL_FIELDS = ['normalSearchRedirectUrl', 'normalSearchLink', 'ajaxSearchLink'];
    private const MEDIA_FIELDS = ['normalSearchBanner', 'ajaxSearchBanner'];

    /**
     * Columns written by save(); SQL identifiers come from this list, never from the request.
     */
    public const COLUMNS = [
        'shopId', 'groupName', 'active', 'normalSearchValidFrom', 'normalSearchValidTo', 'normalSearchRedirectUrl',
        'normalSearchEmotionId', 'normalSearchProductStreamId', 'normalSearchBanner', 'normalSearchLink',
        'normalSearchHeader', 'normalSearchDescription', 'ajaxSearchBanner', 'ajaxSearchLink', 'ajaxSearchHeader',
        'ajaxSearchDescription',
    ];

    /**
     * @param array<mixed>               $body
     * @param Closure(string, int): bool $exists checks a reference: ("shop" | "emotion" | "productStream", id)
     *
     * @return array{row: array<string, int|string|null>, synonyms: list<string>, errors: list<array{field: string, code: string}>}
     */
    public static function validate(array $body, Closure $exists): array
    {
        $errors = [];
        $row = [];

        foreach (array_keys($body) as $key) {
            $key = (string) $key;
            if (!\in_array($key, self::COLUMNS, true) && $key !== 'synonyms' && !\in_array($key, self::READ_ONLY, true)) {
                $errors[] = ['field' => $key, 'code' => 'unknown'];
            }
        }

        $shopId = $body['shopId'] ?? null;
        if (!\is_int($shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => $shopId === null ? 'required' : 'type'];
        } elseif ($shopId < 1 || !$exists('shop', $shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => 'option'];
        } else {
            $row['shopId'] = $shopId;
        }

        $name = $body['groupName'] ?? null;
        if (!\is_string($name)) {
            $errors[] = ['field' => 'groupName', 'code' => $name === null ? 'required' : 'type'];
        } elseif (trim($name) === '') {
            $errors[] = ['field' => 'groupName', 'code' => 'required'];
        } elseif (mb_strlen(trim($name)) > self::MAX_TEXT) {
            $errors[] = ['field' => 'groupName', 'code' => 'length'];
        } else {
            $row['groupName'] = trim($name);
        }

        $active = $body['active'] ?? false;
        if (!\is_bool($active)) {
            $errors[] = ['field' => 'active', 'code' => 'type'];
        } else {
            $row['active'] = $active ? 1 : 0;
        }

        $from = self::date($body, 'normalSearchValidFrom', $errors);
        $to = self::date($body, 'normalSearchValidTo', $errors);
        if ($from !== false && $to !== false) {
            if ($from !== null && $to !== null && $to <= $from) {
                $errors[] = ['field' => 'normalSearchValidTo', 'code' => 'min'];
            } else {
                $row['normalSearchValidFrom'] = $from?->format(self::DATE_FORMAT);
                $row['normalSearchValidTo'] = $to?->format(self::DATE_FORMAT);
            }
        }

        foreach (self::URL_FIELDS as $field) {
            $value = self::text($body, $field, self::MAX_TEXT, $errors);
            if ($value === null) {
                continue;
            }
            if (!self::isAllowedUrl($value)) {
                $errors[] = ['field' => $field, 'code' => 'url'];
                continue;
            }
            $row[$field] = $value;
        }

        foreach (self::MEDIA_FIELDS as $field) {
            $value = self::text($body, $field, self::MAX_TEXT, $errors);
            if ($value === null) {
                continue;
            }
            if (preg_match('/[\s<>"\'\\\\]/u', $value) === 1) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $row[$field] = $value;
        }

        foreach (self::TEXT_FIELDS as $field) {
            $value = self::text($body, $field, self::MAX_HTML, $errors);
            if ($value !== null) {
                $row[$field] = $value;
            }
        }

        foreach (['normalSearchEmotionId' => 'emotion', 'normalSearchProductStreamId' => 'productStream'] as $field => $type) {
            $value = $body[$field] ?? null;
            if ($value === null) {
                $row[$field] = null;
            } elseif (!\is_int($value)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
            } elseif ($value < 1 || !$exists($type, $value)) {
                $errors[] = ['field' => $field, 'code' => 'option'];
            } else {
                $row[$field] = $value;
            }
        }

        $synonyms = self::synonyms($body['synonyms'] ?? [], $errors);

        return ['row' => $row, 'synonyms' => $synonyms, 'errors' => $errors];
    }

    /**
     * Redirect targets and banner links: empty, an http(s) address or a path in the shop ("/…", not "//…").
     */
    public static function isAllowedUrl(string $value): bool
    {
        if ($value === '') {
            return true;
        }
        if (preg_match('/[\x00-\x20<>"\'\\\\\x7f]/', $value) === 1) {
            return false;
        }
        if (str_starts_with($value, '/')) {
            return !str_starts_with($value, '//');
        }
        if (preg_match('#^https?://[^/?\#]+#i', $value) !== 1) {
            return false;
        }

        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * A synonym as stored in the index: not empty, without separators of the synonym filter.
     */
    public static function isAllowedSynonym(string $value): bool
    {
        return $value !== ''
            && mb_strlen($value) <= self::MAX_TEXT
            && preg_match('/[,\r\n\t\x00-\x1f\x7f]/', $value) !== 1
            && !str_contains($value, '=>');
    }

    /**
     * @param array<mixed>                                $body
     * @param list<array{field: string, code: string}> $errors
     */
    private static function text(array $body, string $field, int $maxLength, array &$errors): ?string
    {
        $value = $body[$field] ?? '';
        if (!\is_string($value)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return null;
        }
        $value = trim($value);
        if (mb_strlen($value) > $maxLength) {
            $errors[] = ['field' => $field, 'code' => 'length'];

            return null;
        }

        return $value;
    }

    /**
     * @param array<mixed>                                $body
     * @param list<array{field: string, code: string}> $errors
     *
     * @return DateTimeImmutable|false|null false if invalid
     */
    private static function date(array $body, string $field, array &$errors): DateTimeImmutable|false|null
    {
        $value = $body[$field] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!' . self::DATE_FORMAT, $value);
        if ($date === false || $date->format(self::DATE_FORMAT) !== $value) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return false;
        }

        return $date;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<string>
     */
    private static function synonyms(mixed $value, array &$errors): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            $errors[] = ['field' => 'synonyms', 'code' => 'type'];

            return [];
        }
        if (\count($value) > self::MAX_SYNONYMS) {
            $errors[] = ['field' => 'synonyms', 'code' => 'max'];

            return [];
        }

        $synonyms = [];
        $seen = [];
        foreach ($value as $index => $item) {
            $field = 'synonyms.' . $index;
            if (\is_array($item) && \is_string($item['name'] ?? null)) {
                $item = $item['name'];
            }
            if (!\is_string($item)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            $item = trim($item);
            if ($item === '') {
                $errors[] = ['field' => $field, 'code' => 'required'];
                continue;
            }
            if (mb_strlen($item) > self::MAX_TEXT) {
                $errors[] = ['field' => $field, 'code' => 'length'];
                continue;
            }
            if (!self::isAllowedSynonym($item)) {
                $errors[] = ['field' => $field, 'code' => 'characters'];
                continue;
            }
            $key = mb_strtolower($item);
            if (isset($seen[$key])) {
                $errors[] = ['field' => $field, 'code' => 'duplicate'];
                continue;
            }
            $seen[$key] = true;
            $synonyms[] = $item;
        }

        return $synonyms;
    }
}
