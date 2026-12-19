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

use Nuevo5\AdminApi\Article\VariantCombinations;

/**
 * Checks of the request bodies for the variants of an article (step C3c6, docs/BACKEND-ARCHITEKTUR.md): the
 * configurator (groups, options, type, dependencies, price variations), the generation of variants in steps, new
 * numbers and taking over the data of the main variant. The fields of a single variant are checked as those of the
 * main variant ({@see ArticleInput}), the prices as those of the article page ({@see ArticlePriceInput}).
 *
 * Error codes: "type", "required", "unknown", "option" (unknown group or option, or an option that is not part of
 * the configurator), "duplicate", "empty" (group without options), "same" (dependency of an option on itself),
 * "min", "max", "length", "pattern" (number pattern with an unknown command or without {n} / {options.name}).
 */
final class ArticleVariantInput
{
    /**
     * Configurator types of s_article_configurator_sets.type: 0 standard, 1 selection, 2 picture.
     */
    public const TYPES = [0, 1, 2];

    public const MAX_STEP = 100;

    public const DEFAULT_STEP = 50;

    public const MAX_GROUPS = 20;

    public const MAX_RULES = 500;

    /**
     * Data of the main variant that can be taken over, as the dialog "Stammdaten übernehmen" of the Ext JS module
     * (Shopware_Controllers_Backend_Article::getMappingData); "translations" only when taking over afterwards.
     */
    public const MAPPING = ['settings', 'stock', 'prices', 'basePrice', 'purchasePrice', 'attributes'];

    /**
     * Checks the body of PUT /articles/{id}/configurator.
     *
     * @param array<string, mixed>   $body
     * @param array<int, list<int>>  $known          all configurator groups with their option ids
     * @param list<int>              $currentOptions options of the stored configurator, used for dependencies and
     *                                               price variations when "groups" is not sent
     *
     * @return array{values: array{type?: int, name?: string, public?: bool, groups?: list<array{id: int, options: list<int>}>, dependencies?: list<array{parentId: int, childId: int}>, priceVariations?: list<array{options: list<int>, variation: float, isGross: bool}>}, errors: list<array{field: string, code: string}>}
     */
    public static function configurator(array $body, array $known, array $currentOptions): array
    {
        $errors = [];
        $values = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['type', 'name', 'public', 'groups', 'dependencies', 'priceVariations'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        if (\array_key_exists('type', $body)) {
            if (!\is_int($body['type']) || !\in_array($body['type'], self::TYPES, true)) {
                $errors[] = ['field' => 'type', 'code' => 'option'];
            } else {
                $values['type'] = $body['type'];
            }
        }
        if (\array_key_exists('name', $body)) {
            $name = \is_string($body['name']) ? trim($body['name']) : null;
            if ($name === null) {
                $errors[] = ['field' => 'name', 'code' => 'type'];
            } elseif ($name === '') {
                $errors[] = ['field' => 'name', 'code' => 'required'];
            } elseif (mb_strlen($name) > 255) {
                $errors[] = ['field' => 'name', 'code' => 'length'];
            } else {
                $values['name'] = $name;
            }
        }
        if (\array_key_exists('public', $body)) {
            if (!\is_bool($body['public'])) {
                $errors[] = ['field' => 'public', 'code' => 'type'];
            } else {
                $values['public'] = $body['public'];
            }
        }

        $selected = $currentOptions;
        if (\array_key_exists('groups', $body)) {
            $groups = self::groups($body['groups'], $known, $errors);
            if ($groups !== null) {
                $values['groups'] = $groups;
                $selected = array_merge([], ...array_map(static fn (array $group): array => $group['options'], $groups));
            }
        }
        if (\array_key_exists('dependencies', $body)) {
            $dependencies = self::dependencies($body['dependencies'], $selected, $errors);
            if ($dependencies !== null) {
                $values['dependencies'] = $dependencies;
            }
        }
        if (\array_key_exists('priceVariations', $body)) {
            $variations = self::priceVariations($body['priceVariations'], $selected, $errors);
            if ($variations !== null) {
                $values['priceVariations'] = $variations;
            }
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Checks the body of POST /articles/{id}/variants/generate. "mode" is "replace" (Ext JS: "Überschreiben", all
     * variants new, the first combination goes to the main variant) or "merge" (Ext JS: "Zusammenführen", only
     * missing variants). "copy" names the data of the main variant the new variants get; prices always.
     *
     * @param array<string, mixed> $body
     *
     * @return array{values: array{mode: string, offset: int, limit: int, confirmed: bool, commands: list<string>, copy: array<string, bool>}, errors: list<array{field: string, code: string}>}
     */
    public static function generation(array $body): array
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['mode', 'offset', 'limit', 'confirmed', 'numberPattern', 'copy'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $mode = $body['mode'] ?? null;
        if (!\in_array($mode, ['replace', 'merge'], true)) {
            $errors[] = ['field' => 'mode', 'code' => $mode === null ? 'required' : 'option'];
            $mode = 'merge';
        }
        $confirmed = $body['confirmed'] ?? false;
        if (!\is_bool($confirmed)) {
            $errors[] = ['field' => 'confirmed', 'code' => 'type'];
            $confirmed = false;
        }
        $commands = self::pattern($body['numberPattern'] ?? VariantCombinations::DEFAULT_PATTERN, 'numberPattern', true, $errors);

        $copy = ['stock' => true, 'settings' => true, 'basePrice' => true, 'purchasePrice' => true, 'attributes' => true];
        if (\array_key_exists('copy', $body)) {
            if (!\is_array($body['copy']) || ($body['copy'] !== [] && array_is_list($body['copy']))) {
                $errors[] = ['field' => 'copy', 'code' => 'type'];
            } else {
                foreach ($body['copy'] as $name => $value) {
                    if (!\array_key_exists((string) $name, $copy)) {
                        $errors[] = ['field' => 'copy.' . $name, 'code' => 'unknown'];
                    } elseif (!\is_bool($value)) {
                        $errors[] = ['field' => 'copy.' . $name, 'code' => 'type'];
                    } else {
                        $copy[(string) $name] = $value;
                    }
                }
            }
        }

        return [
            'values' => [
                'mode' => (string) $mode,
                'offset' => self::integer($body, 'offset', 0, PHP_INT_MAX, 0, $errors),
                'limit' => self::integer($body, 'limit', 1, self::MAX_STEP, self::DEFAULT_STEP, $errors),
                'confirmed' => $confirmed,
                'commands' => $commands ?? [],
                'copy' => $copy,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Checks the body of POST /articles/{id}/variants/numbers ("Bestellnummern neu generieren").
     *
     * @param array<string, mixed> $body
     *
     * @return array{values: array{commands: list<string>, offset: int, limit: int}, errors: list<array{field: string, code: string}>}
     */
    public static function numbers(array $body): array
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['pattern', 'offset', 'limit'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        if (!\array_key_exists('pattern', $body)) {
            $errors[] = ['field' => 'pattern', 'code' => 'required'];
        }
        $commands = self::pattern($body['pattern'] ?? '', 'pattern', false, $errors);

        return [
            'values' => [
                'commands' => $commands ?? [],
                'offset' => self::integer($body, 'offset', 0, PHP_INT_MAX, 0, $errors),
                'limit' => self::integer($body, 'limit', 1, self::MAX_STEP, self::DEFAULT_STEP, $errors),
            ],
            'errors' => $errors,
        ];
    }

    /**
     * Checks the body of POST /articles/{id}/variants/apply-main-data ("Stammdaten übernehmen"): "fields" names the
     * data to take over (at least one), "variantIds" the variants (otherwise all, in steps with offset and limit),
     * "translations" also replaces the translations of the variants by those of the article.
     *
     * @param array<string, mixed> $body
     *
     * @return array{values: array{fields: list<string>, translations: bool, variantIds: list<int>|null, offset: int, limit: int}, errors: list<array{field: string, code: string}>}
     */
    public static function mapping(array $body): array
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['fields', 'translations', 'variantIds', 'offset', 'limit'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $fields = [];
        $input = $body['fields'] ?? null;
        if (!\is_array($input) || !array_is_list($input)) {
            $errors[] = ['field' => 'fields', 'code' => $input === null ? 'required' : 'type'];
        } else {
            foreach ($input as $index => $name) {
                if (!\is_string($name) || !\in_array($name, self::MAPPING, true)) {
                    $errors[] = ['field' => 'fields.' . $index, 'code' => 'option'];
                } elseif (!\in_array($name, $fields, true)) {
                    $fields[] = $name;
                }
            }
        }
        $translations = $body['translations'] ?? false;
        if (!\is_bool($translations)) {
            $errors[] = ['field' => 'translations', 'code' => 'type'];
            $translations = false;
        }
        if ($fields === [] && !$translations && !\in_array('fields', array_column($errors, 'field'), true)) {
            $errors[] = ['field' => 'fields', 'code' => 'required'];
        }
        $variantIds = null;
        if (\array_key_exists('variantIds', $body) && $body['variantIds'] !== null) {
            $variantIds = self::ids($body['variantIds'], 'variantIds', $errors);
        }

        return [
            'values' => [
                'fields' => $fields,
                'translations' => $translations,
                'variantIds' => $variantIds,
                'offset' => self::integer($body, 'offset', 0, PHP_INT_MAX, 0, $errors),
                'limit' => self::integer($body, 'limit', 1, self::MAX_STEP, self::DEFAULT_STEP, $errors),
            ],
            'errors' => $errors,
        ];
    }

    /**
     * A list of 1 to 100 distinct ids.
     *
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<int>
     */
    public static function ids(mixed $input, string $field, array &$errors): array
    {
        if (!\is_array($input) || !array_is_list($input) || $input === []) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return [];
        }
        if (\count($input) > self::MAX_STEP) {
            $errors[] = ['field' => $field, 'code' => 'length'];

            return [];
        }
        $ids = [];
        foreach ($input as $index => $id) {
            if (!\is_int($id) || $id < 1) {
                $errors[] = ['field' => $field . '.' . $index, 'code' => 'type'];
            } elseif (!\in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<int, list<int>>                    $known
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<array{id: int, options: list<int>}>|null
     */
    private static function groups(mixed $input, array $known, array &$errors): ?array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            $errors[] = ['field' => 'groups', 'code' => 'type'];

            return null;
        }
        if (\count($input) > self::MAX_GROUPS) {
            $errors[] = ['field' => 'groups', 'code' => 'length'];

            return null;
        }
        $groups = [];
        $seen = [];
        $failed = false;
        foreach ($input as $index => $group) {
            $field = 'groups.' . $index;
            if (!\is_array($group) || ($group !== [] && array_is_list($group))) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                $failed = true;
                continue;
            }
            foreach (array_keys($group) as $name) {
                if (!\in_array($name, ['id', 'options'], true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                    $failed = true;
                }
            }
            $id = $group['id'] ?? null;
            if (!\is_int($id) || !isset($known[$id])) {
                $errors[] = ['field' => $field . '.id', 'code' => 'option'];
                $failed = true;
                continue;
            }
            if (isset($seen[$id])) {
                $errors[] = ['field' => $field . '.id', 'code' => 'duplicate'];
                $failed = true;
                continue;
            }
            $seen[$id] = true;
            $options = $group['options'] ?? null;
            if (!\is_array($options) || !array_is_list($options)) {
                $errors[] = ['field' => $field . '.options', 'code' => 'type'];
                $failed = true;
                continue;
            }
            if ($options === []) {
                $errors[] = ['field' => $field . '.options', 'code' => 'empty'];
                $failed = true;
                continue;
            }
            $ids = [];
            foreach ($options as $position => $optionId) {
                if (!\is_int($optionId) || !\in_array($optionId, $known[$id], true)) {
                    $errors[] = ['field' => $field . '.options.' . $position, 'code' => 'option'];
                    $failed = true;
                } elseif (\in_array($optionId, $ids, true)) {
                    $errors[] = ['field' => $field . '.options.' . $position, 'code' => 'duplicate'];
                    $failed = true;
                } else {
                    $ids[] = $optionId;
                }
            }
            $groups[] = ['id' => $id, 'options' => $ids];
        }

        return $failed ? null : $groups;
    }

    /**
     * @param list<int>                                $selected
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<array{parentId: int, childId: int}>|null
     */
    private static function dependencies(mixed $input, array $selected, array &$errors): ?array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            $errors[] = ['field' => 'dependencies', 'code' => 'type'];

            return null;
        }
        if (\count($input) > self::MAX_RULES) {
            $errors[] = ['field' => 'dependencies', 'code' => 'length'];

            return null;
        }
        $result = [];
        $seen = [];
        $failed = false;
        foreach ($input as $index => $row) {
            $field = 'dependencies.' . $index;
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                $failed = true;
                continue;
            }
            foreach (array_keys($row) as $name) {
                if (!\in_array($name, ['parentId', 'childId'], true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                    $failed = true;
                }
            }
            $ids = [];
            foreach (['parentId', 'childId'] as $name) {
                $id = $row[$name] ?? null;
                if (!\is_int($id) || !\in_array($id, $selected, true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => $id === null ? 'required' : 'option'];
                    $failed = true;
                } else {
                    $ids[$name] = $id;
                }
            }
            if (!isset($ids['parentId'], $ids['childId'])) {
                continue;
            }
            if ($ids['parentId'] === $ids['childId']) {
                $errors[] = ['field' => $field . '.childId', 'code' => 'same'];
                $failed = true;
                continue;
            }
            $key = VariantCombinations::key([$ids['parentId'], $ids['childId']]);
            if (isset($seen[$key])) {
                $errors[] = ['field' => $field, 'code' => 'duplicate'];
                $failed = true;
                continue;
            }
            $seen[$key] = true;
            $result[] = ['parentId' => $ids['parentId'], 'childId' => $ids['childId']];
        }

        return $failed ? null : $result;
    }

    /**
     * @param list<int>                                $selected
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<array{options: list<int>, variation: float, isGross: bool}>|null
     */
    private static function priceVariations(mixed $input, array $selected, array &$errors): ?array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            $errors[] = ['field' => 'priceVariations', 'code' => 'type'];

            return null;
        }
        if (\count($input) > self::MAX_RULES) {
            $errors[] = ['field' => 'priceVariations', 'code' => 'length'];

            return null;
        }
        $result = [];
        $failed = false;
        foreach ($input as $index => $row) {
            $field = 'priceVariations.' . $index;
            if (!\is_array($row) || ($row !== [] && array_is_list($row))) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                $failed = true;
                continue;
            }
            foreach (array_keys($row) as $name) {
                if (!\in_array($name, ['options', 'variation', 'isGross'], true)) {
                    $errors[] = ['field' => $field . '.' . $name, 'code' => 'unknown'];
                    $failed = true;
                }
            }
            $options = $row['options'] ?? null;
            $ids = [];
            if (!\is_array($options) || !array_is_list($options) || $options === []) {
                $errors[] = ['field' => $field . '.options', 'code' => $options === null || $options === [] ? 'required' : 'type'];
                $failed = true;
            } else {
                foreach ($options as $position => $id) {
                    if (!\is_int($id) || !\in_array($id, $selected, true)) {
                        $errors[] = ['field' => $field . '.options.' . $position, 'code' => 'option'];
                        $failed = true;
                    } elseif (!\in_array($id, $ids, true)) {
                        $ids[] = $id;
                    }
                }
            }
            $variation = $row['variation'] ?? null;
            if ((!\is_int($variation) && !\is_float($variation)) || !is_finite((float) $variation)) {
                $errors[] = ['field' => $field . '.variation', 'code' => $variation === null ? 'required' : 'type'];
                $failed = true;
            } elseif (abs((float) $variation) > 9999999.999) {
                // decimal(10,3)
                $errors[] = ['field' => $field . '.variation', 'code' => 'max'];
                $failed = true;
            }
            $gross = $row['isGross'] ?? false;
            if (!\is_bool($gross)) {
                $errors[] = ['field' => $field . '.isGross', 'code' => 'type'];
                $failed = true;
            }
            if (!$failed) {
                $result[] = ['options' => $ids, 'variation' => (float) $variation, 'isGross' => (bool) $gross];
            }
        }

        return $failed ? null : $result;
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<string>|null
     */
    private static function pattern(mixed $pattern, string $field, bool $needsCounter, array &$errors): ?array
    {
        if (!\is_string($pattern)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return null;
        }
        if (mb_strlen($pattern) > 255) {
            $errors[] = ['field' => $field, 'code' => 'length'];

            return null;
        }
        $commands = VariantCombinations::parsePattern($pattern);
        // Without a counter (or the option names) all variants would get the same number
        $distinct = $commands !== null && (\in_array('n', $commands, true) || (!$needsCounter && \in_array('options.name', $commands, true)));
        if ($commands === null || !$distinct) {
            $errors[] = ['field' => $field, 'code' => 'pattern'];

            return null;
        }

        return $commands;
    }

    /**
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     */
    private static function integer(array $body, string $name, int $min, int $max, int $default, array &$errors): int
    {
        if (!\array_key_exists($name, $body)) {
            return $default;
        }
        $value = $body[$name];
        if (!\is_int($value)) {
            $errors[] = ['field' => $name, 'code' => 'type'];

            return $default;
        }
        if ($value < $min) {
            $errors[] = ['field' => $name, 'code' => 'min'];

            return $default;
        }
        if ($value > $max) {
            $errors[] = ['field' => $name, 'code' => 'max'];

            return $default;
        }

        return $value;
    }
}
