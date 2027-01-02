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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Theme\ThemeConfigValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Values of theme settings are stored as before and cannot break out of the style sheet.
 */
class ThemeConfigValueTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed, mixed, mixed, string|null}>
     */
    public static function values(): iterable
    {
        yield 'hex colour' => ['theme-color-picker', '#B93709', ' #0b6e69 ', '#0b6e69', null];
        yield 'reference' => ['theme-color-picker', '#B93709', '@brand-primary', '@brand-primary', null];
        yield 'function' => ['theme-color-picker', '', 'darken(@brand-primary, 8%)', 'darken(@brand-primary, 8%)', null];
        yield 'colour name' => ['theme-color-picker', '', 'white', 'white', null];
        yield 'wrong hex colour' => ['theme-color-picker', '', '#12345', null, 'theme_color'];
        yield 'two words' => ['theme-color-picker', '', 'dark red', null, 'theme_color'];
        yield 'open bracket' => ['theme-color-picker', '', 'darken(@a, 8%', null, 'theme_color'];
        yield 'colour with a rule' => ['theme-color-picker', '', '#fff; } body { display: none', null, 'theme_color'];
        yield 'colour that reads a file' => ['theme-color-picker', '', 'url(@logo)', null, 'theme_style'];
        yield 'empty colour with default' => ['theme-color-picker', '#fff', '', null, 'required'];
        yield 'size without unit' => ['theme-pixel-field', 14, '16', '16px', null];
        yield 'size as number' => ['theme-em-field', '1em', 1.5, '1.5em', null];
        yield 'size like the default' => ['theme-pixel-field', 14, '14px', 14, null];
        yield 'percent' => ['theme-percent-field', '10%', '25%', '25%', null];
        yield 'empty size' => ['theme-pixel-field', '', '', '0px', null];
        yield 'calculated size' => ['theme-pixel-field', 14, '@font-size-base * 2', '@font-size-base * 2', null];
        yield 'text as size' => ['theme-pixel-field', 14, 'big', null, 'theme_length'];
        yield 'number like the default' => ['numberfield', 4, '4', 4, null];
        yield 'emoji' => ['theme-text-field', '', 'Neu 😀', null, 'characters'];
        yield 'text as number' => ['numberfield', 4, 'four', null, 'type'];
        yield 'switch' => ['theme-checkbox-field', false, true, true, null];
        yield 'switch as text' => ['theme-checkbox-field', false, 'true', null, 'type'];
        yield 'date' => ['theme-date-field', '', '2026-12-22', '2026-12-22', null];
        yield 'wrong date' => ['theme-date-field', '', '2026-02-30', null, 'format'];
        yield 'medium' => ['theme-media-selection', '', 'media/image/logo.png', 'media/image/logo.png', null];
        yield 'medium of the theme' => ['theme-media-selection', '', 'frontend/_public/src/img/a.png', 'frontend/_public/src/img/a.png', null];
        yield 'medium outside' => ['theme-media-selection', '', 'media/../config.php', null, 'format'];
        yield 'medium from a script' => ['theme-media-selection', '', 'javascript:alert(1)', null, 'format'];
        yield 'medium with quotation mark' => ['theme-media-selection', '', 'media/a".png', null, 'format'];
        yield 'text with a rule' => ['theme-text-field', '', '"Open Sans", serif; @import "x"', null, 'theme_style'];
        yield 'text' => ['theme-text-field', '', '"Open Sans", serif', '"Open Sans", serif', null];
        yield 'font with semicolon' => ['theme-text-field', 'Arial;', 'Georgia, serif;', 'Georgia, serif', null];
        yield 'font like the default' => ['theme-text-field', 'Arial;', 'Arial', 'Arial;', null];
        yield 'number of a ready-made set' => ['theme-text-field', '14', 16, '16', null];
        yield 'number as text like the default' => ['theme-text-field', 14, 14, 14, null];
        yield 'opacity' => ['theme-color-picker', '0.7', '0.5', 0.5, null];
        yield 'opacity like the default' => ['theme-color-picker', '0.7', 0.7, '0.7', null];
        yield 'colour as opacity' => ['theme-color-picker', '0.7', '#FFF', null, 'type'];
        yield 'type of a plugin' => ['some-plugin-field', '', 'abc', 'abc', null];
    }

    #[DataProvider('values')]
    public function testNormalizes(string $type, mixed $default, mixed $value, mixed $expected, ?string $error): void
    {
        static::assertSame([$expected, $error], ThemeConfigValue::normalize(self::element($type, $default), $value));
    }

    public function testOptionsKeepTheirType(): void
    {
        $element = ['options' => [1, 'two', true]] + self::element('theme-select-field', 'two');

        static::assertSame([1, null], ThemeConfigValue::normalize($element, '1'));
        static::assertSame([true, null], ThemeConfigValue::normalize($element, true));
        static::assertSame([null, 'option'], ThemeConfigValue::normalize($element, 'three'));
    }

    public function testCodeForThePageMayContainEverything(): void
    {
        $code = "<script>\nvar a = {b: 1};\n</script>";
        $element = ['attributes' => ['xtype' => 'textarea'], 'lessCompatible' => false] + self::element('theme-text-area-field', '');

        static::assertSame([$code, null], ThemeConfigValue::normalize($element, $code));
        static::assertSame(ThemeConfigValue::TEXTAREA, ThemeConfigValue::type('theme-text-area-field', ['xtype' => 'textarea'], ''));
        static::assertSame(ThemeConfigValue::HTML, ThemeConfigValue::type('theme-text-area-field', [], ''));
    }

    public function testLimitsOfTheField(): void
    {
        $text = ['attributes' => ['maxLength' => 3]] + self::element('theme-text-field', '');
        static::assertSame([null, 'length'], ThemeConfigValue::normalize($text, 'abcd'));

        $number = ['attributes' => ['minValue' => 1, 'maxValue' => 5]] + self::element('numberfield', 2);
        static::assertSame([null, 'min'], ThemeConfigValue::normalize($number, 0));
        static::assertSame([null, 'max'], ThemeConfigValue::normalize($number, 6));
    }

    /**
     * @return array{type: string, default: mixed, options: list<mixed>, attributes: array<string, mixed>, allowBlank: bool, lessCompatible: bool}
     */
    private static function element(string $type, mixed $default): array
    {
        return ['type' => $type, 'default' => $default, 'options' => [], 'attributes' => [], 'allowBlank' => true, 'lessCompatible' => true];
    }
}
