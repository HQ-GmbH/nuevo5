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

/**
 * The last page of the installer says in every language where the sample data are.
 */
class FinishPageTest extends TestCase
{
    public function testEveryLanguageLinksTheSampleData(): void
    {
        $files = glob(__DIR__ . '/../../install/data/lang/*.php') ?: [];
        static::assertCount(8, $files);
        foreach ($files as $file) {
            $texts = require $file;
            $page = $this->page($texts);
            static::assertStringContainsString('<a href="https://shop.example/admin/setup-checklist" target="_blank">', $page, $file);
            static::assertStringContainsString($texts['finish_backend'], $page, $file);
        }
    }

    /**
     * @param array<string, string> $texts
     */
    private function page(array $texts): string
    {
        $app = new class() {
            public function render(string $template): void
            {
            }
        };
        $t = new class($texts) {
            /**
             * @param array<string, string> $texts
             */
            public function __construct(private readonly array $texts)
            {
            }

            public function t(string $key): string
            {
                return $this->texts[$key];
            }
        };
        $url = 'https://shop.example';
        ob_start();
        try {
            require __DIR__ . '/../../install/templates/finish.php';
        } finally {
            $page = (string) ob_get_clean();
        }

        return $page;
    }
}
