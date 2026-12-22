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

namespace Nuevo5\AdminApi\Property;

use Nuevo5\AdminApi\Form\ArticlePropertyInput;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\PropertySlider\PropertyNumbers;
use Nuevo5\Components\PropertySlider\PropertySliderSettings;
use Nuevo5\Math\Rounding;

/**
 * Checks the bodies of the property module (docs/admin-api/properties.md): sets (s_filter), properties
 * (s_filter_options), their values (s_filter_values) and the order of the values. Fields that are left out keep their
 * stored value; without a stored record they are required or get a default.
 *
 * @phpstan-type Error array{field: string, code: string}
 */
final class PropertyInput
{
    public const NAME_LENGTH = 255;

    /**
     * Properties of one set, as a limit against oversized bodies.
     */
    public const MAX_GROUPS = 500;

    public const SORT_MODES = [ArticlePropertyInput::SORT_ALPHANUMERIC, ArticlePropertyInput::SORT_NUMERIC, ArticlePropertyInput::SORT_POSITION];

    /**
     * Numbers of values saved at once
     */
    public const MAX_NUMBERS = 1000;

    public const UNIT_LENGTH = 30;

    public const MAX_STEP = 1000000;

    /**
     * Largest number of the column
     */
    public const MAX_POSITION = 2147483647;

    /**
     * "groupIds" is null if it was left out: then the assignments stay as they are.
     *
     * @param array<string, mixed>                                                          $body
     * @param array{name: string, position: int, comparable: bool, sortMode: int, ...}|null $stored null for a new set
     *
     * @return array{name: string, position: int|null, comparable: bool, sortMode: int, groupIds: list<int>|null, errors: list<Error>}
     */
    public static function set(array $body, ?array $stored): array
    {
        $errors = self::unknown($body, ['name', 'position', 'comparable', 'sortMode', 'groupIds', 'attributes']);
        $name = self::text($body, 'name', $stored['name'] ?? null, $errors);
        $comparable = self::flag($body, 'comparable', $stored['comparable'] ?? true, $errors);

        // Without a position a new set goes to the end
        $position = $stored['position'] ?? null;
        if (\array_key_exists('position', $body) && ($body['position'] !== null || $stored !== null)) {
            $position = $body['position'];
            if (!\is_int($position)) {
                $errors[] = ['field' => 'position', 'code' => 'type'];
                $position = null;
            } elseif ($position < 0 || $position > self::MAX_POSITION) {
                $errors[] = ['field' => 'position', 'code' => $position < 0 ? 'min' : 'max'];
            }
        }

        $sortMode = $body['sortMode'] ?? $stored['sortMode'] ?? ArticlePropertyInput::SORT_ALPHANUMERIC;
        // A mode of a plugin stays valid as long as nobody changes it
        if (!\is_int($sortMode) || (!\in_array($sortMode, self::SORT_MODES, true) && $sortMode !== ($stored['sortMode'] ?? null))) {
            $errors[] = ['field' => 'sortMode', 'code' => 'option'];
            $sortMode = ArticlePropertyInput::SORT_ALPHANUMERIC;
        }

        $groupIds = \array_key_exists('groupIds', $body) ? self::ids($body['groupIds'], 'groupIds', self::MAX_GROUPS, $errors) : null;

        return ['name' => $name, 'position' => $position, 'comparable' => $comparable, 'sortMode' => $sortMode, 'groupIds' => $groupIds, 'errors' => $errors];
    }

    /**
     * "slider": the filter shows a slider instead of the values, with a unit, decimals and a step size (null: chosen
     * from the range).
     *
     * @param array<string, mixed>                                                                                                          $body
     * @param array{name: string, filterable: bool, slider: bool, sliderUnit: string, sliderDigits: int, sliderStep: float|null, ...}|null $stored null for a new property
     *
     * @return array{name: string, filterable: bool, slider: bool, sliderUnit: string, sliderDigits: int, sliderStep: float|null, errors: list<Error>}
     */
    public static function group(array $body, ?array $stored): array
    {
        $errors = self::unknown($body, ['name', 'filterable', 'slider', 'sliderUnit', 'sliderDigits', 'sliderStep', 'attributes']);
        $name = self::text($body, 'name', $stored['name'] ?? null, $errors);
        $filterable = self::flag($body, 'filterable', $stored['filterable'] ?? true, $errors);

        $slider = self::flag($body, 'slider', $stored['slider'] ?? false, $errors);

        $unit = \array_key_exists('sliderUnit', $body) ? $body['sliderUnit'] : $stored['sliderUnit'] ?? '';
        if (!\is_string($unit)) {
            $errors[] = ['field' => 'sliderUnit', 'code' => 'type'];
            $unit = '';
        }
        $unit = trim($unit);
        if (mb_strlen($unit) > self::UNIT_LENGTH) {
            $errors[] = ['field' => 'sliderUnit', 'code' => 'too_long'];
        } elseif (strpbrk($unit, '<>') !== false) {
            // The script of the slider writes the unit as HTML
            $errors[] = ['field' => 'sliderUnit', 'code' => 'invalid'];
        } elseif (!TranslationStore::isStorable($unit)) {
            $errors[] = ['field' => 'sliderUnit', 'code' => 'characters'];
        }

        $digits = \array_key_exists('sliderDigits', $body) ? $body['sliderDigits'] : $stored['sliderDigits'] ?? 0;
        if (!\is_int($digits) || $digits < 0 || $digits > PropertySliderSettings::MAX_DIGITS) {
            $errors[] = ['field' => 'sliderDigits', 'code' => \is_int($digits) ? ($digits < 0 ? 'min' : 'max') : 'type'];
            $digits = PropertySliderSettings::MAX_DIGITS;
        }

        $step = \array_key_exists('sliderStep', $body) ? $body['sliderStep'] : $stored['sliderStep'] ?? null;
        if ($step !== null) {
            $error = match (true) {
                !\is_int($step) && !\is_float($step) => 'type',
                $step <= 0 => 'min',
                $step > self::MAX_STEP => 'max',
                // A position between two numbers the slider can show would look like the one next to it
                !self::hasDecimals((float) $step, $digits) => 'decimals',
                default => null,
            };
            if ($error !== null) {
                $errors[] = ['field' => 'sliderStep', 'code' => $error];
            }
            $step = $error === null ? (float) $step : null;
        }

        return ['name' => $name, 'filterable' => $filterable, 'slider' => $slider, 'sliderUnit' => $unit, 'sliderDigits' => $digits, 'sliderStep' => $step, 'errors' => $errors];
    }

    /**
     * Numbers entered by hand for several values of a property; null: read the text again.
     *
     * @param array<string, mixed> $body
     * @param list<int>            $valueIds values of the property
     *
     * @return array{numbers: array<int, float|null>, errors: list<Error>}
     */
    public static function numbers(array $body, array $valueIds): array
    {
        $errors = self::unknown($body, ['numbers']);
        $entries = $body['numbers'] ?? null;
        if (!\is_array($entries) || !array_is_list($entries) || $entries === []) {
            $errors[] = ['field' => 'numbers', 'code' => $entries === null || $entries === [] ? 'required' : 'type'];

            return ['numbers' => [], 'errors' => $errors];
        }
        if (\count($entries) > self::MAX_NUMBERS) {
            $errors[] = ['field' => 'numbers', 'code' => 'too_many'];

            return ['numbers' => [], 'errors' => $errors];
        }
        $known = array_fill_keys($valueIds, true);
        $numbers = [];
        foreach ($entries as $index => $entry) {
            $entry = \is_array($entry) ? $entry : [];
            $id = self::positive($entry['valueId'] ?? null);
            if ($id === null || !isset($known[$id]) || \array_key_exists($id, $numbers)) {
                $errors[] = ['field' => 'numbers.' . $index . '.valueId', 'code' => $id === null ? 'type' : (isset($known[$id]) ? 'duplicate' : 'option')];
                continue;
            }
            $error = \array_key_exists('number', $entry) ? self::numberError($entry['number']) : 'required';
            if ($error !== null) {
                $errors[] = ['field' => 'numbers.' . $index . '.number', 'code' => $error];
            }
            $numbers[$id] = $error === null && $entry['number'] !== null ? (float) $entry['number'] : null;
        }

        return ['numbers' => $numbers, 'errors' => $errors];
    }

    /**
     * The property of a value cannot be changed, so "groupId" is only allowed (and required) for a new value. A new
     * text without "manualNumber" loses the number that was entered for the old one.
     *
     * @param array<string, mixed>                                                                       $body
     * @param array{groupId: int, value: string, mediaId: int|null, manualNumber: float|null, ...}|null $stored null for a new value
     *
     * @return array{groupId: int|null, value: string, mediaId: int|null, manualNumber: float|null, errors: list<Error>}
     */
    public static function value(array $body, ?array $stored): array
    {
        $errors = self::unknown($body, [...($stored === null ? ['groupId'] : []), 'value', 'mediaId', 'manualNumber', 'attributes']);
        $groupId = $stored['groupId'] ?? null;
        if ($stored === null) {
            $groupId = self::positive($body['groupId'] ?? null);
            if ($groupId === null) {
                $errors[] = ['field' => 'groupId', 'code' => isset($body['groupId']) ? 'type' : 'required'];
            }
        }
        $value = self::text($body, 'value', $stored['value'] ?? null, $errors);

        $mediaId = $stored['mediaId'] ?? null;
        if (\array_key_exists('mediaId', $body)) {
            $mediaId = $body['mediaId'] === null ? null : self::positive($body['mediaId']);
            if ($mediaId === null && $body['mediaId'] !== null) {
                $errors[] = ['field' => 'mediaId', 'code' => 'type'];
            }
        }

        $number = $value === ($stored['value'] ?? null) ? $stored['manualNumber'] : null;
        if (\array_key_exists('manualNumber', $body)) {
            $error = self::numberError($body['manualNumber']);
            if ($error !== null) {
                $errors[] = ['field' => 'manualNumber', 'code' => $error];
            }
            $number = $error === null && $body['manualNumber'] !== null ? (float) $body['manualNumber'] : null;
        }

        return ['groupId' => $groupId, 'value' => $value, 'mediaId' => $mediaId, 'manualNumber' => $number, 'errors' => $errors];
    }

    /**
     * New order of the values of a property, exactly one of: "valueIds" (all values), "sort" ("alphanumeric" or
     * "numeric") or "move" (one value to a place, counted from 1).
     *
     * @param array<string, mixed>                               $body
     * @param list<array{id: int, value: string, position: int}> $values stored values in their order
     *
     * @return array{ids: list<int>, errors: list<Error>}
     */
    public static function order(array $body, array $values): array
    {
        $ids = array_column($values, 'id');
        $errors = self::unknown($body, ['valueIds', 'sort', 'move']);
        if ($errors !== []) {
            return ['ids' => $ids, 'errors' => $errors];
        }
        if (\count($body) !== 1) {
            return ['ids' => $ids, 'errors' => [['field' => 'valueIds', 'code' => 'required']]];
        }

        if (\array_key_exists('valueIds', $body)) {
            $sent = self::ids($body['valueIds'], 'valueIds', max(1, \count($ids)), $errors);
            // Values added or deleted meanwhile are reported by "changed"; without it a value would get lost here
            if ($errors === [] && (\count($sent) !== \count($ids) || array_diff($sent, $ids) !== [])) {
                $errors[] = ['field' => 'valueIds', 'code' => 'option'];
            }

            return ['ids' => $errors === [] ? $sent : $ids, 'errors' => $errors];
        }

        if (\array_key_exists('sort', $body)) {
            $mode = match ($body['sort']) {
                'alphanumeric' => ArticlePropertyInput::SORT_ALPHANUMERIC,
                'numeric' => ArticlePropertyInput::SORT_NUMERIC,
                default => null,
            };

            return $mode === null
                ? ['ids' => $ids, 'errors' => [['field' => 'sort', 'code' => 'option']]]
                : ['ids' => array_column(ArticlePropertyInput::sort($values, $mode), 'id'), 'errors' => []];
        }

        $move = \is_array($body['move']) ? $body['move'] : [];
        $index = array_search($move['valueId'] ?? null, $ids, true);
        if ($index === false) {
            return ['ids' => $ids, 'errors' => [['field' => 'move.valueId', 'code' => 'option']]];
        }
        $to = $move['to'] ?? null;
        if (!\is_int($to) || $to < 1 || $to > \count($ids)) {
            return ['ids' => $ids, 'errors' => [['field' => 'move.to', 'code' => \is_int($to) ? ($to < 1 ? 'min' : 'max') : 'type']]];
        }
        $moved = array_splice($ids, $index, 1);
        array_splice($ids, $to - 1, 0, $moved);

        return ['ids' => $ids, 'errors' => []];
    }

    private static function numberError(mixed $number): ?string
    {
        return match (true) {
            $number === null => null,
            !\is_int($number) && !\is_float($number) => 'type',
            abs($number) > PropertyNumbers::MAX => $number < 0 ? 'min' : 'max',
            !self::hasDecimals((float) $number, PropertyNumbers::DECIMALS) => 'decimals',
            default => null,
        };
    }

    /**
     * True if the number has at most this many decimals.
     */
    private static function hasDecimals(float $number, int $digits): bool
    {
        return abs(Rounding::round($number, $digits) - $number) < 1e-9 * max(1.0, abs($number));
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $allowed
     *
     * @return list<Error>
     */
    private static function unknown(array $body, array $allowed): array
    {
        return array_map(
            static fn (int|string $field): array => ['field' => (string) $field, 'code' => 'unknown'],
            array_values(array_diff(array_map(strval(...), array_keys($body)), $allowed))
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param list<Error>          $errors
     */
    private static function text(array $body, string $field, ?string $stored, array &$errors): string
    {
        $value = \array_key_exists($field, $body) ? $body[$field] : $stored;
        if ($value !== null && !\is_string($value)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return '';
        }
        $value = trim((string) $value);
        if ($value === '') {
            $errors[] = ['field' => $field, 'code' => 'required'];
        } elseif (mb_strlen($value) > self::NAME_LENGTH) {
            $errors[] = ['field' => $field, 'code' => 'too_long'];
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     * @param list<Error>          $errors
     */
    private static function flag(array $body, string $field, bool $stored, array &$errors): bool
    {
        $value = \array_key_exists($field, $body) ? $body[$field] : $stored;
        if (!\is_bool($value)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return $stored;
        }

        return $value;
    }

    /**
     * @param list<Error> $errors
     *
     * @return list<int>
     */
    private static function ids(mixed $value, string $field, int $max, array &$errors): array
    {
        if (!\is_array($value) || !array_is_list($value)) {
            $errors[] = ['field' => $field, 'code' => 'type'];

            return [];
        }
        if (\count($value) > $max) {
            $errors[] = ['field' => $field, 'code' => 'too_many'];

            return [];
        }
        $ids = [];
        foreach ($value as $index => $item) {
            $id = self::positive($item);
            if ($id === null || isset($ids[$id])) {
                $errors[] = ['field' => $field . '.' . $index, 'code' => $id === null ? 'type' : 'duplicate'];
                continue;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    private static function positive(mixed $value): ?int
    {
        return \is_int($value) && $value > 0 ? $value : null;
    }
}
