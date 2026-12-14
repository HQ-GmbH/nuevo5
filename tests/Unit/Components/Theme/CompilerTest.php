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

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Theme\Compiler;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;

#[AllowMockObjectsWithoutExpectations]
class CompilerTest extends TestCase
{
    /**
     * Fresh installation: the persistor creates the first timestamp with time(), i.e. in the same second as the
     * new one. The files just compiled must not be removed as "old" files.
     */
    public function testCompileKeepsNewFilesWhenTimestampIsUnchanged(): void
    {
        // Start early in a second so that compile() runs within the same second as the stored timestamp.
        while (fmod(microtime(true), 1.0) > 0.5) {
            usleep(10000);
        }
        $compiler = $this->createCompiler((string) time());
        $compiler->expects(static::never())->method('clearThemeCache');

        $compiler->compile($this->createShop());
    }

    public function testCompileClearsFilesOfThePreviousTimestamp(): void
    {
        $old = (string) (time() - 3600);
        $shop = $this->createShop();

        $compiler = $this->createCompiler($old);
        $compiler->expects(static::once())->method('clearThemeCache')->with($shop, $old);

        $compiler->compile($shop);
    }

    /**
     * @return Compiler&MockObject
     */
    private function createCompiler(string $storedTimestamp): Compiler
    {
        $compiler = $this->getMockBuilder(Compiler::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getThemeTimestamp', 'compileLess', 'compileJavascript', 'createThemeTimestamp', 'clearThemeCache'])
            ->getMock();
        $compiler->method('getThemeTimestamp')->willReturn($storedTimestamp);
        $compiler->expects(static::once())->method('compileLess');
        $compiler->expects(static::once())->method('compileJavascript');
        $compiler->expects(static::once())->method('createThemeTimestamp');

        return $compiler;
    }

    private function createShop(): Shop
    {
        $shop = $this->createMock(Shop::class);
        $shop->method('getMain')->willReturn(null);
        $shop->method('getTemplate')->willReturn(static::createStub(Template::class));

        return $shop;
    }
}
