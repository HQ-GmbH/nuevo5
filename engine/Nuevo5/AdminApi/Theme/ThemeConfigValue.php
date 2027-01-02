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

namespace Nuevo5\AdminApi\Theme;

use Nuevo5\AdminApi\Form\DateInput;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * One setting of a theme: which input it gets and whether a value fits. Values are stored as the classic theme manager
 * stores them, e.g. "16px" for a size.
 *
 * Settings marked as "LESS compatible" are written into the style sheet as they are. They must not end the declaration
 * or read files of the server.
 */
final class ThemeConfigValue
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const HTML = 'html';
    public const CHECKBOX = 'checkbox';
    public const NUMBER = 'number';
    public const LENGTH = 'length';
    public const DATE = 'date';
    public const COLOR = 'color';
    public const MEDIA = 'media';
    public const SELECT = 'select';

    private const TYPES = [
        'theme-text-field' => self::TEXT,
        'theme-checkbox-field' => self::CHECKBOX,
        'theme-date-field' => self::DATE,
        'theme-color-picker' => self::COLOR,
        'theme-media-selection' => self::MEDIA,
        'numberfield' => self::NUMBER,
        'theme-em-field' => self::LENGTH,
        'theme-percent-field' => self::LENGTH,
        'theme-pixel-field' => self::LENGTH,
        'theme-text-area-field' => self::HTML,
        'widget.theme-nourl-field' => self::TEXT,
        'theme-select-field' => self::SELECT,
    ];

    private const UNITS = ['theme-em-field' => 'em', 'theme-percent-field' => '%', 'theme-pixel-field' => 'px'];

    private const MAX_LENGTH = 255;
    private const MAX_TEXT = 60000;

    /**
     * Characters of colours, sizes and calculations with them, e.g. darken(@brand-primary, 8%)
     */
    private const EXPRESSION = '~^[#@\w\-(),.%\s+*/]+$~D';

    /**
     * Functions of LESS that read files or put text into the style sheet unchecked
     */
    private const FORBIDDEN_FUNCTION = '~(?:data-uri|image-size|image-width|image-height|url|import|\be|\bsvg-gradient)\s*\(|@import|@plugin~i';

    /**
     * @param array<array-key, mixed> $attributes
     */
    public static function type(string $stored, array $attributes, mixed $default): string
    {
        $type = self::TYPES[$stored] ?? self::TEXT;
        // The opacity of the theme "Responsive" is defined as a colour
        if ($type === self::COLOR && is_numeric($default)) {
            return self::NUMBER;
        }

        // Code, e.g. additional CSS: the classic form shows it without the editor as well
        return $type === self::HTML && ($attributes['xtype'] ?? null) === 'textarea' ? self::TEXTAREA : $type;
    }

    public static function unit(string $stored): ?string
    {
        return self::UNITS[$stored] ?? null;
    }

    /**
     * Value to store, or the code of the error.
     *
     * @param array{type: string, default: mixed, options: list<mixed>, attributes: array<array-key, mixed>, allowBlank: bool, lessCompatible: bool} $element
     *
     * @return array{0: mixed, 1: string|null}
     */
    public static function normalize(array $element, mixed $value): array
    {
        $type = self::type($element['type'], $element['attributes'], $element['default']);
        [$value, $error] = match ($type) {
            self::CHECKBOX => \is_bool($value) ? [$value, null] : [null, 'type'],
            self::NUMBER => self::number($value, $element['attributes']),
            self::LENGTH => self::length($value, (string) self::unit($element['type'])),
            self::COLOR => self::color($value),
            self::DATE => self::date($value),
            self::MEDIA => self::media($value),
            self::SELECT => self::option($value, $element['options']),
            default => self::text($value, $type === self::TEXT ? self::MAX_LENGTH : self::MAX_TEXT, $element['attributes']),
        };
        if ($error !== null) {
            return [null, $error];
        }
        if ($value === '' && $element['default'] !== '' && $element['default'] !== null && (!$element['allowBlank'] || $type === self::COLOR)) {
            return [null, 'required'];
        }
        if ($type === self::TEXT && $element['lessCompatible'] && \is_string($value)) {
            // Themes end their fonts with a semicolon, the style sheet does not need it
            $value = rtrim($value, "; \t");
        }
        if ($element['lessCompatible'] && \is_string($value) && !\in_array($type, [self::MEDIA, self::DATE], true)
            && (preg_match('/[;{}`\r\n]/', $value) === 1 || preg_match(self::FORBIDDEN_FUNCTION, $value) === 1)
        ) {
            return [null, 'theme_style'];
        }

        $default = $element['default'];
        if ($type === self::TEXT && \is_string($default) && $value === rtrim($default, "; \t")) {
            return [$default, null];
        }

        return [self::asDefault($value, $default, self::unit($element['type'])), null];
    }

    /**
     * A value that only differs from the default in how it is written is the default: 14, "14" and "14px".
     */
    private static function asDefault(mixed $value, mixed $default, ?string $unit): mixed
    {
        if ($value === $default || \is_bool($value) || \is_bool($default) || !\is_scalar($value) || !\is_scalar($default)) {
            return $value;
        }
        $text = static fn (int|float|string $scalar): string => $unit !== null && is_numeric($scalar) ? $scalar . $unit : (string) $scalar;

        return $text($value) === $text($default) ? $default : $value;
    }

    /**
     * @param array<array-key, mixed> $attributes
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function number(mixed $value, array $attributes): array
    {
        if ($value === '') {
            return ['', null];
        }
        if (\is_string($value) && is_numeric(trim($value))) {
            $value = trim($value) + 0;
        }
        if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
            return [null, 'type'];
        }
        if (is_numeric($attributes['minValue'] ?? null) && $value < $attributes['minValue']) {
            return [null, 'min'];
        }
        if (is_numeric($attributes['maxValue'] ?? null) && $value > $attributes['maxValue']) {
            return [null, 'max'];
        }

        return [$value, null];
    }

    /**
     * @return array{0: mixed, 1: string|null}
     */
    private static function length(mixed $value, string $unit): array
    {
        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }
        if (!\is_string($value)) {
            return [null, 'type'];
        }
        $value = trim($value);
        if ($value === '') {
            $value = '0';
        }
        if (preg_match('/^-?\d+(?:\.\d+)?$/D', $value) === 1) {
            return [$value . $unit, null];
        }
        $number = preg_match('/^-?\d+(?:\.\d+)?(?:px|r?em|%|pt|v[wh])$/D', $value) === 1;
        $expression = (str_contains($value, '@') || str_contains($value, '(')) && preg_match(self::EXPRESSION, $value) === 1;

        return $number || $expression ? self::limited($value) : [null, 'theme_length'];
    }

    /**
     * @return array{0: mixed, 1: string|null}
     */
    private static function color(mixed $value): array
    {
        if (!\is_string($value)) {
            return [null, 'type'];
        }
        $value = trim($value);
        if ($value === '') {
            return ['', null];
        }
        $valid = str_starts_with($value, '#')
            ? preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/iD', $value) === 1
            : (preg_match('/^[a-z]+$/iD', $value) === 1 || preg_match('/^(?:@|[a-z]+\()/i', $value) === 1)
                && preg_match(self::EXPRESSION, $value) === 1
                && substr_count($value, '(') === substr_count($value, ')');

        return $valid ? self::limited($value) : [null, 'theme_color'];
    }

    /**
     * @return array{0: mixed, 1: string|null}
     */
    private static function date(mixed $value): array
    {
        if (!\is_string($value)) {
            return [null, 'type'];
        }
        if ($value === '') {
            return ['', null];
        }

        return DateInput::exact($value) !== null ? [$value, null] : [null, 'format'];
    }

    /**
     * Path of a file in the media manager or in the theme, or an address. The shop puts it into quotation marks.
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function media(mixed $value): array
    {
        if ($value !== null && !\is_string($value)) {
            return [null, 'type'];
        }
        $value = trim((string) $value);
        if (preg_match('~["\'<>\\\\\x00-\x1F\x7F]|(?:^|/)\.\.(?:/|$)~', $value) === 1
            || preg_match('~^(?!https?://)[a-z][a-z0-9+.-]*:|^/~i', $value) === 1
        ) {
            return [null, 'format'];
        }

        return self::limited($value, 2000);
    }

    /**
     * @param list<mixed> $options
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function option(mixed $value, array $options): array
    {
        foreach ($options as $option) {
            if ($option === $value || (\is_scalar($value) && \is_scalar($option) && !\is_bool($value) && !\is_bool($option) && (string) $option === (string) $value)) {
                return [$option, null];
            }
        }

        return [null, 'option'];
    }

    /**
     * @param array<array-key, mixed> $attributes
     *
     * @return array{0: mixed, 1: string|null}
     */
    private static function text(mixed $value, int $max, array $attributes): array
    {
        // Ready-made sets of a theme may contain numbers, e.g. a font size
        if (\is_int($value) || \is_float($value)) {
            $value = (string) $value;
        }
        if (!\is_string($value)) {
            return [null, 'type'];
        }
        if (is_numeric($attributes['maxLength'] ?? null)) {
            $max = min($max, max(0, (int) $attributes['maxLength']));
        }

        return self::limited($value, $max);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function limited(string $value, int $max = self::MAX_LENGTH): array
    {
        return match (true) {
            mb_strlen($value) > $max => [null, 'length'],
            !TranslationStore::isStorable($value) => [null, 'characters'],
            default => [$value, null],
        };
    }
}
