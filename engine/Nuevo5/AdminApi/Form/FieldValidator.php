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
 * Checks a value against a field description of ConfigFieldMapper. The server checks every value; the checks in
 * the new backend are only a convenience.
 *
 * Error codes: "type" (wrong JSON type or format), "required", "length", "min", "max", "option" (not one of the
 * options). Dates are "YYYY-MM-DD", dates with time "YYYY-MM-DD HH:MM:SS", times "HH:MM:SS", intervals whole
 * seconds (0 or more). ConfigValueFormat converts them for configuration forms.
 */
final class FieldValidator
{
    /**
     * @param array<string, mixed> $field
     *
     * @return array{error: string}|array{value: mixed}
     */
    public static function validate(array $field, mixed $value, bool $requiredApplies): array
    {
        $type = $field['type'] ?? null;
        $required = $requiredApplies && ($field['required'] ?? false) === true;

        switch ($type) {
            case ConfigFieldMapper::TYPE_TEXT:
            case ConfigFieldMapper::TYPE_TEXTAREA:
            case ConfigFieldMapper::TYPE_PASSWORD:
            case ConfigFieldMapper::TYPE_HTML:
            case ConfigFieldMapper::TYPE_COLOR:
                if (!\is_string($value)) {
                    return ['error' => 'type'];
                }
                if ($required && trim($value) === '') {
                    return ['error' => 'required'];
                }
                $maxLength = \is_int($field['maxLength'] ?? null) ? $field['maxLength'] : ConfigFieldMapper::MAX_TEXT_LENGTH;
                if (mb_strlen($value) > $maxLength) {
                    return ['error' => 'length'];
                }

                return ['value' => $value];

            case ConfigFieldMapper::TYPE_DATE:
            case ConfigFieldMapper::TYPE_DATETIME:
            case ConfigFieldMapper::TYPE_TIME:
                if (!\is_string($value)) {
                    return ['error' => 'type'];
                }
                if ($value === '') {
                    return $required ? ['error' => 'required'] : ['value' => null];
                }
                $format = match ($type) {
                    ConfigFieldMapper::TYPE_DATE => DateInput::DAY,
                    ConfigFieldMapper::TYPE_TIME => 'H:i:s',
                    default => DateInput::DAY_TIME,
                };
                if (DateInput::exact($value, $format) === null) {
                    return ['error' => 'type'];
                }

                return ['value' => $value];

            case ConfigFieldMapper::TYPE_INTERVAL:
                if (!\is_int($value)) {
                    return ['error' => 'type'];
                }

                return $value < 0 ? ['error' => 'min'] : ['value' => $value];

            case ConfigFieldMapper::TYPE_BOOLEAN:
                return \is_bool($value) ? ['value' => $value] : ['error' => 'type'];

            case ConfigFieldMapper::TYPE_INTEGER:
            case ConfigFieldMapper::TYPE_FLOAT:
                $isNumber = $type === ConfigFieldMapper::TYPE_INTEGER ? \is_int($value) : \is_int($value) || \is_float($value);
                if (!$isNumber) {
                    return ['error' => 'type'];
                }
                if (\is_float($value) && !is_finite($value)) {
                    return ['error' => 'type'];
                }
                if (isset($field['min']) && \is_float($field['min']) && $value < $field['min']) {
                    return ['error' => 'min'];
                }
                if (isset($field['max']) && \is_float($field['max']) && $value > $field['max']) {
                    return ['error' => 'max'];
                }

                return ['value' => $value];

            case ConfigFieldMapper::TYPE_SELECT:
                $options = \is_array($field['options'] ?? null) ? $field['options'] : [];
                if (($field['multiple'] ?? false) === true) {
                    if (!\is_array($value) || !array_is_list($value)) {
                        return ['error' => 'type'];
                    }
                    if ($required && $value === []) {
                        return ['error' => 'required'];
                    }
                    $selected = [];
                    foreach ($value as $item) {
                        $option = self::option($options, $item);
                        if ($option === null) {
                            return ['error' => 'option'];
                        }
                        $selected[] = $option;
                    }

                    return ['value' => $selected];
                }
                if ($required && ($value === '' || $value === null)) {
                    return ['error' => 'required'];
                }
                $option = self::option($options, $value);

                return $option === null ? ['error' => 'option'] : ['value' => $option];

            case ConfigFieldMapper::TYPE_MEDIA:
            case ConfigFieldMapper::TYPE_ENTITY:
                return self::records($field, $value, $required);
        }

        return ['error' => 'type'];
    }

    /**
     * As validate(), for a value of a setting. Settings are stored serialized in the character set "utf8" of MySQL, so a
     * character above U+FFFF, e.g. an emoji, would make the stored value unreadable: code "characters".
     *
     * @param array<string, mixed> $field
     *
     * @return array{error: string}|array{value: mixed}
     */
    public static function validateSetting(array $field, mixed $value, bool $requiredApplies): array
    {
        $result = self::validate($field, $value, $requiredApplies);

        return isset($result['error']) || TranslationStore::isStorable($value) ? $result : ['error' => 'characters'];
    }

    /**
     * Form of the value of a field that selects media or records: one value or a list of ids, numbers or paths.
     * Whether the records exist and may be selected is checked by RecordFieldChecker.
     *
     * @param array<string, mixed> $field
     *
     * @return array{error: string}|array{value: mixed}
     */
    private static function records(array $field, mixed $value, bool $required): array
    {
        $isMedia = $field['type'] === ConfigFieldMapper::TYPE_MEDIA;
        $definition = \is_array($field[$isMedia ? 'media' : 'entity'] ?? null) ? $field[$isMedia ? 'media' : 'entity'] : [];
        $isText = $isMedia ? ($definition['store'] ?? 'id') === 'path' : ($definition['key'] ?? 'id') === 'number';

        if (($field['multiple'] ?? false) !== true) {
            if ($value === null || ($isText && $value === '')) {
                return $required ? ['error' => 'required'] : ['value' => null];
            }
            $error = self::recordValue($value, $isText, $isMedia);

            return $error !== null ? ['error' => $error] : ['value' => $value];
        }

        if (!\is_array($value) || !array_is_list($value)) {
            return ['error' => 'type'];
        }
        if ($required && $value === []) {
            return ['error' => 'required'];
        }
        if (\count($value) > (\is_int($field['maxItems'] ?? null) ? $field['maxItems'] : ConfigFieldMapper::MAX_ITEMS)) {
            return ['error' => 'too_many'];
        }
        $seen = [];
        foreach ($value as $item) {
            $error = self::recordValue($item, $isText, $isMedia);
            if ($error !== null) {
                return ['error' => $error];
            }
            if (\in_array($item, $seen, true)) {
                return ['error' => 'duplicate'];
            }
            $seen[] = $item;
        }

        return ['value' => $value];
    }

    private static function recordValue(mixed $value, bool $isText, bool $isPath): ?string
    {
        if (!$isText) {
            return \is_int($value) && $value > 0 ? null : 'type';
        }
        // "|" separates the values of a stored list
        if (!\is_string($value) || trim($value) === '' || mb_strlen($value) > ConfigFieldMapper::MAX_RECORD_LENGTH || str_contains($value, '|')) {
            return 'type';
        }
        if ($isPath && preg_match('/^[a-z][a-z0-9+.-]*:/i', $value) === 1
            && (preg_match('#^https?://#i', $value) !== 1 || filter_var($value, \FILTER_VALIDATE_URL) === false)
        ) {
            return 'invalid';
        }

        return null;
    }

    /**
     * The stored value of the option the client chose. Compared as text, because config.xml stores option values
     * as text while JSON clients may send numbers; the value of the option is kept as it is.
     *
     * @param array<mixed> $options
     */
    private static function option(array $options, mixed $value): string|int|float|bool|null
    {
        if (!\is_scalar($value)) {
            return null;
        }
        foreach ($options as $option) {
            if (\is_array($option) && isset($option['value']) && \is_scalar($option['value']) && (string) $option['value'] === (string) $value) {
                return $option['value'];
            }
        }

        return null;
    }
}
