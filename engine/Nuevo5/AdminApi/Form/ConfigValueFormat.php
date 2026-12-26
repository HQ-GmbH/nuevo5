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

use DateTimeImmutable;
use Symfony\Component\Config\Util\XmlUtils;

/**
 * Converts the values of configuration forms between the format of the Admin API and the format the Ext JS backend
 * stores, so that both backends and the plugins read the same values. What toApi() returns, FieldValidator accepts.
 *
 * The Ext JS form submits dates as JSON in the local time of the browser, without time zone
 * (Ext.JSON.encodeDate: "Y-m-d\TH:i:s"); a time field counts from 1 January 2008 (Ext.form.field.Time, initDate).
 *
 * | Type     | Admin API             | stored (s_core_config_values)  |
 * |----------|-----------------------|--------------------------------|
 * | date     | "2026-12-17"          | "2026-12-17T00:00:00"          |
 * | datetime | "2026-12-17 10:30:00" | "2026-12-17T10:30:00"          |
 * | time     | "10:30:00"            | "2008-01-01T10:30:00"          |
 * | interval | 3600 (seconds)        | 3600                           |
 *
 * Forms of old plugins and the Ext JS backend also store yes/no as 1, "1", 0, "0" or "" and numbers as text; config.xml
 * turns text that looks like a number into one (XmlConfigReader).
 */
final class ConfigValueFormat
{
    private const TIME_BASE_DATE = '2008-01-01';

    /**
     * Formats accepted when reading: what Ext JS stores and what a config.xml or a plugin may write.
     */
    private const READ_FORMATS = ['Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d'];

    private const TIME_FORMATS = ['H:i:s', 'H:i'];

    /**
     * The stored value (or the default of the element) in the format of the Admin API; null if it cannot be read.
     *
     * @param array<string, mixed> $field description of the field, for selections: options, media or records
     */
    public static function toApi(string $type, mixed $stored, array $field = []): mixed
    {
        switch ($type) {
            case ConfigFieldMapper::TYPE_BOOLEAN:
                // As PHP and the templates read it; null: no value, not "no"
                return \is_scalar($stored) ? (bool) $stored : null;
            case ConfigFieldMapper::TYPE_INTEGER:
            case ConfigFieldMapper::TYPE_FLOAT:
                $number = \is_string($stored) ? str_replace(',', '.', trim($stored)) : $stored;
                if (\is_bool($number) || !is_numeric($number)) {
                    return null;
                }

                return $type === ConfigFieldMapper::TYPE_INTEGER || (float) $number === (float) (int) $number ? (int) $number : (float) $number;
            case ConfigFieldMapper::TYPE_SELECT:
                if (($field['multiple'] ?? false) === true) {
                    $items = \is_array($stored) ? $stored : ($stored === null || $stored === '' ? [] : [$stored]);

                    return array_values(array_map(static fn (mixed $item): mixed => self::option($field, $item), array_filter($items, \is_scalar(...))));
                }

                return \is_scalar($stored) ? self::option($field, $stored) : null;
            case ConfigFieldMapper::TYPE_TEXT:
            case ConfigFieldMapper::TYPE_TEXTAREA:
            case ConfigFieldMapper::TYPE_HTML:
            case ConfigFieldMapper::TYPE_COLOR:
            case ConfigFieldMapper::TYPE_PASSWORD:
                return \is_scalar($stored) ? (string) $stored : null;
            case ConfigFieldMapper::TYPE_MEDIA:
            case ConfigFieldMapper::TYPE_ENTITY:
                return self::records($stored, $field);
            case ConfigFieldMapper::TYPE_DATE:
                return self::parse($stored)?->format('Y-m-d');
            case ConfigFieldMapper::TYPE_DATETIME:
                return self::parse($stored)?->format('Y-m-d H:i:s');
            case ConfigFieldMapper::TYPE_TIME:
                return (self::parse($stored) ?? self::parseTime($stored))?->format('H:i:s');
            case ConfigFieldMapper::TYPE_INTERVAL:
                if (\is_int($stored) || \is_float($stored) || (\is_string($stored) && is_numeric(trim($stored)))) {
                    $seconds = (int) $stored;

                    return $seconds >= 0 ? $seconds : null;
                }

                return null;
        }

        return $stored;
    }

    /**
     * A value checked by FieldValidator in the format the Ext JS backend stores.
     */
    public static function toStorage(string $type, mixed $value): mixed
    {
        if (!\is_string($value) || $value === '') {
            return $value;
        }

        return match ($type) {
            ConfigFieldMapper::TYPE_DATE => $value . 'T00:00:00',
            ConfigFieldMapper::TYPE_DATETIME => str_replace(' ', 'T', $value),
            ConfigFieldMapper::TYPE_TIME => self::TIME_BASE_DATE . 'T' . $value,
            default => $value,
        };
    }

    /**
     * Ids as numbers, order numbers and paths as text; empty values as null or an empty list. Lists are stored as
     * arrays (configuration) or as "|17|21|" (free text fields).
     *
     * @param array<string, mixed> $field
     *
     * @return int|string|list<int|string>|null
     */
    public static function records(mixed $stored, array $field): int|string|array|null
    {
        $isText = (\is_array($field['media'] ?? null) && ($field['media']['store'] ?? null) === 'path')
            || (\is_array($field['entity'] ?? null) && ($field['entity']['key'] ?? null) === 'number');
        $items = match (true) {
            \is_array($stored) => array_values($stored),
            \is_scalar($stored) => ($field['multiple'] ?? false) === true ? explode('|', (string) $stored) : [$stored],
            default => [],
        };
        $values = [];
        foreach ($items as $item) {
            $text = \is_scalar($item) ? trim((string) $item) : '';
            if ($text === '' || (!$isText && (!ctype_digit($text) || (int) $text === 0))) {
                continue;
            }
            $value = $isText ? $text : (int) $text;
            if (!\in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return ($field['multiple'] ?? false) === true ? $values : ($values[0] ?? null);
    }

    /**
     * A stored value that is not (any more) among the options stays selectable, so it is neither hidden nor lost.
     *
     * @param array<string, mixed> $field with its "value"
     *
     * @return array<string, mixed>
     */
    public static function keepStoredOption(array $field): array
    {
        if ($field['type'] !== ConfigFieldMapper::TYPE_SELECT || !\is_array($field['options'] ?? null)) {
            return $field;
        }
        $known = array_column($field['options'], 'value');
        foreach (\is_array($field['value']) ? $field['value'] : [$field['value']] as $value) {
            if (\is_scalar($value) && !\in_array($value, $known, true)) {
                $field['options'][] = ['value' => $value, 'label' => (string) $value];
            }
        }

        return $field;
    }

    /**
     * The value of the option that means the same: 200 is stored for the option "200", "Warning" for "WARNING". The
     * default of a config.xml is what XmlConfigReader makes of its text: 1.5 for "1.50", true for "true".
     *
     * @param array<string, mixed> $field
     */
    private static function option(array $field, string|int|float|bool $stored): string|int|float|bool
    {
        $values = array_filter(array_column(\is_array($field['options'] ?? null) ? $field['options'] : [], 'value'), \is_scalar(...));
        $text = (string) $stored;
        foreach ([
            static fn (string|int|float|bool $value): bool => (string) $value === $text,
            static fn (string|int|float|bool $value): bool => mb_strtolower((string) $value) === mb_strtolower($text),
            static fn (string|int|float|bool $value): bool => !\is_string($stored) && \is_string($value) && XmlUtils::phpize($value) === $stored,
        ] as $isSame) {
            foreach ($values as $value) {
                if ($isSame($value)) {
                    return $value;
                }
            }
        }

        return $stored;
    }

    private static function parse(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        foreach (self::READ_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date;
            }
        }

        return null;
    }

    private static function parseTime(mixed $value): ?DateTimeImmutable
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim($value);
        foreach (self::TIME_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date;
            }
        }

        return null;
    }
}
