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

namespace Shopware\Tests\Unit\PluginSdk;

use FilesystemIterator;
use Nuevo5\PluginSdk\Internal\ExtensionCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Examples and templates of the SDK follow the rules vendors have to follow, and the guide (docs/plugins/) quotes them as
 * they are.
 */
class PluginSdkExamplesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';
    private const SDK = self::ROOT . '/plugin-sdk';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5_sdk_' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    /**
     * @param list<string> $parts directories below plugin-sdk/ that make up the plugin
     */
    #[DataProvider('pluginProvider')]
    public function testPluginHasNoFindings(array $parts): void
    {
        $files = new Filesystem();
        foreach ($parts as $part) {
            $files->mirror(self::SDK . '/' . $part, $this->directory);
        }
        if (is_dir($this->directory . '/admin-src')) {
            // As the build does it; admin-app/tests/sdk-examples.test.ts runs the real one
            $files->mirror($this->directory . '/admin-src/public', $this->directory . '/Resources/admin');
            $files->dumpFile($this->directory . '/Resources/admin/index.js', 'export default function () {}');
            $files->copy($this->directory . '/admin-src/style.css', $this->directory . '/Resources/admin/style.css');
        }

        static::assertFileExists($this->directory . '/plugin.xml');
        static::assertSame([], ExtensionCheck::run($this->directory));
        if (is_dir($this->directory . '/Resources/views')) {
            // Without it the shop does not know the templates and does not say so
            $classes = glob($this->directory . '/Acme*.php') ?: [];
            static::assertStringContainsString('protected $autoloadViews = true;', implode('', array_map(file_get_contents(...), $classes)));
        }
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function pluginProvider(): iterable
    {
        yield 'smallest plugin' => [['examples/AcmeHello']];
        yield 'example' => [['examples/AcmeSizeAdvisor']];
        yield 'all templates together' => [['templates/server', 'templates/admin-extension', 'templates/storefront', 'templates/storefront-vue']];
    }

    public function testExampleUsesTheBuildOfTheTemplate(): void
    {
        foreach (['vite.config.ts', 'tsconfig.json', 'admin-src/sdk.ts'] as $file) {
            static::assertFileEquals(self::SDK . '/templates/admin-extension/' . $file, self::SDK . '/examples/AcmeSizeAdvisor/' . $file);
        }
    }

    /**
     * A comment <!-- plugin-sdk/… --> above a code block names the file it is taken from.
     */
    public function testGuideQuotesTheExamplesAsTheyAre(): void
    {
        $quotes = 0;
        foreach ($this->guide() as $page => $text) {
            preg_match_all('/^<!-- (plugin-sdk\/\S+) -->\n```\w*\n(.*?)^```$/ms', $text, $blocks, PREG_SET_ORDER);
            static::assertCount(substr_count($text, '<!-- plugin-sdk/'), $blocks, $page . ': the comment is directly above the code');
            foreach ($blocks as [, $file, $code]) {
                static::assertFileExists(self::ROOT . '/' . $file, $page);
                static::assertStringContainsString(self::lines($code), self::lines((string) file_get_contents(self::ROOT . '/' . $file)), $page . ' and ' . $file . ' differ');
                ++$quotes;
            }
        }
        static::assertGreaterThan(10, $quotes);
    }

    public function testLinksOfTheGuideLeadSomewhere(): void
    {
        foreach ($this->guide() as $page => $text) {
            preg_match_all('/\]\((?!https?:|#)([^)#\s]+)/', $text, $links);
            foreach ($links[1] as $link) {
                static::assertFileExists(self::ROOT . '/' . \dirname($page) . '/' . $link, $page);
            }
        }
    }

    /**
     * @return array<string, string> text by path of the page
     */
    private function guide(): array
    {
        $pages = [];
        foreach (['docs/plugins', 'plugin-sdk'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/' . $directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file instanceof SplFileInfo && $file->getExtension() === 'md') {
                    $pages[substr($file->getPathname(), \strlen(self::ROOT) + 1)] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $pages;
    }

    /**
     * Indentation and empty lines do not matter.
     */
    private static function lines(string $code): string
    {
        return "\n" . implode("\n", array_filter(array_map(trim(...), explode("\n", $code)), static fn (string $line): bool => $line !== '')) . "\n";
    }
}
