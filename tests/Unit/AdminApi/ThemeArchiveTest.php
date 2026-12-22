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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Theme\ThemeArchive;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * An uploaded theme is checked completely before anything is written, and nothing in it is run.
 */
class ThemeArchiveTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testReadsNameAndParentWithoutRunningTheTheme(): void
    {
        $zip = $this->zip([
            'MyTheme/' => null,
            'MyTheme/Theme.php' => self::theme('MyTheme', "'Responsive'", 'throw new \RuntimeException("must not run");'),
            'MyTheme/frontend/_public/src/less/all.less' => '',
            '__MACOSX/MyTheme/._Theme.php' => 'x',
            '.DS_Store' => 'x',
            'readme.txt' => 'x',
        ]);

        $package = (new ThemeArchive())->inspect($zip);

        static::assertSame('MyTheme', $package->key);
        static::assertSame('Responsive', $package->extends);
    }

    public function testAThemeWithoutParentNeedsItsOwnTemplates(): void
    {
        static::assertSame('theme_no_parent', $this->refusal(['Own/Theme.php' => self::theme('Own', 'null')])['code']);

        $package = (new ThemeArchive())->inspect($this->zip(['Own/Theme.php' => self::theme('Own', 'null'), 'Own/frontend/index/index.tpl' => 'x']));
        static::assertNull($package->extends);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, string}>
     */
    public static function refused(): iterable
    {
        $good = self::theme('Good', "'Bare'");
        yield 'path outside' => [['Good/Theme.php' => $good, 'Good/../../evil.php' => 'x'], 'archive_invalid'];
        yield 'absolute path' => [['Good/Theme.php' => $good, '/tmp/evil.php' => 'x'], 'archive_invalid'];
        yield 'backslash' => [['Good/Theme.php' => $good, 'Good\\..\\evil.php' => 'x'], 'archive_invalid'];
        yield 'same file twice for some file systems' => [['Good/Theme.php' => $good, 'Good/theme.php' => 'x'], 'archive_invalid'];
        yield 'without folder' => [['Theme.php' => $good, 'frontend/index/index.tpl' => 'x'], 'theme_no_folder'];
        yield 'only loose files' => [['readme.txt' => 'x'], 'theme_empty'];
        yield 'two folders' => [['Good/Theme.php' => $good, 'Other/Theme.php' => 'x'], 'theme_several'];
        yield 'name of the folder' => [['my-theme/Theme.php' => $good], 'theme_name'];
        yield 'no Theme.php' => [['Good/plugin.xml' => 'x'], 'theme_no_class'];
        yield 'other namespace' => [['Good/Theme.php' => self::theme('Other', "'Bare'")], 'theme_class'];
        yield 'no class' => [['Good/Theme.php' => '<?php namespace Shopware\Themes\Good; phpinfo();'], 'theme_class'];
        yield 'syntax' => [['Good/Theme.php' => '<?php namespace Shopware\Themes\Good; class Theme extends {'], 'theme_syntax'];
        yield 'computed parent' => [['Good/Theme.php' => self::theme('Good', 'self::PARENT')], 'theme_parent'];
        yield 'extends itself' => [['Good/Theme.php' => self::theme('Good', "'Good'")], 'theme_parent'];
    }

    /**
     * @param array<string, string|null> $entries
     */
    #[DataProvider('refused')]
    public function testRefusesWithAReason(array $entries, string $code): void
    {
        static::assertSame($code, $this->refusal($entries)['code']);
    }

    public function testRefusesSymbolicLinks(): void
    {
        $path = $this->zip(['Good/Theme.php' => self::theme('Good', "'Bare'"), 'Good/link' => '/etc/passwd']);
        $zip = new ZipArchive();
        $zip->open($path);
        $zip->setExternalAttributesName('Good/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();

        $problem = $this->refusalOf($path);
        static::assertSame('archive_invalid', $problem['code']);
        static::assertSame(['reason' => 'link', 'entry' => 'Good/link'], $problem['archive']);
    }

    public function testRefusesTooManyAndTooLargeFiles(): void
    {
        $path = $this->zip(['Good/Theme.php' => self::theme('Good', "'Bare'"), 'Good/a' => str_repeat('a', 3000), 'Good/b' => str_repeat('b', 3000)]);

        foreach ([new SafeZipExtractor(2), new SafeZipExtractor(10, 2000), new SafeZipExtractor(10, 4000, 5000)] as $extractor) {
            static::assertSame('archive_invalid', $this->refusalOf($path, new ThemeArchive($extractor))['code']);
        }
    }

    public function testRefusesOtherFiles(): void
    {
        $path = $this->temporary();
        file_put_contents($path, '<?php echo 1;');

        static::assertSame('archive_invalid', $this->refusalOf($path)['code']);
    }

    /**
     * @param array<string, string|null> $entries
     *
     * @return array<string, mixed>
     */
    private function refusal(array $entries): array
    {
        return $this->refusalOf($this->zip($entries));
    }

    /**
     * @return array<string, mixed>
     */
    private function refusalOf(string $path, ThemeArchive $archive = new ThemeArchive()): array
    {
        try {
            $archive->inspect($path);
        } catch (ProblemException $problem) {
            static::assertSame(422, $problem->getStatus());

            return $problem->toArray();
        }
        static::fail('The archive was accepted.');
    }

    private static function theme(string $namespace, string $extend, string $body = ''): string
    {
        return "<?php\nnamespace Shopware\\Themes\\" . $namespace . ";\n" . $body . "\nclass Theme extends \\Shopware\\Components\\Theme\n{\n    protected \$extend = " . $extend . ";\n    protected \$name = 'Test';\n}\n";
    }

    /**
     * @param array<string, string|null> $entries
     */
    private function zip(array $entries): string
    {
        $path = $this->temporary();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $content === null ? $zip->addEmptyDir($name) : $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function temporary(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5theme');
        $this->files[] = $path;

        return $path;
    }
}
