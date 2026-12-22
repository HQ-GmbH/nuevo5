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

/**
 * Checks the fields of a document type and its elements (docs/admin-api/document-settings.md). Only the fields sent are
 * changed. Whether number range, template and key exist is checked by the caller.
 *
 * @phpstan-type Elements array<string, array{value?: string, style?: string}>
 * @phpstan-type Checked array{values: array<string, string|int>, elements: Elements, errors: list<array{field: string, code: string}>}
 */
final class DocumentTypeInput
{
    public const MARGINS = ['left', 'right', 'top', 'bottom'];

    /**
     * Longest text of an element; the whole request may have 1 MB
     */
    public const MAX_ELEMENT = 200000;

    public const MAX_MARGIN = 100;

    public const MAX_PAGE_BREAK = 999;

    /**
     * Longest value as wide as the column; the key is also part of the name of a mail template
     */
    private const TEXTS = ['name' => 255, 'key' => 64, 'numbers' => 25, 'template' => 255];

    /**
     * @param array<string, mixed> $body         without "changed", "force" and "ignoreTemplateErrors"
     * @param list<string>         $required     fields that must be sent
     * @param list<string>         $elementNames elements of the type
     *
     * @return Checked
     */
    public static function check(array $body, array $required, array $elementNames): array
    {
        $values = [];
        $elements = [];
        $errors = [];
        foreach ($body as $field => $value) {
            $field = (string) $field;
            if ($field === 'elements') {
                [$elements, $found] = self::elements($value, $elementNames);
                $errors = [...$errors, ...$found];
                continue;
            }
            $error = match (true) {
                isset(self::TEXTS[$field]) => self::textError($field, $value),
                $field === 'pageBreak' => self::numberError($value, 1, self::MAX_PAGE_BREAK),
                \in_array($field, self::MARGINS, true) => self::numberError($value, 0, self::MAX_MARGIN),
                default => 'unknown',
            };
            if ($error !== null) {
                $errors[] = ['field' => $field, 'code' => $error];
            } elseif (\is_int($value)) {
                $values[$field] = $value;
            } else {
                $values[$field] = trim(\is_string($value) ? $value : '');
            }
        }
        foreach ($required as $field) {
            if (!\array_key_exists($field, $body)) {
                $errors[] = ['field' => $field, 'code' => 'required'];
            }
        }

        return ['values' => $values, 'elements' => $elements, 'errors' => $errors];
    }

    /**
     * The styles are printed into <style> of the page as they are; a tag would end it.
     */
    public static function isStyle(string $text): bool
    {
        return !str_contains($text, '<');
    }

    /**
     * @param list<string> $elementNames
     *
     * @return array{0: Elements, 1: list<array{field: string, code: string}>}
     */
    private static function elements(mixed $value, array $elementNames): array
    {
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            return [[], [['field' => 'elements', 'code' => 'type']]];
        }
        $elements = [];
        $errors = [];
        foreach ($value as $name => $element) {
            $field = 'elements.' . $name;
            if (!\in_array($name, $elementNames, true)) {
                $errors[] = ['field' => $field, 'code' => 'unknown'];
                continue;
            }
            if (!\is_array($element)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
                continue;
            }
            foreach ($element as $part => $text) {
                $error = match (true) {
                    $part !== 'value' && $part !== 'style' => 'unknown',
                    !\is_string($text) => 'type',
                    mb_strlen($text) > self::MAX_ELEMENT => 'length',
                    $part === 'style' && !self::isStyle($text) => 'invalid',
                    default => null,
                };
                if ($error !== null) {
                    $errors[] = ['field' => $field . '.' . $part, 'code' => $error];
                } elseif (\is_string($text) && ($part === 'value' || $part === 'style')) {
                    $elements[$name][$part] = $text;
                }
            }
        }

        return [$elements, $errors];
    }

    private static function textError(string $field, mixed $value): ?string
    {
        if (!\is_string($value)) {
            return $value === null ? 'required' : 'type';
        }
        $text = trim($value);

        return match (true) {
            $text === '' => 'required',
            mb_strlen($text) > self::TEXTS[$field] => 'length',
            preg_match('/[\x00-\x1F]/', $text) === 1 => 'invalid',
            $field === 'key' && preg_match('/^[a-z][a-z0-9_-]*$/D', $text) !== 1 => 'invalid',
            // The file is looked up in the theme, never outside
            $field === 'template' && (preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*\.tpl$#D', $text) !== 1 || str_contains($text, '..')) => 'invalid',
            default => null,
        };
    }

    private static function numberError(mixed $value, int $min, int $max): ?string
    {
        return match (true) {
            $value === null => 'required',
            !\is_int($value) => 'type',
            $value < $min => 'min',
            $value > $max => 'max',
            default => null,
        };
    }
}
