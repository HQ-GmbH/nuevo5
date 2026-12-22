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

namespace Nuevo5\AdminApi\ShopForm;

use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks one field of a form (docs/admin-api/forms.md). A value equal to the stored one is always accepted, so that a field
 * of an older shop can be saved without repairing what nobody touched; this includes types only plugins know.
 *
 * Label and note may contain HTML, e.g. a link to the privacy policy in the label of a checkbox; the shop shows the error
 * message at the field as text. Name, class and value become attributes of the input in the shop and therefore must not
 * contain quotes or angle brackets.
 */
final class FieldInput
{
    /**
     * Types of the shop that can be chosen. It also knows "password" (the mail would contain the password), "file" (the
     * file is not sent) and "alphanumeric" (shows no input).
     */
    public const TYPES = ['text', 'textarea', 'email', 'nourl', 'date', 'select', 'radio', 'checkbox', 'text2', 'hidden'];

    /**
     * Types with a list of answers in the value, separated by semicolons
     */
    public const CHOICES = ['select', 'radio'];

    /**
     * Parameters the page of the form reads itself, so an input with this name would disturb it. "sordernumber" and
     * "inquiry" are free: the shop fills fields with these names with the product or the cart.
     */
    public const RESERVED = [
        'action', 'captchaname', 'controller', 'first_name_confirmation', 'forcemail', 'id', 'module', 'privacy-checkbox',
        'scaptcha', 'sfid', 'sinquiry', 'srand', 'submit', 'success', '__csrf_token', '__shop', '__currency',
    ];

    public const CLASS_SINGLE = 'normal';
    public const CLASS_PAIR = 'strasse;nr';

    private const MAX_LENGTH = 255;

    /**
     * API name => column
     */
    private const TEXTS = [
        'name' => 'name',
        'label' => 'label',
        'type' => 'typ',
        'class' => 'class',
        'value' => 'value',
        'note' => 'note',
        'errorMessage' => 'error_msg',
    ];

    /**
     * @param array<string, mixed>      $body   without "changed", "force" and "updatePlaceholders"
     * @param array<string, mixed>|null $stored row of s_cms_support_fields, null for a new field
     * @param list<string>              $used   names of the inputs of the other fields
     *
     * @return array{values: array<string, string|int>, errors: list<array{field: string, code: string}>} values by column
     */
    public static function check(array $body, ?array $stored, array $used): array
    {
        $errors = [];
        $values = [];
        foreach ($body as $name => $value) {
            $name = (string) $name;
            if ($name === 'required') {
                if (\is_bool($value)) {
                    $values['required'] = (int) $value;
                } else {
                    $errors['required'] = 'type';
                }
            } elseif (!isset(self::TEXTS[$name])) {
                $errors[$name] = 'unknown';
            } elseif ($value !== null && !\is_string($value)) {
                $errors[$name] = 'type';
            } else {
                $values[self::TEXTS[$name]] = (string) $value;
            }
        }
        if ($errors !== []) {
            return ['values' => [], 'errors' => self::errors($errors)];
        }

        $before = [];
        foreach (self::TEXTS as $column) {
            $before[$column] = (string) ($stored[$column] ?? '');
        }
        $before['required'] = (int) ($stored['required'] ?? 0);
        $changed = static fn (string $column): bool => $stored === null || \array_key_exists($column, $values) && $values[$column] !== $before[$column];

        $type = $values['typ'] ?? ($stored === null ? 'text' : $before['typ']);
        $pair = $type === 'text2';
        $typeChanged = $stored === null || $type !== $before['typ'];
        if ($typeChanged) {
            $values['typ'] = $type;
            // The class belongs to the type: two inputs have two classes
            $class = $values['class'] ?? $before['class'];
            if ($class === '' || !\array_key_exists('class', $values) && str_contains($class, ';') !== $pair) {
                $values['class'] = $pair ? self::CLASS_PAIR : self::CLASS_SINGLE;
            }
        }
        foreach (self::TEXTS as $column) {
            if ($changed($column) && isset($values[$column])) {
                $values[$column] = trim((string) preg_replace('/\s+/u', ' ', $values[$column]));
            }
        }
        $all = $values + $before;

        foreach (self::TEXTS as $name => $column) {
            if (!$changed($column) || !isset($values[$column])) {
                continue;
            }
            if (mb_strlen((string) $values[$column]) > self::MAX_LENGTH) {
                $errors[$name] = 'length';
            } elseif (!TranslationStore::isStorable($values[$column])) {
                $errors[$name] = 'characters';
            }
        }

        if ($typeChanged && !\in_array($type, self::TYPES, true)) {
            $errors['type'] ??= 'option';
        }
        // Each of two inputs is named by its part of the label
        if ($changed('label') && $all['label'] === '' || $pair && ($changed('label') || $typeChanged) && \in_array('', array_map(trim(...), explode(';', (string) $all['label'])), true)) {
            $errors['label'] ??= 'required';
        }
        if ($changed('name') || $typeChanged) {
            $error = self::nameError((string) $all['name'], $pair, $used);
            if ($error !== null) {
                $errors['name'] ??= $error;
            }
        }
        if ($changed('class') || $typeChanged) {
            $parts = explode(';', (string) $all['class']);
            if (\count($parts) !== ($pair ? 2 : 1) || preg_grep('/^[A-Za-z_][A-Za-z0-9_-]*(?: [A-Za-z_][A-Za-z0-9_-]*)*$/D', $parts, \PREG_GREP_INVERT) !== []) {
                $errors['class'] ??= 'invalid';
            }
        }
        if ($changed('value') || $typeChanged) {
            $result = self::value($type, (string) $all['value'], $stored === null && !\array_key_exists('value', $values));
            if (isset($result['error'])) {
                $errors['value'] ??= $result['error'];
            } elseif ($result['value'] !== $before['value'] || $stored === null) {
                $all['value'] = $values['value'] = $result['value'];
            }
        }
        // Nobody could fill it in, so the form could never be sent
        if ($type === 'hidden' && (int) $all['required'] === 1 && trim((string) $all['value']) === '' && ($typeChanged || $changed('required') || $changed('value'))) {
            $errors['required'] = 'hidden';
        }

        return ['values' => $values, 'errors' => self::errors($errors)];
    }

    /**
     * Answers of a select or radio field.
     *
     * @return list<string>
     */
    public static function choices(string $value): array
    {
        return array_values(array_unique(array_filter(array_map(trim(...), explode(';', $value)), static fn (string $choice): bool => $choice !== '')));
    }

    /**
     * @param list<string> $used
     */
    private static function nameError(string $name, bool $pair, array $used): ?string
    {
        if ($name === '') {
            return 'required';
        }
        $parts = explode(';', $name);
        if ($pair && \count($parts) !== 2) {
            return 'pair';
        }
        // PHP changes dots and spaces in the names of inputs, so the shop would never find the input
        if (!$pair && \count($parts) !== 1 || preg_grep('/^[A-Za-z_][A-Za-z0-9_-]*$/D', $parts, \PREG_GREP_INVERT) !== []) {
            return 'invalid';
        }
        $parts = array_map(strtolower(...), $parts);
        if (array_intersect($parts, self::RESERVED) !== []) {
            return 'reserved';
        }

        return \count(array_unique($parts)) !== \count($parts) || array_intersect($parts, array_map(strtolower(...), $used)) !== [] ? 'taken' : null;
    }

    /**
     * @return array{value: string, error?: string}
     */
    private static function value(string $type, string $value, bool $preset): array
    {
        if (preg_match('/[<>"]/', $value) === 1) {
            return ['value' => $value, 'error' => 'invalid'];
        }
        if (\in_array($type, self::CHOICES, true)) {
            $choices = self::choices($value);

            return match (true) {
                $choices === [] => ['value' => $value, 'error' => 'required'],
                // The shop takes "0" for "nothing chosen"
                \in_array('0', $choices, true) => ['value' => $value, 'error' => 'zero'],
                default => ['value' => implode(';', $choices)],
            };
        }

        return match ($type) {
            // This text is sent if the box is ticked
            'checkbox' => match (true) {
                $value === '' && $preset => ['value' => '1'],
                $value === '' => ['value' => $value, 'error' => 'required'],
                $value === '0' => ['value' => $value, 'error' => 'zero'],
                default => ['value' => $value],
            },
            // The shop does not use a preset for two inputs
            'text2' => ['value' => ''],
            'date' => ['value' => $value] + ($value !== '' && !self::isDate($value) ? ['error' => 'invalid'] : []),
            default => ['value' => $value],
        };
    }

    private static function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $match) === 1 && checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
    }

    /**
     * @param array<string, string> $errors code by field
     *
     * @return list<array{field: string, code: string}>
     */
    private static function errors(array $errors): array
    {
        return array_map(static fn (int|string $field, string $code): array => ['field' => (string) $field, 'code' => $code], array_keys($errors), array_values($errors));
    }
}
