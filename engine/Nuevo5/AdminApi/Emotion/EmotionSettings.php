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

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Shopware\Models\Emotion\Emotion;

/**
 * Checks the settings of a shopping world (docs/admin-api/emotions.md). A setting equal to the stored one is no change
 * and always accepted, so that an old shopping world can be saved without repairing what nobody touched.
 *
 * @phpstan-type Settings array<string, mixed>
 * @phpstan-type Errors list<array{field: string, code: string}>
 */
final class EmotionSettings
{
    public const MAX_COLS = 12;
    public const MAX_ROWS = 1000;

    private const MAX_NUMBER = 2147483647;
    private const MAX_TEXT_BYTES = 65535;

    private const FLAGS = ['active', 'landingPage', 'showListing', 'fullscreen'];

    /**
     * Name => longest text in characters; the column of the description counts bytes
     */
    private const TEXTS = ['name' => 255, 'seoTitle' => 255, 'seoKeywords' => 255, 'seoDescription' => null];

    /**
     * Name => smallest and largest number
     */
    private const NUMBERS = [
        'position' => [1, self::MAX_NUMBER],
        'cols' => [1, self::MAX_COLS],
        'rows' => [1, self::MAX_ROWS],
        'cellSpacing' => [0, self::MAX_NUMBER],
        'cellHeight' => [10, self::MAX_NUMBER],
        'articleHeight' => [0, self::MAX_NUMBER],
    ];

    /**
     * Lists of records whose order has no meaning, and those stored in their order
     */
    private const SETS = ['categoryIds', 'shopIds'];
    private const LISTS = ['customerStreamIds', 'replacementIds'];

    /**
     * @param Settings                              $sent
     * @param Settings|null                         $stored settings as the API shows them, null for a new shopping world
     * @param Closure(string, list<int>): list<int> $exists of the ids for a setting (e.g. "shopIds") those that can be chosen
     *
     * @return array{values: Settings, errors: Errors} only settings that change
     */
    public static function check(array $sent, ?array $stored, Closure $exists): array
    {
        $values = [];
        $errors = [];
        foreach ($sent as $name => $value) {
            $name = (string) $name;
            if ($stored !== null && \array_key_exists($name, $stored) && self::isSame($name, $value, $stored[$name])) {
                continue;
            }
            $before = $stored[$name] ?? null;
            $result = match (true) {
                \in_array($name, self::FLAGS, true) => \is_bool($value) ? [$value] : 'type',
                \array_key_exists($name, self::TEXTS) => self::text($name, $value),
                isset(self::NUMBERS[$name]) => self::number($value, ...self::NUMBERS[$name]),
                \in_array($name, self::SETS, true), \in_array($name, self::LISTS, true) => self::records($name, $value, \is_array($before) ? array_values($before) : [], $exists),
                $name === 'devices' => self::devices($value),
                $name === 'validFrom', $name === 'validTo' => self::time($value, $name === 'validTo'),
                $name === 'mode' => self::option($value, EmotionFormOptions::MODES),
                $name === 'listingVisibility' => self::option($value, EmotionFormOptions::LISTING_VISIBILITIES),
                $name === 'templateId' => $value === null ? 'required' : self::record($name, $value, $exists),
                // The master itself is checked with the other settings, see EmotionInput
                $name === 'parentId' => $value === null || (\is_int($value) && $value > 0) ? [$value] : 'type',
                default => 'unknown',
            };
            if (\is_string($result)) {
                $errors[] = ['field' => 'settings.' . $name, 'code' => $result];
            } else {
                $values[$name] = $result[0];
            }
        }
        $error = static function (string $name, string $code) use (&$errors): void {
            if (!\in_array('settings.' . $name, array_column($errors, 'field'), true)) {
                $errors[] = ['field' => 'settings.' . $name, 'code' => $code];
            }
        };

        $all = $values + ($stored ?? EmotionFormOptions::DEFAULTS);
        if (($stored === null || isset($values['name'])) && ($all['name'] ?? '') === '') {
            $error('name', 'required');
        }
        if (self::changes($values, ['validFrom', 'validTo']) && isset($all['validFrom'], $all['validTo'])
            && new DateTimeImmutable($all['validTo']) <= new DateTimeImmutable($all['validFrom'])
        ) {
            $error('validTo', 'min');
        }
        if (self::changes($values, ['listingVisibility', 'showListing']) && $all['listingVisibility'] === Emotion::LISTING_VISIBILITY_ONLY_LISTING && $all['showListing'] !== true) {
            // The shop would show neither the shopping world nor the articles
            $values['showListing'] = true;
        }
        if ($all['landingPage'] !== true && ($all['categoryIds'] ?? []) === [] && ($stored === null || self::changes($values, ['landingPage', 'categoryIds']))) {
            $error('categoryIds', 'required');
        }
        // A landing page without a shop is nowhere; a child appears in the shops of its master
        if ($all['landingPage'] === true && ($all['parentId'] ?? null) === null && $all['active'] === true && ($all['shopIds'] ?? []) === []
            && ($stored === null || self::changes($values, ['landingPage', 'parentId', 'active', 'shopIds']))
        ) {
            $error('shopIds', 'required');
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * A list of ids as the tables store it; without ids NULL, because an empty text means "for nobody".
     *
     * @param list<int> $ids
     */
    public static function column(array $ids): ?string
    {
        return $ids === [] ? null : '|' . implode('|', $ids) . '|';
    }

    /**
     * @param Settings     $values
     * @param list<string> $names
     */
    public static function changes(array $values, array $names): bool
    {
        return array_intersect_key($values, array_flip($names)) !== [];
    }

    private static function isSame(string $name, mixed $value, mixed $stored): bool
    {
        if ($value === $stored) {
            return true;
        }
        if (\in_array($name, self::SETS, true) || $name === 'devices') {
            if (!\is_array($value) || !\is_array($stored) || \count($value) !== \count($stored)) {
                return false;
            }
            sort($value);
            sort($stored);

            return $value === $stored;
        }
        if (($name === 'validFrom' || $name === 'validTo') && \is_string($stored)) {
            $time = self::time($value, $name === 'validTo');

            return \is_array($time) && $time[0] !== null && new DateTimeImmutable($time[0]) == new DateTimeImmutable($stored);
        }

        return false;
    }

    /**
     * @return array{string}|string
     */
    private static function text(string $name, mixed $value): array|string
    {
        if (!\is_string($value)) {
            return 'type';
        }
        $text = trim($value);
        if (!TranslationStore::isStorable($text)) {
            return 'characters';
        }

        return (self::TEXTS[$name] !== null ? mb_strlen($text) > self::TEXTS[$name] : \strlen($text) > self::MAX_TEXT_BYTES) ? 'length' : [$text];
    }

    /**
     * @return array{int}|string
     */
    private static function number(mixed $value, int $min, int $max): array|string
    {
        if (!\is_int($value)) {
            return 'type';
        }

        return $value < $min ? 'min' : ($value > $max ? 'max' : [$value]);
    }

    /**
     * @param list<string> $options
     *
     * @return array{string}|string
     */
    private static function option(mixed $value, array $options): array|string
    {
        if (!\is_string($value)) {
            return 'type';
        }

        return \in_array($value, $options, true) ? [$value] : 'option';
    }

    /**
     * @return array{list<int>}|string
     */
    private static function devices(mixed $value): array|string
    {
        if (!\is_array($value) || !array_is_list($value)) {
            return 'type';
        }
        $known = array_column(EmotionFormat::DEVICES, 'id');
        foreach ($value as $device) {
            if (!\in_array($device, $known, true)) {
                return \is_int($device) ? 'option' : 'type';
            }
        }
        if (\count(array_unique($value)) !== \count($value)) {
            return 'duplicate';
        }
        sort($value);

        return $value === [] ? 'required' : [$value];
    }

    /**
     * Ids the shopping world already has stay valid, even if the record is gone.
     *
     * @param list<int>                             $before
     * @param Closure(string, list<int>): list<int> $exists
     *
     * @return array{list<int>}|string
     */
    private static function records(string $name, mixed $value, array $before, Closure $exists): array|string
    {
        if ($value === null && $name === 'customerStreamIds') {
            // For everybody, also where an empty text is stored, which is read as an empty list
            return [[]];
        }
        if (!\is_array($value) || !array_is_list($value)) {
            return 'type';
        }
        foreach ($value as $id) {
            if (!\is_int($id) || $id < 1) {
                return 'type';
            }
        }
        if (\count(array_unique($value)) !== \count($value)) {
            return 'duplicate';
        }
        if (\in_array($name, self::LISTS, true) && \strlen((string) self::column($value)) > self::MAX_TEXT_BYTES) {
            return 'too_many';
        }
        $new = array_values(array_diff($value, $before));

        return $new !== [] && array_diff($new, $exists($name, $new)) !== [] ? 'not_found' : [$value];
    }

    /**
     * @param Closure(string, list<int>): list<int> $exists
     *
     * @return array{int}|string
     */
    private static function record(string $name, mixed $value, Closure $exists): array|string
    {
        if (!\is_int($value) || $value < 1) {
            return 'type';
        }

        return $exists($name, [$value]) === [] ? 'not_found' : [$value];
    }

    /**
     * Date with an optional time and zone; without a zone in that of the server, without a time the whole day.
     *
     * @return array{string|null}|string time in the zone of the server
     */
    private static function time(mixed $value, bool $end): array|string
    {
        if ($value === null) {
            return [null];
        }
        if (!\is_string($value) || preg_match('/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})(?:[T ]([01][0-9]|2[0-3]):([0-5][0-9])(?::([0-5][0-9])(?:\.[0-9]{1,9})?)?(Z|[+-](?:0[0-9]|1[0-4]):[0-5][0-9])?)?$/D', $value, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            return 'type';
        }
        $time = isset($parts[4], $parts[5]) ? $parts[4] . ':' . $parts[5] . ':' . (($parts[6] ?? '') ?: '00') : ($end ? '23:59:59' : '00:00:00');
        $date = new DateTimeImmutable($parts[1] . '-' . $parts[2] . '-' . $parts[3] . 'T' . $time . ($parts[7] ?? ''));

        return [$date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format(\DATE_ATOM)];
    }
}
