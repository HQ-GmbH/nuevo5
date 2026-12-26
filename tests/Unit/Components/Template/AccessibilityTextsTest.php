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

namespace Shopware\Tests\Unit\Components\Template;

use Nuevo5\Components\Template\AccessibilityTexts;
use PHPUnit\Framework\TestCase;

class AccessibilityTextsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testOnlyChangedTextsAreLeft(): void
    {
        $texts = AccessibilityTexts::STANDARD;
        static::assertSame('{"_standard":true}', AccessibilityTexts::changed((string) json_encode($texts)));

        $texts['zoomIn'] = 'Größer </script>';
        $texts['zoomOut'] = '';
        $texts['ownText'] = 'from a theme';
        $changed = AccessibilityTexts::changed((string) json_encode($texts));
        static::assertSame(['zoomIn' => 'Größer </script>', 'zoomOut' => '', 'ownText' => 'from a theme', '_standard' => true], json_decode($changed, true));
        static::assertStringNotContainsString('</script>', $changed);
    }

    public function testOtherContentStaysAsItIs(): void
    {
        static::assertSame('{"zoomIn":"Larger"}', AccessibilityTexts::changed('{"zoomIn":"Larger"}'), 'nothing left out, no marker');
        static::assertSame("{ zoomIn: 'JavaScript of a theme' }", AccessibilityTexts::changed("{ zoomIn: 'JavaScript of a theme' }"));
    }

    /**
     * The browser would otherwise show another text than the snippet of the shop.
     */
    public function testTheScriptTheTemplateAndTheSnippetsHaveTheSameTexts(): void
    {
        $script = (string) file_get_contents(self::ROOT . '/themes/Frontend/Responsive/frontend/_public/src/js/jquery.accessibility-texts.js');
        static::assertGreaterThan(0, preg_match_all("/^ {8}'(\\w+)': '((?:[^'\\\\]|\\\\.)*)',?$/mu", $script, $matches));
        static::assertSame(AccessibilityTexts::STANDARD, array_combine($matches[1], array_map('stripslashes', $matches[2])));

        $template = (string) file_get_contents(self::ROOT . '/themes/Frontend/Bare/frontend/index/index.tpl');
        static::assertSame(\count(AccessibilityTexts::STANDARD), preg_match_all('/"(\\w+)": \\{s json="true" name=\'(\\w+)\' namespace=\'([\\w\\/]+)\'\\}/', $template, $matches, PREG_SET_ORDER));
        foreach ($matches as [, $key, $name, $namespace]) {
            $snippets = parse_ini_file(self::ROOT . '/snippets/' . $namespace . '.ini', true, INI_SCANNER_RAW);
            static::assertIsArray($snippets);
            static::assertSame(AccessibilityTexts::STANDARD[$key] ?? null, $snippets['de_DE'][$name], $key);
        }
    }
}
