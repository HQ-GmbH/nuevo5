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

use Enlight_Event_EventManager;
use Nuevo5\Components\Theme\MinifiedJavascript;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\PluginInstallerBundle\Service\UniqueIdGeneratorInterface;
use Shopware\Components\ShopwareReleaseStruct;
use Shopware\Components\Theme;
use Shopware\Components\Theme\Compiler;
use Shopware\Components\Theme\Compressor\CompressorInterface;
use Shopware\Components\Theme\Compressor\Js;
use Shopware\Components\Theme\Inheritance;
use Shopware\Components\Theme\LessCompiler;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\Service;
use Shopware\Components\Theme\TimestampPersistor;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Models\Theme\Settings;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Which scripts the theme compiler takes from the minified copies of the release package (javascript.min.json).
 */
class MinifiedJavascriptTest extends TestCase
{
    private const FIRST = "/* note */\nwindow.first = function (element) {\n    return element;\n};\n";

    private const SECOND = "window.second = 'source';\n";

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-minified-' . bin2hex(random_bytes(6));
        $this->write('themes/Frontend/Responsive/frontend/_public/src/js/first.js', self::FIRST);
        $this->write('themes/Frontend/Responsive/frontend/_public/src/js/second.js', self::SECOND);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testFreshCopiesAreUsedInTheOrderOfTheFiles(): void
    {
        $this->writeCopies(['src/js/first.js' => [self::FIRST, 'copy1()'], 'src/js/second.js' => [self::SECOND, 'copy2()']]);
        $plugin = $this->write('custom/plugins/Acme/Resources/frontend/js/acme.js', "acme( 1 );\n");

        static::assertSame("copy1();\nacme(1);\ncopy2();\n", $this->compile([$this->script('first'), $plugin, $this->script('second')]));
    }

    public function testChangedSourceIsCompressedItself(): void
    {
        $this->writeCopies(['src/js/first.js' => [self::FIRST, 'copy1()'], 'src/js/second.js' => [self::SECOND, 'copy2()']]);
        $this->write('themes/Frontend/Responsive/frontend/_public/src/js/first.js', "changed( 1 );\n");

        static::assertSame("changed(1);\ncopy2();\n", $this->compile([$this->script('first'), $this->script('second')]));
    }

    public function testWithoutCopiesTheResultIsTheOneOfTheCompressor(): void
    {
        $files = [$this->script('first'), $this->script('second')];
        $expected = (new Js())->compress(self::FIRST . ";\n" . self::SECOND . ";\n");

        static::assertSame($expected, $this->compile($files), 'no file');
        $this->writeCopies(['src/js/other.js' => [self::FIRST, 'copy1()']]);
        static::assertSame($expected, $this->compile($files), 'no entry');
        $this->write('themes/Frontend/Responsive/' . MinifiedJavascript::FILE, '{"format":1,"files":{"src/js/first.js"');
        static::assertSame($expected, $this->compile($files), 'file cut off');
        $this->write('themes/Frontend/Responsive/' . MinifiedJavascript::FILE, '{"format":2,"files":{}}');
        static::assertSame($expected, $this->compile($files), 'other format');
    }

    public function testDamagedCopyIsNotUsed(): void
    {
        $this->writeCopies(['src/js/second.js' => [self::SECOND, 'copy2()']]);
        $file = $this->directory . '/themes/Frontend/Responsive/' . MinifiedJavascript::FILE;
        file_put_contents($file, str_replace('copy2()', 'copy2(', (string) file_get_contents($file)));

        static::assertSame((new Js())->compress(self::SECOND . ";\n"), $this->compile([$this->script('second')]));
    }

    public function testFileOfAnotherThemeWithTheSamePathIsNotReplaced(): void
    {
        $this->writeCopies(['src/js/first.js' => [self::FIRST, 'copy1()']]);
        $own = $this->write('themes/Frontend/Acme/frontend/_public/src/js/first.js', self::SECOND);

        static::assertSame((new Js())->compress(self::SECOND . ";\n"), $this->compile([$own]));
    }

    public function testDevelopmentModeKeepsTheSources(): void
    {
        $this->writeCopies(['src/js/first.js' => [self::FIRST, 'copy1()']]);

        static::assertSame(self::FIRST . ";\n", $this->compile([$this->script('first')], false));
    }

    public function testCompressorOfAPluginGetsAllSources(): void
    {
        $this->writeCopies(['src/js/first.js' => [self::FIRST, 'copy1()']]);
        $compressor = $this->createMock(CompressorInterface::class);
        $compressor->expects(static::once())->method('compress')->with(self::FIRST . ";\n" . self::SECOND . ";\n")->willReturn('plugin');

        static::assertSame('plugin', $this->compile([$this->script('first'), $this->script('second')], true, $compressor));
    }

    public function testCheckOfAPackageNamesScriptsWithoutFittingCopy(): void
    {
        $this->writeCopies(['a.js' => ['a', 'copy'], 'b.js' => ['b', 'copy']]);
        $content = (string) file_get_contents($this->directory . '/themes/Frontend/Responsive/' . MinifiedJavascript::FILE);

        static::assertSame([], MinifiedJavascript::outdated($content, ['a.js' => 'a', 'b.js' => 'b']));
        static::assertSame(['b.js', 'c.js'], MinifiedJavascript::outdated($content, ['a.js' => 'a', 'b.js' => 'changed', 'c.js' => 'c']));
        static::assertSame(['a.js'], MinifiedJavascript::outdated('', ['a.js' => 'a']));
    }

    /**
     * The build (admin-app/build/theme-javascript.ts) and the check of a package read the names the same way.
     */
    public function testNamesOfTheScriptsAreReadFromTheThemeClass(): void
    {
        $theme = \dirname(__DIR__, 4) . '/themes/Frontend/Responsive/';
        $names = MinifiedJavascript::scriptsOfTheme((string) file_get_contents($theme . 'Theme.php'));

        static::assertContains('src/js/jquery.plugin-base.js', $names);
        static::assertContains('vendors/js/jquery.transit/jquery.transit.js', $names);
        static::assertNotContains('vendors/js/jquery/jquery.min.js', $names);
        static::assertGreaterThan(55, \count($names));
        foreach ($names as $name) {
            static::assertFileExists($theme . 'frontend/_public/' . $name);
        }
    }

    /**
     * @param list<string> $files
     */
    private function compile(array $files, bool $compress = true, CompressorInterface $compressor = new Js()): string
    {
        $theme = static::createStub(Theme::class);
        $theme->method('getDiscardedJavascriptThemes')->willReturn([]);
        $inheritance = static::createStub(Inheritance::class);
        $inheritance->method('buildInheritances')->willReturn(['bare' => [static::createStub(Template::class)], 'custom' => []]);
        $inheritance->method('getTheme')->willReturn($theme);
        $inheritance->method('getTemplateJavascriptFiles')->willReturn($files);

        $settings = new Settings();
        $settings->setCompressJs($compress);
        $service = static::createStub(Service::class);
        $service->method('getSystemConfiguration')->willReturn($settings);

        $pathResolver = static::createStub(PathResolver::class);
        $pathResolver->method('getTmpJsFilePath')->willReturn($this->directory . '/theme.js.tmp');
        $pathResolver->method('getJsFilePath')->willReturn($this->directory . '/theme.js');

        $compiler = new Compiler(
            $this->directory,
            static::createStub(LessCompiler::class),
            $pathResolver,
            $inheritance,
            $service,
            $compressor,
            new Enlight_Event_EventManager(),
            static::createStub(TimestampPersistor::class),
            new ShopwareReleaseStruct('1', '', '1'),
            static::createStub(UniqueIdGeneratorInterface::class)
        );
        $shop = static::createStub(Shop::class);
        $shop->method('getMain')->willReturn(null);
        $compiler->compileJavascript('1', static::createStub(Template::class), $shop);

        return (string) file_get_contents($this->directory . '/theme.js');
    }

    private function script(string $name): string
    {
        return $this->directory . '/themes/Frontend/Responsive/frontend/_public/src/js/' . $name . '.js';
    }

    /**
     * @param array<string, array{0: string, 1: string}> $copies name => source, minified copy
     */
    private function writeCopies(array $copies): void
    {
        $files = [];
        foreach ($copies as $name => [$source, $code]) {
            $files[$name] = ['source' => hash('sha256', $source), 'minified' => hash('sha256', $code), 'code' => $code];
        }
        $this->write('themes/Frontend/Responsive/' . MinifiedJavascript::FILE, json_encode(['format' => 1, 'files' => $files], JSON_THROW_ON_ERROR));
    }

    private function write(string $file, string $content): string
    {
        (new Filesystem())->dumpFile($this->directory . '/' . $file, $content);

        return $this->directory . '/' . $file;
    }
}
