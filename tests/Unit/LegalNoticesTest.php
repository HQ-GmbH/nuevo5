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

namespace Shopware\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Legal notices required by the AGPLv3 (sections 5 a, 5 d, 7 and 13) must stay in place.
 */
class LegalNoticesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    private const NUEVO5_LICENSE = 'LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt';

    private const NUEVO5_SPDX = 'SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception';

    /**
     * Additional permission of shopware AG, verbatim as in license.txt of Shopware 5.7.20.
     */
    private const SHOPWARE_PERMISSION = "Additional permission under AGPLv3, Sec. 7:\n\n"
        . "  If you modify this Program, or any covered work, by combining it\n"
        . "with Plugins entirely written by you, the licensors of this Program\n"
        . "grant you additional permission to convey those Plugins under terms\n"
        . "of your choice, provided that those terms do not place additional\n"
        . 'restrictions on the Program.';

    /**
     * Directories that contain files with the nuevo5 project header.
     */
    private const PROJECT_HEADER_DIRECTORIES = [
        '_sql/migrations',
        'build',
        'engine/Library/minify',
        'engine/Nuevo5',
        'engine/Shopware',
        'recovery/tests',
        'tests',
    ];

    public function testLicenseFileKeepsLicenseTextAndAdditionalPermission(): void
    {
        $license = $this->read('license.txt');

        static::assertStringContainsString('GNU AFFERO GENERAL PUBLIC LICENSE', $license);
        static::assertStringContainsString('Version 3, 19 November 2007', $license);
        static::assertStringContainsString(self::SHOPWARE_PERMISSION, $license);
        static::assertStringContainsString('distributed solely under the GNU Affero', $license);
        static::assertStringContainsString('Modified by the nuevo5 project', $license);
        static::assertStringNotContainsString('Shopware is licensed under a dual license', $license);
    }

    public function testLicenseFileExplainsBothPluginPermissionsSeparately(): void
    {
        $license = $this->read('license.txt');
        $explanation = (string) strstr($license, self::SHOPWARE_PERMISSION);
        $agplStart = strpos($explanation, 'GNU AFFERO GENERAL PUBLIC LICENSE');
        static::assertIsInt($agplStart);
        // The explanation follows the additional permission of shopware AG directly, before the license text.
        $explanation = $this->normalize(substr($explanation, \strlen(self::SHOPWARE_PERMISSION), $agplStart - \strlen(self::SHOPWARE_PERMISSION)));

        $expected = [
            'Zusatzerlaubnis für Plugins (AGPLv3 § 7)',
            'Die in der ursprünglichen Shopware-Lizenzdatei enthaltene Zusatzerlaubnis der shopware AG für vollständig selbst geschriebene Plugins bleibt in ihrem ursprünglichen Wortlaut unverändert Bestandteil dieser Lizenzdatei.',
            'Diese Zusatzerlaubnis gilt im Rahmen ihrer ursprünglichen Voraussetzungen auch für die Nutzung und Weiterentwicklung von Plugins im Zusammenhang mit nuevo5.',
            'Sie begründet keine zusätzliche Lizenzierungsmöglichkeit für Änderungen am Shopware-Core. Sämtliche Core-Änderungen und Beiträge zum nuevo5-Projekt unterliegen der AGPL-3.0, soweit keine abweichenden Rechte oder Lizenzvereinbarungen für einzelne Bestandteile bestehen.',
            'sie gilt für Plugins und Themes, ihr Geltungsbereich ist dort festgelegt.',
            'it covers plugins and themes, its scope is defined there.',
            self::NUEVO5_LICENSE,
        ];
        foreach ($expected as $text) {
            static::assertStringContainsString($text, $explanation);
        }

        $preamble = $this->normalize((string) strstr($license, self::SHOPWARE_PERMISSION, true));
        static::assertStringContainsString('two separate additional permissions for plugins under section 7', $preamble);
        static::assertStringContainsString('the nuevo5 Plugin Exception, which also covers themes', $preamble);
        static::assertStringContainsString(self::NUEVO5_LICENSE, $preamble);
        static::assertStringNotContainsString('applies to all contributions', $this->normalize($license));
    }

    public function testNuevo5LicenseFileContainsPluginExceptionAndLicenseText(): void
    {
        $file = $this->read(self::NUEVO5_LICENSE);
        $text = $this->normalize($file);

        static::assertStringContainsString('HQ GmbH and the contributors to the nuevo5 project, each for their own contributions', $text);
        static::assertStringContainsString('Additional permission under AGPLv3, Sec. 7 (nuevo5 Plugin Exception): If you modify this Program, or any covered work, by combining it with Plugins or Themes entirely written by you, HQ GmbH and the contributors to the nuevo5 project, each as copyright holder of its own contributions to nuevo5, grant you additional permission to convey those Plugins or Themes under terms of your choice, provided that those terms do not place additional restrictions on the Program.', $text);
        static::assertStringContainsString('vollständig von Dir selbst geschriebenen Plugins oder Themes kombinierst', $text);
        static::assertStringContainsString('diese Plugins oder Themes zu Bedingungen Deiner Wahl weiterzugeben', $text);
        static::assertStringContainsString('It does not apply to material of shopware AG.', $text);
        static::assertStringContainsString('It does not apply to material of third parties', $text);
        static::assertStringContainsString('It does not grant any rights to trademarks.', $text);

        // The complete AGPL text, identical to the one in license.txt.
        $license = $this->read('license.txt');
        $agpl = (string) strstr($license, '                    GNU AFFERO GENERAL PUBLIC LICENSE');
        static::assertStringContainsString('Version 3, 19 November 2007', $agpl);
        static::assertNotSame('', $agpl);
        static::assertStringEndsWith($agpl, $file);
    }

    public function testProjectHeadersUseTheNuevo5LicenseIdentifier(): void
    {
        $checked = 0;
        foreach (self::PROJECT_HEADER_DIRECTORIES as $directory) {
            if (!is_dir(self::ROOT . $directory)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . $directory, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!$file instanceof SplFileInfo || !\in_array($file->getExtension(), ['php', 'js', 'sh', 'tpl', 'xml', 'svg', 'md'], true)) {
                    continue;
                }
                $head = (string) file_get_contents($file->getPathname(), false, null, 0, 2048);
                if (!str_contains($head, 'HQ GmbH and contributors') || !str_contains($head, 'SPDX-License-Identifier:')) {
                    continue;
                }
                ++$checked;
                static::assertStringContainsString(self::NUEVO5_SPDX, $head, $file->getPathname());
                static::assertStringNotContainsString('additional permission under section 7 stated in license.txt', $head, $file->getPathname());
            }
        }

        static::assertGreaterThan(50, $checked);
    }

    public function testAboutDialogShowsAppropriateLegalNotices(): void
    {
        $dialog = $this->read('themes/Backend/ExtJs/backend/index/controller/main.js');

        static::assertStringContainsString('AGPL-3.0-only', $dialog);
        static::assertStringContainsString('WITHOUT ANY WARRANTY', $dialog);
        static::assertStringContainsString('shopware AG and contributors', $dialog);
        static::assertStringContainsString('https://github.com/HQ-GmbH/nuevo5', $dialog);
        static::assertStringContainsString('registered trademark of shopware AG', $dialog);
        static::assertStringNotContainsString('commercial / proprietary license', $dialog);
        static::assertStringNotContainsString('api.shopware.com', $dialog);
    }

    public function testBackendContainsNoDeadShopware5DocumentationLinks(): void
    {
        $files = [
            'snippets/backend/content_type_manager/main.ini',
            'snippets/backend/first_run_wizard/main.ini',
            'snippets/backend/performance/main.ini',
            'snippets/backend/plugin_manager/exceptions.ini',
            'snippets/backend/plugin_manager/translation.ini',
            'themes/Backend/ExtJs/backend/first_run_wizard/view/main/finish.js',
            'themes/Backend/ExtJs/backend/performance/view/tabs/cache/main.js',
        ];

        foreach ($files as $file) {
            $content = $this->read($file);
            static::assertDoesNotMatchRegularExpression('#https://docs\.shopware\.com/(de/shopware-5-de|en/shopware-5-en)#', $content, $file);
            static::assertStringNotContainsString('https://developers.shopware.com/', $content, $file);
        }
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function read(string $file): string
    {
        $content = file_get_contents(self::ROOT . $file);
        static::assertIsString($content, $file);

        return $content;
    }
}
