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

namespace Shopware\Tests\Unit\Components\Filesystem;

use Nuevo5\Components\Filesystem\ZipEntries;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

class ZipEntriesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5-zip-entries-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/plugins', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testDirectoryOfAUsualArchive(): void
    {
        static::assertSame('MyPlugin', ZipEntries::directory($this->archive(['MyPlugin/plugin.xml' => 'x', 'MyPlugin/Resources/views/index.tpl' => 'x']), 1));
        static::assertSame('Frontend/MyPlugin', ZipEntries::directory($this->archive(['Frontend/MyPlugin/Bootstrap.php' => 'x', 'Frontend/MyPlugin/Views/a.tpl' => 'x']), 2));
    }

    #[TestWith(['../file.txt', 1])]
    #[TestWith(['MyPlugin/../../file.txt', 1])]
    #[TestWith(['/file.txt', 1])]
    #[TestWith(['MyPlugin\\..\\..\\file.txt', 1])]
    #[TestWith(['C:/file.txt', 1])]
    #[TestWith(['Other/file.txt', 1])]
    #[TestWith(['MyPluginOther/file.txt', 1])]
    #[TestWith(['file.txt', 1])]
    #[TestWith(['MyPlugin/Other/file.txt', 2])]
    public function testFilesOutsideOfTheDirectoryAreRefused(string $name, int $depth): void
    {
        $this->expectException(RuntimeException::class);
        ZipEntries::directory($this->archive(['MyPlugin/Name/plugin.xml' => 'x', $name => 'x']), $depth);
    }

    public function testReplacesADirectoryAsAWhole(): void
    {
        $path = $this->directory . '/plugins/MyPlugin';
        foreach (['1', '2'] as $version) {
            ZipEntries::install($this->archive(['MyPlugin/plugin.xml' => $version, 'MyPlugin/only' . $version . '.txt' => 'x']), 'MyPlugin', $this->directory . '/plugins');
            static::assertSame(['only' . $version . '.txt', 'plugin.xml'], $this->names($path));
            static::assertStringEqualsFile($path . '/plugin.xml', $version);
        }
        static::assertSame(['MyPlugin'], $this->names($this->directory . '/plugins'));
        // The web server reads images and scripts
        static::assertSame(0666 & ~umask(), (int) fileperms($path . '/plugin.xml') & 0777);
    }

    public function testAnErrorKeepsTheOldFiles(): void
    {
        $path = $this->directory . '/plugins/MyPlugin';
        ZipEntries::install($this->archive(['MyPlugin/plugin.xml' => 'old']), 'MyPlugin', $this->directory . '/plugins');
        $damaged = $this->archive(['MyPlugin/a.txt' => 'x', 'MyPlugin/plugin.xml' => 'new content']);
        file_put_contents($damaged, str_replace('new content', 'bad content', (string) file_get_contents($damaged)));
        try {
            ZipEntries::install($damaged, 'MyPlugin', $this->directory . '/plugins');
            static::fail('A damaged archive was installed');
        } catch (RuntimeException) {
            static::assertSame(['plugin.xml'], $this->names($path));
            static::assertStringEqualsFile($path . '/plugin.xml', 'old');
            static::assertSame(['MyPlugin'], $this->names($this->directory . '/plugins'));
        }
    }

    public function testALinkIsNotReplaced(): void
    {
        mkdir($this->directory . '/source');
        symlink($this->directory . '/source', $this->directory . '/plugins/MyPlugin');
        try {
            ZipEntries::install($this->archive(['MyPlugin/plugin.xml' => 'x']), 'MyPlugin', $this->directory . '/plugins');
            static::fail('The link was replaced');
        } catch (RuntimeException) {
            static::assertTrue(is_link($this->directory . '/plugins/MyPlugin'));
            static::assertSame([], $this->names($this->directory . '/source'));
        }
    }

    /**
     * @return list<string>
     */
    private function names(string $directory): array
    {
        return array_values(array_diff((array) scandir($directory), ['.', '..']));
    }

    /**
     * @param array<string, string> $files content by name
     */
    private function archive(array $files): string
    {
        $file = $this->directory . '/' . bin2hex(random_bytes(4)) . '.zip';
        $archive = new ZipArchive();
        static::assertTrue($archive->open($file, ZipArchive::CREATE));
        foreach ($files as $name => $content) {
            $archive->addFromString($name, $content);
            $archive->setCompressionName($name, ZipArchive::CM_STORE);
        }
        $archive->close();

        return $file;
    }
}
