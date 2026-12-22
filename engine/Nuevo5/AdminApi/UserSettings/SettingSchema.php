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

namespace Nuevo5\AdminApi\UserSettings;

use LogicException;
use stdClass;

/**
 * Checks a decoded JSON value against a small part of JSON Schema. Unlike there, a property that is not described is
 * an error, and an unknown keyword is a mistake of the developer.
 *
 * Keywords: type (object, array, string, integer, boolean), enum; object: properties, additionalProperties (schema),
 * keyPattern, maxProperties, required; array: items, maxItems, uniqueItems; string: maxLength, pattern;
 * integer: minimum, maximum.
 */
final class SettingSchema
{
    private const KEYWORDS = [
        'type', 'enum', 'properties', 'additionalProperties', 'keyPattern', 'maxProperties', 'required',
        'items', 'maxItems', 'uniqueItems', 'maxLength', 'pattern', 'minimum', 'maximum',
    ];

    /**
     * @param array<string, mixed> $schema
     *
     * @return list<array{field: string, code: string}> one entry per wrong place, empty: the value matches
     */
    public static function check(mixed $value, array $schema, string $field = 'value'): array
    {
        $unknown = array_diff(array_keys($schema), self::KEYWORDS);
        if ($unknown !== []) {
            throw new LogicException('Unknown keyword in the schema of a user setting: ' . implode(', ', $unknown));
        }

        $error = static fn (string $code): array => [['field' => $field, 'code' => $code]];
        $matches = match ($schema['type'] ?? null) {
            // PHP does not tell {} and [] apart
            'object' => \is_array($value) && ($value === [] || !array_is_list($value) || self::hasNumericKeys($schema)),
            'array' => \is_array($value) && array_is_list($value),
            'string' => \is_string($value),
            'integer' => \is_int($value),
            'boolean' => \is_bool($value),
            default => throw new LogicException('Every schema of a user setting needs a type.'),
        };
        if (!$matches) {
            return $error('type');
        }
        if (isset($schema['enum']) && !\in_array($value, $schema['enum'], true)) {
            return $error('option');
        }

        if (\is_array($value)) {
            return $schema['type'] === 'object' ? self::checkObject($value, $schema, $field) : self::checkList(array_values($value), $schema, $field);
        }
        if (\is_string($value)) {
            if (mb_strlen($value) > ($schema['maxLength'] ?? 255)) {
                return $error('length');
            }

            return isset($schema['pattern']) && preg_match($schema['pattern'], $value) !== 1 ? $error('format') : [];
        }
        if (\is_int($value)) {
            if ($value < ($schema['minimum'] ?? PHP_INT_MIN)) {
                return $error('min');
            }

            return $value > ($schema['maximum'] ?? PHP_INT_MAX) ? $error('max') : [];
        }

        return [];
    }

    /**
     * The value for json_encode(): empty objects stay objects.
     *
     * @param array<string, mixed> $schema
     */
    public static function encodable(mixed $value, array $schema): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if ($schema['type'] === 'array') {
            return array_map(static fn (mixed $item): mixed => self::encodable($item, $schema['items'] ?? ['type' => 'string']), $value);
        }
        $object = new stdClass();
        foreach ($value as $key => $item) {
            $object->{(string) $key} = self::encodable($item, $schema['properties'][$key] ?? $schema['additionalProperties'] ?? ['type' => 'string']);
        }

        return $object;
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<string, mixed>    $schema
     *
     * @return list<array{field: string, code: string}>
     */
    private static function checkObject(array $value, array $schema, string $field): array
    {
        if (\count($value) > ($schema['maxProperties'] ?? 100)) {
            return [['field' => $field, 'code' => 'max']];
        }
        $errors = [];
        foreach ($schema['required'] ?? [] as $key) {
            if (!\array_key_exists($key, $value)) {
                $errors[] = ['field' => $field . '.' . $key, 'code' => 'required'];
            }
        }
        foreach ($value as $key => $item) {
            $known = $schema['properties'][$key] ?? null;
            if ($known === null && isset($schema['additionalProperties']) && preg_match($schema['keyPattern'] ?? '/^[\w.\/-]{1,150}$/D', (string) $key) === 1) {
                $known = $schema['additionalProperties'];
            }
            if ($known === null) {
                // The name comes from the request: only repeated if it is harmless
                $errors[] = ['field' => $field . (preg_match('/^[\w-]{1,64}$/D', (string) $key) === 1 ? '.' . $key : ''), 'code' => 'unknown'];
                continue;
            }
            array_push($errors, ...self::check($item, $known, $field . '.' . $key));
        }

        return $errors;
    }

    /**
     * @param list<mixed>          $value
     * @param array<string, mixed> $schema
     *
     * @return list<array{field: string, code: string}>
     */
    private static function checkList(array $value, array $schema, string $field): array
    {
        if (\count($value) > ($schema['maxItems'] ?? 100)) {
            return [['field' => $field, 'code' => 'max']];
        }
        $errors = [];
        foreach ($value as $index => $item) {
            array_push($errors, ...self::check($item, $schema['items'] ?? ['type' => 'string'], $field . '.' . $index));
        }
        if ($errors === [] && ($schema['uniqueItems'] ?? false) && \count(array_unique(array_map(serialize(...), $value))) !== \count($value)) {
            $errors[] = ['field' => $field, 'code' => 'duplicate'];
        }

        return $errors;
    }

    /**
     * {"0": …} is a list for PHP; allowed if the keys are free.
     *
     * @param array<string, mixed> $schema
     */
    private static function hasNumericKeys(array $schema): bool
    {
        return isset($schema['additionalProperties']) && preg_match($schema['keyPattern'] ?? '/^/', '0') === 1;
    }
}
