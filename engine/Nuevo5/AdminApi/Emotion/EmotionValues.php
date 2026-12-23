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

namespace Nuevo5\AdminApi\Emotion;

use stdClass;

/**
 * Values of the elements of a shopping world: the raw text of s_emotion_element_value.value and its form in the Admin
 * API. Fields with the value type "json" are decoded, all others stay text.
 */
final class EmotionValues
{
    private const JSON_TYPE = 'json';

    /**
     * In any spelling, as the Ext JS backend reads and stores it.
     */
    public static function isJson(string $valueType): bool
    {
        return strtolower($valueType) === self::JSON_TYPE;
    }

    /**
     * Stored text in the form of the API. JSON that cannot be read stays text, so that it can be sent back unchanged.
     *
     * @return array{value: mixed, invalid?: true}
     */
    public static function present(?string $stored, bool $json): array
    {
        if (!$json) {
            return ['value' => $stored];
        }
        if ($stored === null || trim($stored) === '') {
            return ['value' => null];
        }
        $value = json_decode($stored, true);
        if ($value === null && strtolower(trim($stored)) !== 'null') {
            return ['value' => $stored, 'invalid' => true];
        }

        return ['value' => $value === '' ? null : $value];
    }

    /**
     * Value of the API as it is stored. An empty JSON value is a list: the shop breaks on "null" and on
     * an empty text in sliders. The API cannot tell an empty object from an empty list: $before is the text the value
     * was made of, whose empty objects stay objects.
     */
    public static function toStorage(mixed $value, bool $json, ?string $before = null): string
    {
        if ($json) {
            if (\is_array($value) && $before !== null && preg_match('/\{\s*\}/', $before) === 1) {
                $value = self::keepObjects($value, json_decode($before));
            }

            // Without options, as the Ext JS backend does: usages of media and manufacturers are found in this text
            return $value === null || $value === '' ? '[]' : json_encode($value, JSON_THROW_ON_ERROR);
        }

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * A row with an empty value counts like a missing one.
     */
    public static function isEmpty(?string $stored, bool $json): bool
    {
        $value = self::present($stored, $json)['value'];

        return $value === null || $value === '';
    }

    /**
     * Whether a value of the API means the stored text; then the text must stay as it is, whatever its spelling.
     */
    public static function isUnchanged(?string $stored, mixed $value, bool $json): bool
    {
        return self::same(self::present($stored, $json)['value'] ?? '', $value ?? '');
    }

    /**
     * Paths of media in a value of the API: the value itself in a field for media, "path" in the rows of a list.
     *
     * @return list<string>
     */
    public static function mediaPaths(mixed $value, bool $isMediaField): array
    {
        $paths = [];
        if ($isMediaField && \is_string($value)) {
            $paths[] = $value;
        }
        foreach (\is_array($value) ? $value : [] as $row) {
            if (\is_array($row) && \is_string($row['path'] ?? null)) {
                $paths[] = $row['path'];
            }
        }

        return array_values(array_filter($paths, static fn (string $path): bool => trim($path) !== ''));
    }

    /**
     * The value with an empty object wherever the value before had an object and the new one is empty.
     *
     * @param mixed $before decoded with objects
     */
    private static function keepObjects(mixed $value, mixed $before): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if ($before instanceof stdClass) {
            if ($value === []) {
                return new stdClass();
            }
            $properties = get_object_vars($before);
            foreach ($value as $key => $entry) {
                $value[$key] = self::keepObjects($entry, $properties[$key] ?? null);
            }

            return $value;
        }
        if (\is_array($before) && array_is_list($value)) {
            foreach ($value as $index => $entry) {
                $value[$index] = self::keepObjects($entry, self::counterpart($entry, $before, $index));
            }
        }

        return $value;
    }

    /**
     * Entry of a list before that $entry was made of: the most equal one, as rows can be moved, copied and removed.
     *
     * @param array<array-key, mixed> $before
     */
    private static function counterpart(mixed $entry, array $before, int $index): mixed
    {
        $found = $before[$index] ?? null;
        $best = self::likeness($entry, $found);
        foreach ($before as $candidate) {
            $likeness = self::likeness($entry, $candidate);
            if ($likeness > $best) {
                [$found, $best] = [$candidate, $likeness];
            }
        }

        return $found;
    }

    /**
     * Number of equal properties.
     */
    private static function likeness(mixed $entry, mixed $candidate): int
    {
        if (!\is_array($entry) || !$candidate instanceof stdClass) {
            return 0;
        }
        $equal = 0;
        foreach (get_object_vars($candidate) as $key => $value) {
            $equal += \is_scalar($value) && \array_key_exists($key, $entry) && self::same($value, $entry[$key]) ? 1 : 0;
        }

        return $equal;
    }

    /**
     * JSON does not tell 1 and 1.0 apart, and the order of the keys of an object has no meaning.
     */
    private static function same(mixed $a, mixed $b): bool
    {
        if (\is_array($a) && \is_array($b)) {
            if (\count($a) !== \count($b)) {
                return false;
            }
            foreach ($a as $key => $value) {
                if (!\array_key_exists($key, $b) || !self::same($value, $b[$key])) {
                    return false;
                }
            }

            return true;
        }
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }
}
