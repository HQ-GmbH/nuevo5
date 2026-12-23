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

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\TestCase;

class InstallerTextsTest extends TestCase
{
    private const INSTALLER = __DIR__ . '/../../install';

    private const LANGUAGES = ['de', 'en', 'es', 'fr', 'it', 'nl', 'pl', 'pt'];

    public function testAllLanguagesHaveTheSameTexts(): void
    {
        $german = array_keys($this->texts('de'));
        foreach (self::LANGUAGES as $language) {
            static::assertSame($german, array_keys($this->texts($language)), $language);
        }
    }

    public function testPlaceholdersAreTheSame(): void
    {
        foreach (self::LANGUAGES as $language) {
            $texts = $this->texts($language);
            foreach ($this->texts('de') as $key => $text) {
                preg_match_all('/%(?:\d\$)?s/', $text, $expected);
                preg_match_all('/%(?:\d\$)?s/', $texts[$key], $actual);
                static::assertSame($expected, $actual, $language . ' ' . $key);
            }
        }
    }

    public function testGermanTextsAreInformal(): void
    {
        foreach ($this->texts('de') as $key => $text) {
            // Capitalized only at the beginning of a sentence
            static::assertDoesNotMatchRegularExpression('/\b(?:Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihnen)\b|(?<=[\w,] )(?:Du|Dir|Dich|Dein\w*)\b|\b(?:[Bb]itte|\w+en) Sie\b/u', $text, $key);
        }
    }

    public function testTemplatesOnlyUseExistingTextsAndNoOtherServer(): void
    {
        $texts = $this->texts('de');
        foreach (glob(self::INSTALLER . '/templates/*.php') ?: [] as $file) {
            $content = (string) file_get_contents($file);
            preg_match_all('/->t\(\'([\w-]+)\'\)/', $content, $matches);
            foreach ($matches[1] as $key) {
                static::assertArrayHasKey($key, $texts, basename($file));
            }
            static::assertDoesNotMatchRegularExpression('#<(?:script|link|img|iframe)[^>]+(?:src|href)="(?:https?:)?//#', $content, basename($file));
        }
    }

    /**
     * @return array<string, string>
     */
    private function texts(string $language): array
    {
        return require self::INSTALLER . '/data/lang/' . $language . '.php';
    }
}
