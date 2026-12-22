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

namespace Shopware\Tests\Unit\Components\Theme;

use Nuevo5\Components\Theme\ContrastCheck;
use PHPUnit\Framework\TestCase;

class ContrastCheckTest extends TestCase
{
    public function testRatioFollowsWcagFormula(): void
    {
        static::assertEqualsWithDelta(21.0, ContrastCheck::ratio([0.0, 0.0, 0.0], [255.0, 255.0, 255.0]), 0.0001);
        static::assertEqualsWithDelta(1.0, ContrastCheck::ratio([18.0, 52.0, 86.0], [18.0, 52.0, 86.0]), 0.0001);
        // #0B6E69 on white, see the contrast table of the theme nuevo5.
        static::assertEqualsWithDelta(6.0894, ContrastCheck::ratio([11.0, 110.0, 105.0], [255.0, 255.0, 255.0]), 0.0001);
    }

    public function testDefaultColorsOfResponsiveRaiseNoWarning(): void
    {
        static::assertSame([], (new ContrastCheck())->check($this->responsiveDefaults()));
    }

    public function testDeliveredColorsOfResponsiveAndNuevo5RaiseNoWarning(): void
    {
        $responsive = $this->themeDefaults('Responsive');
        static::assertArrayHasKey('input-error-color', $responsive);
        $nuevo5 = array_merge($responsive, $this->themeDefaults('Nuevo5'));

        static::assertSame([], (new ContrastCheck())->check($responsive), 'Responsive');
        static::assertSame([], (new ContrastCheck())->check($nuevo5), 'nuevo5');
    }

    public function testReportsTextBelowMinimumWithResolvedColors(): void
    {
        $values = $this->responsiveDefaults();
        $values['btn-primary-text-color'] = '#FFFFFF';
        $values['brand-primary'] = '#F0A000';

        $byPair = [];
        foreach ((new ContrastCheck())->check($values) as $warning) {
            $byPair[$warning['foreground'] . ' / ' . $warning['background']] = $warning;
        }

        static::assertArrayHasKey('@btn-primary-text-color / @btn-primary-bottom-bg', $byPair);
        static::assertArrayHasKey('@link-color / #FFFFFF', $byPair);
        $button = $byPair['@btn-primary-text-color / @btn-primary-bottom-bg'];
        static::assertSame('#FFFFFF', $button['foregroundColor']);
        static::assertSame('#F0A000', $button['backgroundColor']);
        static::assertSame(ContrastCheck::TEXT, $button['minimum']);
        static::assertLessThan(4.5, $button['ratio']);
    }

    public function testResolvesLessColorFunctions(): void
    {
        $warnings = (new ContrastCheck())->check([
            'brand-primary' => '#B93709',
            'link-color' => '@brand-primary',
            // darken(#B93709, 10%) = #882907; lighten to white-ish to force a warning on the hover color.
            'link-hover-color' => 'lighten(darken(@link-color, 10%), 60%)',
            'text-color' => '#777',
            'body-bg' => 'white',
        ]);
        $byPair = [];
        foreach ($warnings as $warning) {
            $byPair[$warning['foreground'] . ' / ' . $warning['background']] = $warning;
        }

        static::assertArrayHasKey('@link-hover-color / #FFFFFF', $byPair);
        static::assertArrayHasKey('@text-color / #FFFFFF', $byPair);
        static::assertSame('#777777', $byPair['@text-color / #FFFFFF']['foregroundColor']);
        // 4.478…, rounded down for display.
        static::assertSame(4.47, $byPair['@text-color / #FFFFFF']['ratio']);
        static::assertArrayNotHasKey('@link-color / #FFFFFF', $byPair);
    }

    public function testNamesTheColorsOfAllSettings(): void
    {
        static::assertSame(
            ['base' => '#B93709', 'dark' => '#882907', 'short' => '#777777'],
            (new ContrastCheck())->colors(['base' => '#b93709', 'dark' => 'darken(@base, 10%)', 'short' => '#777', 'other' => 'fade(@base, 5%)', 'number' => 4])
        );
    }

    public function testDarkenMatchesLess(): void
    {
        $warnings = (new ContrastCheck())->check([
            'base' => '#B93709',
            'text-color' => 'darken(@base, 10%)',
            'body-bg' => 'darken(@base, 10%)',
        ]);

        static::assertCount(1, $warnings);
        static::assertSame('#882907', $warnings[0]['foregroundColor']);
        static::assertSame('#882907', $warnings[0]['backgroundColor']);
        static::assertSame(1.0, $warnings[0]['ratio']);
    }

    public function testSkipsValuesThatCannotBeResolved(): void
    {
        $warnings = (new ContrastCheck())->check([
            'text-color' => 'fade(@missing, 50%)',
            'body-bg' => '#FFFFFF',
            'input-color' => '@unknown',
            'input-bg' => '#FFFFFF',
            'input-placeholder-color' => 'rgba(0, 0, 0, 0.1)',
            'label-color' => '@label-color',
            'link-color' => ['#000000'],
        ]);

        static::assertSame([], $warnings);
    }

    /**
     * Color defaults of a theme as written in its Theme.php (lines "'name' => 'value',").
     *
     * @return array<string, string>
     */
    private function themeDefaults(string $theme): array
    {
        $source = file_get_contents(__DIR__ . '/../../../../themes/Frontend/' . $theme . '/Theme.php');
        static::assertIsString($source);
        preg_match_all("/^\\s+'([a-z0-9-]+)' => '([^']*)',$/m", $source, $matches);

        return array_combine($matches[1], $matches[2]);
    }

    /**
     * Color settings of Responsive as delivered by nuevo5 (themes/Frontend/Responsive/Theme.php).
     *
     * @return array<string, string>
     */
    private function responsiveDefaults(): array
    {
        return [
            'brand-primary' => '#B93709',
            'brand-primary-light' => 'saturate(lighten(@brand-primary, 5%), 5%)',
            'brand-secondary' => '#526477',
            'brand-secondary-dark' => 'darken(@brand-secondary, 15%)',
            'gray' => '#F5F5F8',
            'gray-light' => 'lighten(@gray, 1%)',
            'gray-dark' => 'darken(@gray-light, 10%)',
            'border-color' => '@gray-dark',
            'highlight-success' => '#1A7F43',
            'highlight-error' => '#C0392B',
            'body-bg' => 'darken(@gray-light, 5%)',
            'text-color' => '@brand-secondary',
            'text-color-dark' => '@brand-secondary-dark',
            'link-color' => '@brand-primary',
            'link-hover-color' => 'darken(@link-color, 10%)',
            'btn-default-bottom-bg' => '@gray-light',
            'btn-default-hover-bg' => '#FFFFFF',
            'btn-default-text-color' => '@text-color',
            'btn-default-hover-text-color' => '@brand-primary',
            'btn-primary-bottom-bg' => '@brand-primary',
            'btn-primary-hover-bg' => '@brand-primary',
            'btn-primary-text-color' => '#FFFFFF',
            'btn-primary-hover-text-color' => '@btn-primary-text-color',
            'btn-secondary-bottom-bg' => '@brand-secondary-dark',
            'btn-secondary-hover-bg' => '@brand-secondary-dark',
            'btn-secondary-text-color' => '#FFFFFF',
            'btn-secondary-hover-text-color' => '@btn-secondary-text-color',
            'panel-header-bg' => '@gray-light',
            'panel-header-color' => '@text-color',
            'panel-bg' => '#FFFFFF',
            'label-color' => '@text-color',
            'input-bg' => '@gray-light',
            'input-color' => '@brand-secondary',
            'input-placeholder-color' => '@text-color',
            'input-border' => '#7E8799',
            'input-focus-bg' => '#FFFFFF',
            'input-focus-color' => '@brand-secondary',
            'input-error-bg' => 'desaturate(lighten(@highlight-error, 38%), 20%)',
            'input-error-color' => 'darken(@highlight-error, 10%)',
            'input-success-bg' => '#FFFFFF',
            'input-success-color' => '@brand-secondary-dark',
            'panel-table-header-bg' => '@panel-bg',
            'panel-table-header-color' => '@text-color-dark',
        ];
    }
}
