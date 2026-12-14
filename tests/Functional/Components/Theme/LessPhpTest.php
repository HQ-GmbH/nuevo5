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

namespace Shopware\Tests\Functional\Components\Theme;

use Less_Version;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Compiler;
use Shopware\Components\Theme\LessCompiler;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * wikimedia/less.php 5 (Roadmap D5a): the theme compiler keeps the arithmetic of less.php 4 ("math" => "always"),
 * so that divisions outside parentheses in themes of plugins are still evaluated.
 */
class LessPhpTest extends TestCase
{
    use ContainerTrait;

    public function testLessPhpVersion(): void
    {
        static::assertTrue(version_compare(Less_Version::version, '5.5.2', '>='), Less_Version::version);
    }

    public function testCompilerConfigurationEvaluatesDivisionsOutsideParentheses(): void
    {
        $shop = $this->getContainer()->get(ModelManager::class)->getRepository(Shop::class)->getActiveDefault();
        $method = new ReflectionMethod(Compiler::class, 'getCompilerConfiguration');
        $configuration = $method->invoke($this->getContainer()->get(Compiler::class), $shop);
        static::assertIsArray($configuration);
        static::assertSame('always', $configuration['math'] ?? null);

        $file = tempnam(sys_get_temp_dir(), 'n5less');
        static::assertIsString($file);
        file_put_contents($file, '@w: 10px; .a { width: @w / 2; height: (@w / 2); margin: @w * 2; font: 12px/1.5 sans-serif; }');

        $compiler = $this->getContainer()->get('less_compiler');
        static::assertInstanceOf(LessCompiler::class, $compiler);
        try {
            $compiler->reset();
            $compiler->setConfiguration(['compress' => true] + $configuration);
            $compiler->compile($file, '');
            $css = $compiler->get();
        } finally {
            $compiler->reset();
            unlink($file);
        }

        static::assertStringContainsString('width:5px', $css);
        static::assertStringContainsString('height:5px', $css);
        static::assertStringContainsString('margin:20px', $css);
        static::assertStringContainsString('font:12px/1.5 sans-serif', $css);
    }

    /**
     * The theme compiler passes the import directory of a less definition as list; less.php 5 only accepts
     * directory => URL.
     */
    public function testImportDirectoriesAsList(): void
    {
        $dir = sys_get_temp_dir() . '/n5less' . bin2hex(random_bytes(4));
        mkdir($dir . '/lib', 0777, true);
        file_put_contents($dir . '/lib/n5-colors.less', '@n5-color: #0B6E69;');
        file_put_contents($dir . '/main.less', '@import "n5-colors"; .b { color: @n5-color; }');

        $compiler = $this->getContainer()->get('less_compiler');
        static::assertInstanceOf(LessCompiler::class, $compiler);
        try {
            $compiler->reset();
            $compiler->setConfiguration(['compress' => true, 'math' => 'always']);
            $compiler->setImportDirectories([$dir . '/lib/']);
            $compiler->compile($dir . '/main.less', '');
            $css = $compiler->get();
        } finally {
            $compiler->reset();
            unlink($dir . '/lib/n5-colors.less');
            unlink($dir . '/main.less');
            rmdir($dir . '/lib');
            rmdir($dir);
        }

        static::assertStringContainsString('.b{color:#0B6E69}', $css);
    }
}
