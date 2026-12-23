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

use Nuevo5\AdminApi\Theme\ThemeNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeNamesTest extends TestCase
{
    #[DataProvider('names')]
    public function testPlaceholderAndEmptyNameBecomeTheFolder(string $name, string $expected): void
    {
        static::assertSame($expected, ThemeNames::readable($name, 'MyTheme'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'name' => ['Mein Theme', 'Mein Theme'];
        yield 'placeholder' => ['__theme_name__', 'MyTheme'];
        yield 'empty' => ['', 'MyTheme'];
    }
}
