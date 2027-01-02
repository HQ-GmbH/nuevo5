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

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\UpdateProgress;

class UpdaterTextsTest extends TestCase
{
    private const UPDATER = __DIR__ . '/../../update';

    public function testAllLanguagesHaveTheSameTexts(): void
    {
        $german = array_keys($this->texts('de'));

        static::assertSame($german, array_keys($this->texts('en')));
        static::assertSame($german, array_keys($this->texts('nl')));
    }

    public function testPlaceholdersAreTheSame(): void
    {
        $english = $this->texts('en');
        foreach ($this->texts('de') as $key => $text) {
            preg_match_all('/%(?:\d\$)?s/', $text, $expected);
            preg_match_all('/%(?:\d\$)?s/', $english[$key], $actual);
            static::assertSame($expected, $actual, $key);
        }
    }

    public function testEveryOpenStepHasAText(): void
    {
        foreach (['de', 'en', 'nl'] as $language) {
            $texts = $this->texts($language);
            static::assertSame(1, substr_count($texts['step_open'], '%'), $language);
            foreach ([UpdateProgress::FILES, UpdateProgress::MIGRATIONS, UpdateProgress::SNIPPETS] as $step) {
                static::assertArrayHasKey('step_open_' . $step, $texts, $language);
            }
        }
    }

    public function testGermanTextsAreInformal(): void
    {
        foreach ($this->texts('de') as $key => $text) {
            static::assertDoesNotMatchRegularExpression('/\b(?:Ihr|Ihre|Ihrem|Ihren|Ihrer|Ihnen)\b|\b(?:[Bb]itte|\w+en) Sie\b/u', $text, $key);
        }
    }

    public function testTemplatesOnlyUseExistingTextsAndNoOtherServer(): void
    {
        $texts = $this->texts('de');
        foreach (glob(self::UPDATER . '/templates/*.php') ?: [] as $file) {
            $content = (string) file_get_contents($file);
            preg_match_all('/\$language\[\'(\w+)\'\]/', $content, $matches);
            foreach ($matches[1] as $key) {
                static::assertArrayHasKey($key, $texts, basename($file));
            }
            static::assertDoesNotMatchRegularExpression('#(?:src|href)="(?:https?:)?//#', $content, basename($file));
        }
    }

    /**
     * @return array<string, string>
     */
    private function texts(string $language): array
    {
        return require self::UPDATER . '/data/lang/' . $language . '.php';
    }
}
