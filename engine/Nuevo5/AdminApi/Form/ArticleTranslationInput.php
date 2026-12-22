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

use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks of the translations of an article (step C3c10, docs/BACKEND-ARCHITEKTUR.md) and the merge with the stored
 * translation.
 *
 * The field names are those of Shopware_Components_Translation for the object types "article" and "variant" (the
 * component maps them to its stored keys, e.g. "name" to "txtArtikel"); free text fields are stored as
 * "__attribute_<column>", links, downloads and image titles ("articleimage") as "description", configurator groups
 * ("configuratorgroup") as "name" and "description", configurator options ("configuratoroption") as "name", as the
 * shop reads them. An empty value (null or only blanks) removes the
 * translation of the field, so that the shop shows the original (or the translation of the fallback shop), as an
 * empty field in the translation window of the Ext JS backend.
 */
final class ArticleTranslationInput
{
    /**
     * Translatable fields of the article (object type "article") with their maximum length. "additionalText",
     * "packUnit" and "shippingTime" belong to the main variant, which keeps its translation in the article
     * translation (type "variantMain" of the Ext JS module).
     */
    public const ARTICLE_FIELDS = [
        'name' => 255,
        'description' => ArticleInput::MAX_TEXT_LENGTH,
        'descriptionLong' => ArticleInput::MAX_HTML_LENGTH,
        'keywords' => 255,
        'metaTitle' => 255,
        'additionalText' => 255,
        'packUnit' => 255,
        'shippingTime' => 255,
    ];

    /**
     * Translatable fields of a variant (object type "variant").
     */
    public const VARIANT_FIELDS = [
        'additionalText' => 255,
        'packUnit' => 255,
        'shippingTime' => 255,
    ];

    /**
     * Translatable fields of a configurator group (object type "configuratorgroup", shared by all articles).
     */
    public const GROUP_FIELDS = [
        'name' => 255,
        'description' => ArticleInput::MAX_TEXT_LENGTH,
    ];

    /**
     * Translatable fields of a configurator option (object type "configuratoroption", shared by all articles).
     */
    public const OPTION_FIELDS = [
        'name' => 255,
    ];

    /**
     * Fields with HTML (HTML editor in the new backend, TinyMCE in the Ext JS backend).
     */
    public const HTML_FIELDS = ['descriptionLong'];

    /**
     * Maximum length of a link or download name, as the column of the original.
     */
    public const NAME_LENGTH = 255;

    /**
     * Prefix of the free text fields in the stored translation (CrudServiceInterface::EXT_JS_PREFIX).
     */
    public const ATTRIBUTE_PREFIX = '__attribute_';

    /**
     * At most so many variants in one request.
     */
    public const MAX_VARIANTS = 100;

    /**
     * At most so many configurator groups or options in one request.
     */
    public const MAX_CONFIGURATOR_ROWS = 1000;

    /**
     * Checks a map of translated texts: only the given fields, strings or null, not too long.
     *
     * @param array<string, int> $fields allowed field names with their maximum length
     *
     * @return array{values: array<string, string|null>, errors: list<array{field: string, code: string}>}
     */
    public static function texts(mixed $input, array $fields, string $prefix): array
    {
        $values = [];
        $errors = [];
        if ($input === null) {
            return ['values' => [], 'errors' => []];
        }
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return ['values' => [], 'errors' => [['field' => rtrim($prefix, '.'), 'code' => 'type']]];
        }
        foreach ($input as $name => $value) {
            $name = (string) $name;
            if (!isset($fields[$name])) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'unknown'];
                continue;
            }
            if ($value !== null && !\is_string($value)) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'type'];
                continue;
            }
            if ($value !== null && mb_strlen($value) > $fields[$name]) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'too_long'];
                continue;
            }
            if (!TranslationStore::isStorable($value)) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'characters'];
                continue;
            }
            $values[$name] = self::clean($value);
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Checks the translated names of links or downloads: a list of {"id": int, "value": string|null} with ids of
     * the article ($known).
     *
     * @param list<int> $known
     *
     * @return array{values: array<int, string|null>, errors: list<array{field: string, code: string}>}
     */
    public static function names(mixed $input, array $known, string $prefix): array
    {
        if ($input === null) {
            return ['values' => [], 'errors' => []];
        }
        if (!\is_array($input) || !array_is_list($input)) {
            return ['values' => [], 'errors' => [['field' => $prefix, 'code' => 'type']]];
        }
        $values = [];
        $errors = [];
        foreach ($input as $index => $row) {
            $field = $prefix . '.' . $index;
            if (!\is_array($row) || !\is_int($row['id'] ?? null) || !\array_key_exists('value', $row)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            if (!\in_array($row['id'], $known, true)) {
                $errors[] = ['field' => $field . '.id', 'code' => 'not_found'];
                continue;
            }
            $value = $row['value'];
            if ($value !== null && !\is_string($value)) {
                $errors[] = ['field' => $field . '.value', 'code' => 'type'];
                continue;
            }
            if ($value !== null && mb_strlen($value) > self::NAME_LENGTH) {
                $errors[] = ['field' => $field . '.value', 'code' => 'too_long'];
                continue;
            }
            if (!TranslationStore::isStorable($value)) {
                $errors[] = ['field' => $field . '.value', 'code' => 'characters'];
                continue;
            }
            $values[$row['id']] = self::clean($value);
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Checks a list of objects with translated texts: [{"id": int, "values": {field: string|null}}] with ids from
     * $known, at most {@see self::MAX_CONFIGURATOR_ROWS}. Rows without changes are left out.
     *
     * @param list<int>          $known
     * @param array<string, int> $fields allowed field names with their maximum length
     *
     * @return array{values: array<int, array<string, string|null>>, errors: list<array{field: string, code: string}>}
     */
    public static function rows(mixed $input, array $known, array $fields, string $prefix): array
    {
        if ($input === null) {
            return ['values' => [], 'errors' => []];
        }
        if (!\is_array($input) || !array_is_list($input)) {
            return ['values' => [], 'errors' => [['field' => $prefix, 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_CONFIGURATOR_ROWS) {
            return ['values' => [], 'errors' => [['field' => $prefix, 'code' => 'too_many']]];
        }
        $values = [];
        $errors = [];
        foreach ($input as $index => $row) {
            $field = $prefix . '.' . $index;
            if (!\is_array($row) || !\is_int($row['id'] ?? null)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            if (!\in_array($row['id'], $known, true)) {
                $errors[] = ['field' => $field . '.id', 'code' => 'not_found'];
                continue;
            }
            foreach (array_keys($row) as $key) {
                if ($key !== 'id' && $key !== 'values') {
                    $errors[] = ['field' => $field . '.' . $key, 'code' => 'unknown'];
                }
            }
            $checked = self::texts($row['values'] ?? null, $fields, $field . '.values.');
            array_push($errors, ...$checked['errors']);
            if ($checked['values'] !== []) {
                $values[$row['id']] = array_merge($values[$row['id']] ?? [], $checked['values']);
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Stored translation with the changed fields: a changed field replaces the stored one, an empty one removes
     * it. Everything else (fields of other forms or plugins) stays as stored.
     *
     * @param array<string, mixed>       $stored
     * @param array<string, string|null> $changes
     *
     * @return array<string, mixed>
     */
    public static function merge(array $stored, array $changes): array
    {
        foreach ($changes as $name => $value) {
            if ($value === null) {
                unset($stored[$name]);
            } else {
                $stored[$name] = $value;
            }
        }

        return $stored;
    }

    /**
     * Value of a field in a stored translation; null if not translated.
     *
     * @param array<mixed> $stored
     */
    public static function stored(array $stored, string $name): ?string
    {
        $value = $stored[$name] ?? null;
        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }

        return \is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * Value the shop shows for a field: the translation of the shop, else that of the fallback shop, else the
     * original; with its source.
     *
     * @param array<mixed> $own
     * @param array<mixed> $fallback
     *
     * @return array{value: string|null, source: 'translation'|'fallback'|'original'}
     */
    public static function effective(array $own, array $fallback, ?string $original, string $name): array
    {
        $value = self::stored($own, $name);
        if ($value !== null) {
            return ['value' => $value, 'source' => 'translation'];
        }
        $value = self::stored($fallback, $name);
        if ($value !== null) {
            return ['value' => $value, 'source' => 'fallback'];
        }

        return ['value' => $original, 'source' => 'original'];
    }

    private static function clean(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }
}
