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

namespace Shopware\Tests\Unit\Components\Security;

use Nuevo5\Components\Security\PhpInfoPage;
use PHPUnit\Framework\TestCase;

class PhpInfoPageTest extends TestCase
{
    public function testLeavesOutWhatBelongsToTheServer(): void
    {
        $table = static fn (string $title, string $value): string => '<h2>' . $title . "</h2>\n<table>\n<tr><td class=\"e\">X</td><td class=\"v\">" . $value . "</td></tr>\n</table>\n";
        $html = PhpInfoPage::withoutServerData(
            $table('<a name="module_core" href="#module_core">Core</a>', 'kept 1')
            . $table('Apache Environment', 'n5a') . $table('HTTP Headers Information', 'n5b') . $table('Environment', 'n5c') . $table('PHP Variables', 'n5d')
            . $table('session', 'tcp://127.0.0.1:6379?weight=1&amp;auth=n5e&amp;database=2') . $table('redis', 'tcp://a:1?auth[user]=u&auth[pass]=n5f, tcp://b:1?password=n5g kept 2')
        );

        static::assertDoesNotMatchRegularExpression('/n5[a-g]/', $html);
        foreach (['kept 1', 'kept 2', 'auth=***&amp;database=2', 'module_core', 'tcp://b:1'] as $kept) {
            static::assertStringContainsString($kept, $html);
        }
        static::assertStringNotContainsString('Apache Environment', $html);
    }
}
