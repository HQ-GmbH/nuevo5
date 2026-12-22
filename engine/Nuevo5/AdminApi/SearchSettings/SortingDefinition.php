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

namespace Nuevo5\AdminApi\SearchSettings;

use Shopware\Bundle\SearchBundle\Sorting as S;

/**
 * Criteria of a sorting as stored in s_search_custom_sorting.sortings: {"class name": {named constructor arguments}},
 * for free text fields "class name|field". The order of the criteria is part of the value. The Admin API speaks of
 * types; class names never come from a client.
 *
 * Criteria of plugins have the type "unknown", keep their place and their stored arguments, and go only if a request
 * names them in "removeUnsupported".
 *
 * @phpstan-type Criterion array{type: string, direction?: string, field?: string, key?: string}
 */
final class SortingDefinition
{
    public const UNKNOWN = 'unknown';
    public const ATTRIBUTE = 'attribute';
    public const SEARCH_RANKING = 'searchRanking';
    public const DIRECTIONS = ['ASC', 'DESC'];
    public const MAX_CRITERIA = 20;

    private const TYPES = [
        'price' => S\PriceSorting::class,
        'name' => S\ProductNameSorting::class,
        'number' => S\ProductNumberSorting::class,
        'popularity' => S\PopularitySorting::class,
        'releaseDate' => S\ReleaseDateSorting::class,
        'stock' => S\ProductStockSorting::class,
        'manufacturer' => S\ManufacturerSorting::class,
        'deliveryTime' => S\DeliveryTimeSorting::class,
        self::SEARCH_RANKING => S\SearchRankingSorting::class,
        'manual' => S\ManualSorting::class,
        self::ATTRIBUTE => S\ProductAttributeSorting::class,
    ];

    /**
     * Kinds of criteria with the directions they allow.
     *
     * @return list<array{type: string, directions: list<string>}>
     */
    public static function describe(): array
    {
        return array_map(static fn (string $type): array => ['type' => $type, 'directions' => self::directions($type)], array_keys(self::TYPES));
    }

    /**
     * @return list<Criterion>
     */
    public static function read(?string $json): array
    {
        $criteria = [];
        foreach (self::decode($json) as $key => $arguments) {
            $arguments = \is_array($arguments) ? $arguments : [];
            $type = self::typeOf((string) $key);
            $direction = strtoupper(\is_string($arguments['direction'] ?? null) ? $arguments['direction'] : 'ASC');
            $field = $arguments['field'] ?? null;
            if ($type === null || !\in_array($direction, self::DIRECTIONS, true) || ($type === self::ATTRIBUTE && (!\is_string($field) || $field === ''))) {
                $criteria[] = ['type' => self::UNKNOWN, 'key' => (string) $key];
                continue;
            }
            $criteria[] = ['type' => $type, 'direction' => $direction] + (\is_string($field) && $type === self::ATTRIBUTE ? ['field' => $field] : []);
        }

        return $criteria;
    }

    /**
     * Checks the criteria of a request.
     *
     * @param array<string, string> $fields free text fields: name in lower case => name of the column
     * @param string|null           $json   stored criteria; their free text fields and unknown criteria stay valid
     * @param list<string>          $remove keys of unknown criteria the user wants to remove
     *
     * @return array{criteria: list<Criterion>, errors: list<array{field: string, code: string}>}
     */
    public static function check(mixed $input, array $fields, ?string $json = null, array $remove = []): array
    {
        $errors = [];
        $criteria = [];
        $unknown = [];
        foreach (self::read($json) as $criterion) {
            if ($criterion['type'] === self::UNKNOWN && isset($criterion['key'])) {
                $unknown[$criterion['key']] = true;
            } elseif (isset($criterion['field'])) {
                $fields += [strtolower($criterion['field']) => $criterion['field']];
            }
        }
        foreach ($remove as $key) {
            if (!isset($unknown[$key])) {
                $errors[] = ['field' => 'removeUnsupported', 'code' => 'option'];
            }
            unset($unknown[$key]);
        }
        if (!\is_array($input) || !array_is_list($input)) {
            return ['criteria' => [], 'errors' => [...$errors, ['field' => 'criteria', 'code' => $input === null ? 'required' : 'type']]];
        }
        if (\count($input) > self::MAX_CRITERIA) {
            return ['criteria' => [], 'errors' => [...$errors, ['field' => 'criteria', 'code' => 'too_many']]];
        }
        $seen = [];
        foreach ($input as $index => $item) {
            $prefix = 'criteria.' . $index;
            $type = \is_array($item) ? $item['type'] ?? null : null;
            if (!\is_array($item) || !\is_string($type) || ($type !== self::UNKNOWN && !isset(self::TYPES[$type]))) {
                $errors[] = ['field' => $prefix . '.type', 'code' => $type === null ? 'required' : 'option'];
                continue;
            }
            $allowed = match ($type) {
                self::UNKNOWN => ['type', 'key'],
                self::ATTRIBUTE => ['type', 'direction', 'field'],
                default => ['type', 'direction'],
            };
            foreach (array_diff(array_map('strval', array_keys($item)), $allowed) as $name) {
                $errors[] = ['field' => $prefix . '.' . $name, 'code' => 'unknown'];
            }
            if ($type === self::UNKNOWN) {
                $key = $item['key'] ?? null;
                if (!\is_string($key) || !isset($unknown[$key])) {
                    $errors[] = ['field' => $prefix . '.key', 'code' => 'option'];
                    continue;
                }
                unset($unknown[$key]);
                $criteria[] = ['type' => $type, 'key' => $key];
                continue;
            }
            $direction = $item['direction'] ?? null;
            if (!\in_array($direction, self::directions($type), true)) {
                $errors[] = ['field' => $prefix . '.direction', 'code' => $direction === null ? 'required' : 'option'];
                continue;
            }
            $criterion = ['type' => $type, 'direction' => $direction];
            if ($type === self::ATTRIBUTE) {
                $field = $item['field'] ?? null;
                if (!\is_string($field) || !isset($fields[strtolower($field)])) {
                    $errors[] = ['field' => $prefix . '.field', 'code' => $field === null || $field === '' ? 'required' : 'option'];
                    continue;
                }
                $criterion['field'] = $fields[strtolower($field)];
            }
            $name = strtolower(self::key($criterion));
            if (isset($seen[$name])) {
                $errors[] = ['field' => $prefix . ($type === self::ATTRIBUTE ? '.field' : '.type'), 'code' => 'duplicate'];
            }
            $seen[$name] = true;
            $criteria[] = $criterion;
        }
        // Left out by a client that does not know them: they keep applying after the others
        foreach (array_keys($unknown) as $key) {
            $criteria[] = ['type' => self::UNKNOWN, 'key' => (string) $key];
        }
        if ($criteria === [] && $errors === []) {
            $errors[] = ['field' => 'criteria', 'code' => 'required'];
        }

        return ['criteria' => $criteria, 'errors' => $errors];
    }

    /**
     * Checked criteria as JSON; arguments already stored for a criterion stay.
     *
     * @param list<Criterion>       $criteria
     * @param array<string, string> $labels   labels of the free text fields by name, for the list of the Ext JS backend
     */
    public static function toStored(array $criteria, ?string $json = null, array $labels = []): string
    {
        $stored = self::decode($json);
        $result = [];
        foreach ($criteria as $criterion) {
            if ($criterion['type'] === self::UNKNOWN) {
                $key = $criterion['key'] ?? '';
                $result[$key] = $stored[$key] ?? [];
                continue;
            }
            $key = self::key($criterion);
            $arguments = \is_array($stored[$key] ?? null) ? $stored[$key] : [];
            $arguments['direction'] = $criterion['direction'] ?? 'ASC';
            if (isset($criterion['field'])) {
                $arguments['field'] = $criterion['field'];
                // The Ext JS backend shows this text as HTML
                $arguments['backend_label'] ??= 'Freitextfeld: <b>' . htmlspecialchars($labels[$criterion['field']] ?? $criterion['field']) . '</b>';
            }
            $result[$key] = $arguments;
        }

        return json_encode($result, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private static function directions(string $type): array
    {
        // Least relevant first makes no sense
        return $type === self::SEARCH_RANKING ? ['DESC'] : self::DIRECTIONS;
    }

    /**
     * @param Criterion $criterion
     */
    private static function key(array $criterion): string
    {
        return self::TYPES[$criterion['type']] . (isset($criterion['field']) ? '|' . $criterion['field'] : '');
    }

    private static function typeOf(string $key): ?string
    {
        $class = ltrim(explode('|', $key)[0], '\\');
        foreach (self::TYPES as $type => $known) {
            if (strcasecmp($known, $class) === 0) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(?string $json): array
    {
        $stored = json_decode((string) $json, true);

        return \is_array($stored) ? $stored : [];
    }
}
