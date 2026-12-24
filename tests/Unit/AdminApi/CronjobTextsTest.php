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

use Nuevo5\AdminApi\Cronjob\CronjobTitles;
use PHPUnit\Framework\TestCase;

/**
 * The new backend shows the cron jobs of nuevo5 by name and with an explanation, in both languages. The names in the
 * database are English.
 */
class CronjobTextsTest extends TestCase
{
    public function testEveryCronJobOfNuevo5HasTexts(): void
    {
        $root = \dirname(__DIR__, 3);
        $actions = [];
        foreach (glob($root . '/_sql/migrations/3[0-9][0-9][0-9]-*.php') ?: [] as $file) {
            $code = (string) file_get_contents($file);
            if (str_contains($code, 's_crontab')) {
                preg_match_all("/'(Nuevo5\w+)'/", $code, $matches);
                $actions = [...$actions, ...$matches[1]];
            }
        }
        $actions = array_unique(array_map(strtolower(...), $actions));
        static::assertGreaterThan(8, \count($actions));

        $texts = (string) file_get_contents($root . '/admin-app/src/features/system-info/i18n.ts');
        foreach ($actions as $action) {
            static::assertSame(2, preg_match_all('/^ +' . preg_quote($action, '/') . ': \{\s+text: \'/m', $texts), $action);
            static::assertArrayHasKey($action, CronjobTitles::TITLES);
        }
    }
}
