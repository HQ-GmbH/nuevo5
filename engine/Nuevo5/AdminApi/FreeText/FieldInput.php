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

namespace Nuevo5\AdminApi\FreeText;

use Collator;
use DateTimeImmutable;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface as Type;

/**
 * Checks the settings of a free text field sent by a client. The name becomes a column of the database, so it is
 * limited to lower case letters, digits and underscores and compared with the reserved words of the AttributeBundle.
 *
 * @phpstan-type Option array{value: string, label: string}
 * @phpstan-type Field array{name: string, type: string, entity: string|null, options: list<Option>, label: string, helpText: string, supportText: string, position: int, displayInBackend: bool, translatable: bool, readOnly: bool, defaultValue: bool|float|int|string|null}
 * @phpstan-type Texts array{label: string|null, helpText: string|null, supportText: string|null, options: array<string, string>}
 */
final class FieldInput
{
    public const NAME_PATTERN = '/^[a-z][a-z0-9_]+$/D';

    /**
     * Longest name of a column in MySQL and MariaDB
     */
    public const NAME_LENGTH = 64;

    public const MAX_OPTIONS = 1000;

    public const TYPES = [
        Type::TYPE_STRING, Type::TYPE_TEXT, Type::TYPE_HTML, Type::TYPE_INTEGER, Type::TYPE_FLOAT, Type::TYPE_BOOLEAN,
        Type::TYPE_DATE, Type::TYPE_DATETIME, Type::TYPE_COMBOBOX, Type::TYPE_SINGLE_SELECTION, Type::TYPE_MULTI_SELECTION,
    ];

    /**
     * Only these columns can have a default in every supported database.
     */
    public const TYPES_WITH_DEFAULT = [Type::TYPE_INTEGER, Type::TYPE_FLOAT, Type::TYPE_BOOLEAN, Type::TYPE_DATE, Type::TYPE_DATETIME];

    private const SELECTIONS = [Type::TYPE_SINGLE_SELECTION, Type::TYPE_MULTI_SELECTION];

    private const TEXTS = ['label' => 255, 'helpText' => 10000, 'supportText' => 500];

    private const FLAGS = ['displayInBackend', 'translatable', 'readOnly'];

    private const KEYS = ['name', 'type', 'entity', 'options', 'label', 'helpText', 'supportText', 'position', 'displayInBackend', 'translatable', 'readOnly', 'defaultValue', 'translations'];

    private const MODEL_METHODS = ['onetoone', 'onetomany', 'manytoone'];

    /**
     * A setting that is not sent keeps its value; a new field starts with the values of newField().
     *
     * @param array<string, mixed> $body
     * @param Field|null           $stored   null for a new field
     * @param int                  $position place of a new field that names none
     * @param list<string>         $taken    names of the other columns of all tables the field belongs to
     * @param list<string>         $reserved words that are no names
     * @param list<string>         $entities models a selection can offer
     * @param list<int>            $locales  languages of the backend
     *
     * @return array{field: Field, translations: array<int, Texts>|null, errors: list<array{field: string, code: string}>}
     */
    public static function read(array $body, ?array $stored, int $position, array $taken, array $reserved, array $entities, array $locales): array
    {
        $errors = [];
        $error = static function (string $field, string $code) use (&$errors): void {
            $errors[] = ['field' => $field, 'code' => $code];
        };
        foreach (array_keys($body) as $key) {
            // {"5": …} has a number as key
            if (!\in_array((string) $key, self::KEYS, true)) {
                $error((string) $key, 'unknown');
            }
        }
        $field = $stored ?? self::newField($position);

        if (\array_key_exists('name', $body) || $stored === null) {
            $code = self::nameError($body['name'] ?? null, $stored['name'] ?? null, $taken, $reserved);
            if ($code !== null) {
                $error('name', $code);
            } else {
                $field['name'] = (string) $body['name'];
            }
        }
        if (\array_key_exists('type', $body)) {
            if (\in_array($body['type'], self::TYPES, true)) {
                $field['type'] = $body['type'];
            } else {
                $error('type', \is_string($body['type']) ? 'option' : 'type');
            }
        }

        foreach (self::TEXTS as $name => $length) {
            if (!\array_key_exists($name, $body)) {
                continue;
            }
            $text = self::text($body[$name], $length);
            if ($text['code'] !== null) {
                $error($name, $text['code']);
            } else {
                $field[$name] = $text['value'];
            }
        }
        if ($field['label'] === '' && ($stored['label'] ?? null) !== '' && !\in_array('label', array_column($errors, 'field'), true)) {
            $error('label', 'required');
        }
        foreach (self::FLAGS as $name) {
            if (\array_key_exists($name, $body)) {
                if (\is_bool($body[$name])) {
                    $field[$name] = $body[$name];
                } else {
                    $error($name, 'type');
                }
            }
        }
        if (\array_key_exists('position', $body) && $body['position'] !== null) {
            if (!\is_int($body['position'])) {
                $error('position', 'type');
            } elseif ($body['position'] < 0) {
                $error('position', 'min');
            } elseif ($body['position'] > 1000000) {
                $error('position', 'max');
            } else {
                $field['position'] = $body['position'];
            }
        }

        // Settings that belong to one type only
        $typeChanged = $stored !== null && $field['type'] !== $stored['type'];
        if (\in_array($field['type'], self::SELECTIONS, true)) {
            $entity = \array_key_exists('entity', $body) ? $body['entity'] : $field['entity'];
            if ($entity === null || $entity === '') {
                $error('entity', 'required');
            } elseif (!\is_string($entity) || (!\in_array($entity, $entities, true) && $entity !== ($stored['entity'] ?? null))) {
                $error('entity', 'option');
            } else {
                $field['entity'] = $entity;
            }
        } elseif (($body['entity'] ?? null) !== null) {
            $error('entity', 'unsupported');
        } else {
            $field['entity'] = null;
        }

        if ($field['type'] === Type::TYPE_COMBOBOX) {
            $options = \array_key_exists('options', $body) ? self::options($body['options'], array_column($stored['options'] ?? [], 'value')) : ['options' => $field['options'], 'errors' => []];
            array_push($errors, ...$options['errors']);
            if ($options['options'] === [] && $options['errors'] === []) {
                $error('options', 'required');
            }
            $field['options'] = $options['options'];
        } elseif (($body['options'] ?? []) !== []) {
            $error('options', 'unsupported');
        } else {
            $field['options'] = [];
        }

        if ($typeChanged) {
            $field['defaultValue'] = null;
        }
        if (\array_key_exists('defaultValue', $body)) {
            $default = self::defaultValue($field['type'], $body['defaultValue']);
            if ($default['code'] !== null) {
                $error('defaultValue', $default['code']);
            } else {
                $field['defaultValue'] = $default['value'];
            }
        }
        if ($field['type'] === Type::TYPE_BOOLEAN) {
            $field['defaultValue'] = (bool) $field['defaultValue'];
        }

        $translations = null;
        if (\array_key_exists('translations', $body)) {
            $read = self::translations($body['translations'], $locales, array_column($field['options'], 'value'));
            array_push($errors, ...$read['errors']);
            $translations = $read['translations'];
        }

        return ['field' => $field, 'translations' => $translations, 'errors' => $errors];
    }

    /**
     * Name as the generated models see it: they drop underscores, so "my_field" and "myfield" would be one property.
     */
    public static function comparable(string $name): string
    {
        return str_replace('_', '', strtolower($name));
    }

    /**
     * Default stored as text, in the type of the field.
     */
    public static function storedDefault(string $type, mixed $value): bool|float|int|string|null
    {
        if ($type === Type::TYPE_BOOLEAN) {
            return \is_scalar($value) && (bool) $value;
        }
        if (!\is_scalar($value) || $value === '' || $value === 'NULL' || !\in_array($type, self::TYPES_WITH_DEFAULT, true)) {
            return null;
        }

        return match ($type) {
            Type::TYPE_INTEGER => (int) $value,
            Type::TYPE_FLOAT => (float) $value,
            default => trim((string) $value, "'"),
        };
    }

    /**
     * @return Field
     */
    private static function newField(int $position): array
    {
        return [
            'name' => '',
            'type' => Type::TYPE_STRING,
            'entity' => null,
            'options' => [],
            'label' => '',
            'helpText' => '',
            'supportText' => '',
            'position' => $position,
            'displayInBackend' => true,
            'translatable' => false,
            'readOnly' => false,
            'defaultValue' => null,
        ];
    }

    /**
     * @param list<string> $taken
     * @param list<string> $reserved
     */
    private static function nameError(mixed $name, ?string $stored, array $taken, array $reserved): ?string
    {
        if ($name === null || $name === '') {
            return 'required';
        }
        if (!\is_string($name)) {
            return 'type';
        }
        if ($name === $stored) {
            return null;
        }
        if (\strlen($name) > self::NAME_LENGTH) {
            return 'too_long';
        }
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            return 'invalid';
        }
        // "this" cannot be a parameter in the generated models, the others would replace methods of ModelEntity
        if ($name === 'this' || \in_array(self::comparable($name), self::MODEL_METHODS, true) || \in_array($name, array_map(strtolower(...), $reserved), true)) {
            return 'reserved';
        }
        if (\in_array($name, array_map(strtolower(...), $taken), true)) {
            return 'taken';
        }

        return \in_array(self::comparable($name), array_map(self::comparable(...), $taken), true) ? 'similar' : null;
    }

    /**
     * @return array{value: string, code: string|null}
     */
    private static function text(mixed $value, int $maxLength): array
    {
        if ($value !== null && !\is_string($value)) {
            return ['value' => '', 'code' => 'type'];
        }
        $value = trim((string) $value);
        if (mb_strlen($value) > $maxLength) {
            return ['value' => '', 'code' => 'too_long'];
        }

        // The tables store three bytes per character: MySQL would cut the text at an emoji without an error
        return preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) === 1 ? ['value' => '', 'code' => 'characters'] : ['value' => $value, 'code' => null];
    }

    /**
     * Two choices that differ only in case or accents: the texts in other languages are stored by the value, and the
     * table takes "Maß", "mass" and "MÄSS" for one name. Lists that already have such choices can still be saved.
     *
     * @param list<string> $stored values the field has already
     *
     * @return array{options: list<Option>, errors: list<array{field: string, code: string}>}
     */
    private static function options(mixed $input, array $stored): array
    {
        $collator = new Collator('root');
        $collator->setStrength(Collator::PRIMARY);
        if (!\is_array($input) || !array_is_list($input)) {
            return ['options' => [], 'errors' => [['field' => 'options', 'code' => 'type']]];
        }
        if (\count($input) > self::MAX_OPTIONS) {
            return ['options' => [], 'errors' => [['field' => 'options', 'code' => 'too_many']]];
        }
        $options = [];
        $errors = [];
        $seen = [];
        foreach ($input as $index => $option) {
            if (!\is_array($option)) {
                $errors[] = ['field' => 'options.' . $index, 'code' => 'type'];
                continue;
            }
            $value = self::text($option['value'] ?? null, 255);
            $label = self::text($option['label'] ?? null, 1000);
            foreach (['value' => $value, 'label' => $label] as $name => $text) {
                $code = $text['code'] ?? ($text['value'] === '' ? 'required' : null);
                if ($code !== null) {
                    $errors[] = ['field' => 'options.' . $index . '.' . $name, 'code' => $code];
                }
            }
            if ($value['value'] !== '') {
                $key = 'k' . $collator->getSortKey($value['value']);
                $same = $seen[$key] ?? null;
                if ($same === $value['value'] || ($same !== null && array_diff([$same, $value['value']], $stored) !== [])) {
                    $errors[] = ['field' => 'options.' . $index . '.value', 'code' => 'duplicate'];
                }
                $seen[$key] = $value['value'];
            }
            $options[] = ['value' => $value['value'], 'label' => $label['value']];
        }

        return ['options' => $options, 'errors' => $errors];
    }

    /**
     * @return array{value: bool|float|int|string|null, code: string|null}
     */
    private static function defaultValue(string $type, mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['value' => null, 'code' => null];
        }
        $code = match ($type) {
            Type::TYPE_BOOLEAN => \is_bool($value) ? null : 'type',
            Type::TYPE_INTEGER => !\is_int($value) ? 'type' : ($value > 2147483647 ? 'max' : ($value < -2147483648 ? 'min' : null)),
            Type::TYPE_FLOAT => \is_int($value) || (\is_float($value) && is_finite($value)) ? null : 'type',
            Type::TYPE_DATE => self::isDate($value, 'Y-m-d') ? null : 'invalid',
            Type::TYPE_DATETIME => self::isDate($value, 'Y-m-d H:i:s') ? null : 'invalid',
            default => 'unsupported',
        };
        if ($code !== null || !\is_scalar($value)) {
            return ['value' => null, 'code' => $code ?? 'type'];
        }

        return ['value' => $type === Type::TYPE_FLOAT ? (float) $value : $value, 'code' => null];
    }

    private static function isDate(mixed $value, string $format): bool
    {
        if (!\is_string($value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value);

        return $date !== false && $date->format($format) === $value && (int) $date->format('Y') >= 1000;
    }

    /**
     * Texts for options that do not exist (any more) are left out.
     *
     * @param list<int>    $locales
     * @param list<string> $values  values of the options
     *
     * @return array{translations: array<int, Texts>, errors: list<array{field: string, code: string}>}
     */
    private static function translations(mixed $input, array $locales, array $values): array
    {
        if (!\is_array($input) || !array_is_list($input)) {
            return ['translations' => [], 'errors' => [['field' => 'translations', 'code' => 'type']]];
        }
        $translations = [];
        $errors = [];
        foreach ($input as $index => $entry) {
            $prefix = 'translations.' . $index;
            $locale = \is_array($entry) ? $entry['localeId'] ?? null : null;
            if (!\is_array($entry) || !\is_int($locale) || !\in_array($locale, $locales, true) || isset($translations[$locale])) {
                $errors[] = ['field' => $prefix . '.localeId', 'code' => \is_int($locale) && isset($translations[$locale]) ? 'duplicate' : 'option'];
                continue;
            }
            $texts = ['label' => null, 'helpText' => null, 'supportText' => null, 'options' => []];
            foreach (self::TEXTS as $name => $length) {
                $text = self::text($entry[$name] ?? null, $length);
                if ($text['code'] !== null) {
                    $errors[] = ['field' => $prefix . '.' . $name, 'code' => $text['code']];
                }
                $texts[$name] = $text['value'] !== '' ? $text['value'] : null;
            }
            foreach (\is_array($entry['options'] ?? null) ? $entry['options'] : [] as $position => $option) {
                $value = \is_array($option) ? $option['value'] ?? null : null;
                $text = self::text(\is_array($option) ? $option['label'] ?? null : null, 1000);
                if (!\is_string($value) || $text['code'] !== null) {
                    $errors[] = ['field' => $prefix . '.options.' . $position, 'code' => $text['code'] ?? 'type'];
                } elseif ($text['value'] !== '' && \in_array($value, $values, true)) {
                    $texts['options'][$value] = $text['value'];
                }
            }
            $translations[$locale] = $texts;
        }

        return ['translations' => $translations, 'errors' => $errors];
    }
}
