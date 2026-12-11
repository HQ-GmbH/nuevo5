<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Licensed under the GNU Affero General Public License, version 3, including
 * the additional permission under section 7 stated in license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

namespace Shopware\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Legal notices required by the AGPLv3 (sections 5 a, 5 d, 7 and 13) must stay in place.
 */
class LegalNoticesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';

    public function testLicenseFileKeepsLicenseTextAndAdditionalPermission(): void
    {
        $license = $this->read('license.txt');

        static::assertStringContainsString('GNU AFFERO GENERAL PUBLIC LICENSE', $license);
        static::assertStringContainsString('Version 3, 19 November 2007', $license);
        static::assertStringContainsString('Additional permission under AGPLv3, Sec. 7:', $license);
        static::assertStringContainsString('grant you additional permission to convey those Plugins under terms', $license);
        static::assertStringContainsString('distributed solely under the GNU Affero', $license);
        static::assertStringContainsString('Modified by the nuevo5 project', $license);
        static::assertStringNotContainsString('Shopware is licensed under a dual license', $license);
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

    private function read(string $file): string
    {
        $content = file_get_contents(self::ROOT . $file);
        static::assertIsString($content, $file);

        return $content;
    }
}
