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

namespace Nuevo5\Components\Theme;

/**
 * Contrast of the color settings of a theme (Responsive and themes that extend it) after WCAG 2.1.
 *
 * Used by the theme manager after saving: pairs of text and background below the AA minimum are reported as a
 * warning, saving is never blocked. Values may be LESS expressions; resolved are hex colors, references to other
 * settings (@name) and the functions lighten(), darken(), saturate() and desaturate() with a percentage. Pairs with a
 * value that cannot be resolved (other functions, transparency, variables not in the configuration) are skipped.
 */
final class ContrastCheck
{
    public const TEXT = 4.5;
    public const NON_TEXT = 3.0;

    /**
     * Foreground, background (setting name or fixed hex color), minimum ratio.
     */
    private const PAIRS = [
        ['text-color', '#FFFFFF', self::TEXT],
        ['text-color', 'body-bg', self::TEXT],
        ['text-color-dark', '#FFFFFF', self::TEXT],
        ['link-color', '#FFFFFF', self::TEXT],
        ['link-hover-color', '#FFFFFF', self::TEXT],
        ['highlight-error', '#FFFFFF', self::TEXT],
        ['btn-default-text-color', 'btn-default-bottom-bg', self::TEXT],
        ['btn-default-hover-text-color', 'btn-default-hover-bg', self::TEXT],
        ['btn-primary-text-color', 'btn-primary-bottom-bg', self::TEXT],
        ['btn-primary-hover-text-color', 'btn-primary-hover-bg', self::TEXT],
        ['btn-secondary-text-color', 'btn-secondary-bottom-bg', self::TEXT],
        ['btn-secondary-hover-text-color', 'btn-secondary-hover-bg', self::TEXT],
        ['panel-header-color', 'panel-header-bg', self::TEXT],
        ['panel-table-header-color', 'panel-table-header-bg', self::TEXT],
        ['label-color', '#FFFFFF', self::TEXT],
        ['input-color', 'input-bg', self::TEXT],
        ['input-placeholder-color', 'input-bg', self::TEXT],
        ['input-focus-color', 'input-focus-bg', self::TEXT],
        ['input-error-color', 'input-error-bg', self::TEXT],
        ['input-success-color', 'input-success-bg', self::TEXT],
        ['input-border', 'input-bg', self::NON_TEXT],
    ];

    private const MAX_DEPTH = 20;

    /**
     * @param array<string, mixed> $values setting name => value (as saved in the theme configuration)
     *
     * @return list<array{foreground: string, background: string, foregroundColor: string, backgroundColor: string, ratio: float, minimum: float}>
     */
    public function check(array $values): array
    {
        $warnings = [];
        foreach (self::PAIRS as [$foreground, $background, $minimum]) {
            $fg = $this->operand($foreground, $values);
            $bg = $this->operand($background, $values);
            if ($fg === null || $bg === null) {
                continue;
            }
            $ratio = self::ratio($fg, $bg);
            if ($ratio >= $minimum) {
                continue;
            }
            $warnings[] = [
                'foreground' => $this->label($foreground),
                'background' => $this->label($background),
                'foregroundColor' => self::hex($fg),
                'backgroundColor' => self::hex($bg),
                // Rounded down, so a value shown as 4.50 is never below the minimum.
                'ratio' => floor($ratio * 100) / 100,
                'minimum' => $minimum,
            ];
        }

        return $warnings;
    }

    /**
     * Colours the settings stand for, e.g. to show darken(@brand-primary, 8%); without values that cannot be resolved.
     *
     * @param array<string, mixed> $values setting name => value
     *
     * @return array<string, string> setting name => #RRGGBB
     */
    public function colors(array $values): array
    {
        $colors = [];
        foreach ($values as $name => $value) {
            $color = $this->resolve($value, $values, 0);
            if ($color !== null) {
                $colors[$name] = self::hex($color);
            }
        }

        return $colors;
    }

    /**
     * Contrast ratio of two sRGB colors (0–255 per channel) after WCAG 2.1, between 1 and 21.
     *
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     */
    public static function ratio(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{float, float, float}|null
     */
    private function operand(string $nameOrColor, array $values): ?array
    {
        if ($nameOrColor[0] === '#') {
            return self::parseHex($nameOrColor);
        }
        if (!\array_key_exists($nameOrColor, $values)) {
            return null;
        }

        return $this->resolve($values[$nameOrColor], $values, 0);
    }

    private function label(string $nameOrColor): string
    {
        return $nameOrColor[0] === '#' ? $nameOrColor : '@' . $nameOrColor;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{float, float, float}|null
     */
    private function resolve(mixed $value, array $values, int $depth): ?array
    {
        if (!\is_string($value) || $depth > self::MAX_DEPTH) {
            return null;
        }
        $value = trim($value);
        $lower = strtolower($value);
        if ($lower === 'white') {
            return [255.0, 255.0, 255.0];
        }
        if ($lower === 'black') {
            return [0.0, 0.0, 0.0];
        }
        if (str_starts_with($value, '#')) {
            return self::parseHex($value);
        }
        if (preg_match('/^@([a-zA-Z0-9_-]+)$/', $value, $match) === 1) {
            return \array_key_exists($match[1], $values) ? $this->resolve($values[$match[1]], $values, $depth + 1) : null;
        }
        if (preg_match('/^(lighten|darken|saturate|desaturate)\((.*),\s*(\d+(?:\.\d+)?)%\s*\)$/i', $value, $match) === 1) {
            $color = $this->resolve($match[2], $values, $depth + 1);
            if ($color === null) {
                return null;
            }

            return self::adjust($color, strtolower($match[1]), (float) $match[3]);
        }

        return null;
    }

    /**
     * LESS semantics: the percentage is added to or subtracted from lightness or saturation (HSL), clamped to 0–100.
     *
     * @param array{float, float, float} $rgb
     *
     * @return array{float, float, float}
     */
    private static function adjust(array $rgb, string $function, float $amount): array
    {
        [$h, $s, $l] = self::toHsl($rgb);
        $amount /= 100;
        switch ($function) {
            case 'lighten':
                $l = min(1.0, $l + $amount);
                break;
            case 'darken':
                $l = max(0.0, $l - $amount);
                break;
            case 'saturate':
                $s = min(1.0, $s + $amount);
                break;
            default:
                $s = max(0.0, $s - $amount);
        }

        return self::fromHsl($h, $s, $l);
    }

    /**
     * @return array{float, float, float}|null
     */
    private static function parseHex(string $hex): ?array
    {
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $hex, $match) !== 1) {
            return null;
        }
        $digits = $match[1];
        if (\strlen($digits) === 3) {
            $digits = $digits[0] . $digits[0] . $digits[1] . $digits[1] . $digits[2] . $digits[2];
        }

        return [
            (float) hexdec(substr($digits, 0, 2)),
            (float) hexdec(substr($digits, 2, 2)),
            (float) hexdec(substr($digits, 4, 2)),
        ];
    }

    /**
     * @param array{float, float, float} $rgb
     */
    private static function hex(array $rgb): string
    {
        return \sprintf('#%02X%02X%02X', (int) round($rgb[0]), (int) round($rgb[1]), (int) round($rgb[2]));
    }

    /**
     * @param array{float, float, float} $rgb
     */
    private static function luminance(array $rgb): float
    {
        $channel = static function (float $value): float {
            $value = round($value) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
    }

    /**
     * @param array{float, float, float} $rgb
     *
     * @return array{float, float, float} hue 0–360, saturation and lightness 0–1
     */
    private static function toHsl(array $rgb): array
    {
        $r = $rgb[0] / 255;
        $g = $rgb[1] / 255;
        $b = $rgb[2] / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        $d = $max - $min;
        if ($d == 0.0) {
            return [0.0, 0.0, $l];
        }
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        if ($max === $r) {
            $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
        } elseif ($max === $g) {
            $h = ($b - $r) / $d + 2;
        } else {
            $h = ($r - $g) / $d + 4;
        }

        return [$h * 60, $s, $l];
    }

    /**
     * @return array{float, float, float}
     */
    private static function fromHsl(float $h, float $s, float $l): array
    {
        $h = fmod($h, 360.0) / 360;
        $m2 = $l <= 0.5 ? $l * ($s + 1) : $l + $s - $l * $s;
        $m1 = $l * 2 - $m2;
        $hue = static function (float $h) use ($m1, $m2): float {
            $h = $h < 0 ? $h + 1 : ($h > 1 ? $h - 1 : $h);
            if ($h * 6 < 1) {
                return $m1 + ($m2 - $m1) * $h * 6;
            }
            if ($h * 2 < 1) {
                return $m2;
            }
            if ($h * 3 < 2) {
                return $m1 + ($m2 - $m1) * (2 / 3 - $h) * 6;
            }

            return $m1;
        };

        return [$hue($h + 1 / 3) * 255, $hue($h) * 255, $hue($h - 1 / 3) * 255];
    }
}
