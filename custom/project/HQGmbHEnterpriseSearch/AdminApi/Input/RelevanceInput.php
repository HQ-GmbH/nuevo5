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

/**
 * Checks a relevance entry (table s_plugin_hq_enterprise_search_relevance): which field of the product index is
 * searched with which query type and boost, as in the Ext JS module (view/detail/relevance/relevance.js).
 *
 * The fields come from the product mapping (Components/MappingAnalyzer). Without a reachable Elasticsearch server the
 * mapping is unknown; then only the form of the field name is checked.
 */
final class RelevanceInput
{
    /** Same values as the constants QUERY_* of Models\Relevance */
    public const QUERY_TYPES = ['fuzzy', 'prefix', 'match'];
    public const MAX_BOOST = 10000.0;
    public const MAX_TEXT = 255;

    /** Columns written on save; SQL identifiers come from this list, never from the request. */
    public const COLUMNS = ['name', 'boost', 'field', 'queryType', 'shopId', 'active'];

    private const READ_ONLY = ['id'];

    /**
     * @param array<mixed>        $body
     * @param list<string>|null   $fields      field names of the product mapping, null if unknown
     * @param Closure(int): bool  $shopExists
     *
     * @return array{row: array<string, int|float|string>, errors: list<array{field: string, code: string}>}
     */
    public static function validate(array $body, ?array $fields, Closure $shopExists): array
    {
        $errors = [];
        $row = [];

        foreach (array_keys($body) as $key) {
            $key = (string) $key;
            if (!\in_array($key, self::COLUMNS, true) && !\in_array($key, self::READ_ONLY, true)) {
                $errors[] = ['field' => $key, 'code' => 'unknown'];
            }
        }

        $name = $body['name'] ?? null;
        if (!\is_string($name)) {
            $errors[] = ['field' => 'name', 'code' => $name === null ? 'required' : 'type'];
        } elseif (trim($name) === '') {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        } elseif (mb_strlen(trim($name)) > self::MAX_TEXT) {
            $errors[] = ['field' => 'name', 'code' => 'length'];
        } else {
            $row['name'] = trim($name);
        }

        $boost = $body['boost'] ?? null;
        if (!\is_int($boost) && !\is_float($boost)) {
            $errors[] = ['field' => 'boost', 'code' => $boost === null ? 'required' : 'type'];
        } elseif (\is_float($boost) && !is_finite($boost)) {
            $errors[] = ['field' => 'boost', 'code' => 'type'];
        } elseif ($boost < 0) {
            $errors[] = ['field' => 'boost', 'code' => 'min'];
        } elseif ($boost > self::MAX_BOOST) {
            $errors[] = ['field' => 'boost', 'code' => 'max'];
        } else {
            $row['boost'] = (float) $boost;
        }

        $field = $body['field'] ?? null;
        if (!\is_string($field)) {
            $errors[] = ['field' => 'field', 'code' => $field === null ? 'required' : 'type'];
        } elseif ($field === '') {
            $errors[] = ['field' => 'field', 'code' => 'required'];
        } elseif (!self::isFieldName($field) || ($fields !== null && !\in_array($field, $fields, true))) {
            $errors[] = ['field' => 'field', 'code' => 'option'];
        } else {
            $row['field'] = $field;
        }

        $type = $body['queryType'] ?? null;
        if (!\is_string($type)) {
            $errors[] = ['field' => 'queryType', 'code' => $type === null ? 'required' : 'type'];
        } elseif (!\in_array($type, self::QUERY_TYPES, true)) {
            $errors[] = ['field' => 'queryType', 'code' => 'option'];
        } else {
            $row['queryType'] = $type;
        }

        // The Ext JS module always stores shop 1; the search uses every active entry regardless of the shop.
        $shopId = $body['shopId'] ?? 1;
        if (!\is_int($shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => 'type'];
        } elseif ($shopId < 1 || !$shopExists($shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => 'option'];
        } else {
            $row['shopId'] = $shopId;
        }

        $active = $body['active'] ?? true;
        if (!\is_bool($active)) {
            $errors[] = ['field' => 'active', 'code' => 'type'];
        } else {
            $row['active'] = $active ? 1 : 0;
        }

        return ['row' => $row, 'errors' => $errors];
    }

    /**
     * Field path of the product mapping, e.g. "name" or "attributes.core.hq_keywords".
     */
    public static function isFieldName(string $value): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*){0,5}$/', $value) === 1 && \strlen($value) <= self::MAX_TEXT;
    }
}
