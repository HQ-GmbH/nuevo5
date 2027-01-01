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

namespace Shopware\Tests\Unit\Bundle\PluginInstallerBundle\Service;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Bundle\PluginInstallerBundle\Service\LegacyPluginExtractor;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginExtractor;
use Shopware\Components\Plugin\RequirementValidator;
use Shopware\Components\ShopwareReleaseStruct;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

class PluginExtractorTest extends TestCase
{
    private const PLUGIN_XML = '<?xml version="1.0" encoding="utf-8"?><plugin><label>Test</label><version>1.0.0</version></plugin>';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/n5-extractor-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/plugins', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testPluginIsExtracted(): void
    {
        $this->extract(['N5Example/plugin.xml' => self::PLUGIN_XML, 'N5Example/N5Example.php' => '<?php']);

        static::assertFileExists($this->directory . '/plugins/N5Example/plugin.xml');
        static::assertFileExists($this->directory . '/plugins/N5Example/N5Example.php');
    }

    public function testCopyInTheFormerDirectoryIsRemovedAfterwards(): void
    {
        $old = $this->directory . '/Community/Frontend/N5Example';
        mkdir($old, 0777, true);
        touch($old . '/Bootstrap.php');
        try {
            $this->extract(['N5Example/plugin.xml' => self::PLUGIN_XML, 'N5Other/file.txt' => 'x']);
            static::fail('The archive was extracted');
        } catch (RuntimeException) {
            static::assertFileExists($old . '/Bootstrap.php');
        }

        $this->extract(['N5Example/plugin.xml' => self::PLUGIN_XML]);
        static::assertFileExists($this->directory . '/plugins/N5Example/plugin.xml');
        static::assertDirectoryDoesNotExist($old);
        static::assertSame(['.', '..', 'Frontend'], scandir($this->directory . '/Community'));
    }

    public function testPluginOfTheFormerSystem(): void
    {
        $extract = function (array $files): void {
            (new LegacyPluginExtractor())->extract($this->open($files), $this->directory . '/plugins');
        };
        $plugin = $this->directory . '/plugins/Frontend/N5Example';
        $extract(['Frontend/N5Example/Bootstrap.php' => '1', 'Frontend/N5Example/Views/a.tpl' => '1', 'Frontend/N5Example/data' => '1']);

        // Files of the operator stay as before, also in a directory of their own
        $files = new Filesystem();
        $files->dumpFile($plugin . '/Views/own.tpl', 'own');
        $files->dumpFile($plugin . '/keys/own.key', 'own');
        $files->chmod($plugin . '/keys/own.key', 0600);
        $files->dumpFile($this->directory . '/elsewhere/file', 'elsewhere');
        $files->symlink($this->directory . '/elsewhere', $plugin . '/link');
        $extract(['Frontend/N5Example/Bootstrap.php' => '2', 'Frontend/N5Example/Views/a.tpl' => '2', 'Frontend/N5Example/data/new' => '2']);
        static::assertSame(['.', '..', 'Bootstrap.php', 'Views', 'data', 'keys', 'link'], scandir($plugin));
        static::assertSame(['2', '2', '2', 'own', 'own'], array_map(static fn (string $file): string => (string) file_get_contents($plugin . '/' . $file), ['Bootstrap.php', 'Views/a.tpl', 'data/new', 'Views/own.tpl', 'keys/own.key']));
        static::assertSame(0600, (int) fileperms($plugin . '/keys/own.key') & 0777);
        static::assertSame($this->directory . '/elsewhere', readlink($plugin . '/link'));
        static::assertSame(['.', '..', 'Frontend'], scandir($this->directory . '/plugins'));

        $this->expectException(RuntimeException::class);
        $extract(['Other/N5Example/Bootstrap.php' => '3']);
    }

    public function testArchiveWithFilesOfAnotherDirectoryIsRefused(): void
    {
        try {
            $this->extract(['N5Example/plugin.xml' => self::PLUGIN_XML, 'N5Other/file.txt' => 'x']);
            static::fail('The archive was extracted');
        } catch (RuntimeException) {
            static::assertSame(['.', '..'], scandir($this->directory . '/plugins'));
        }
    }

    public function testArchiveWithInvalidPathIsRefused(): void
    {
        try {
            $this->extract(['N5Example/plugin.xml' => self::PLUGIN_XML, 'N5Example/../../file.txt' => 'x']);
            static::fail('The archive was extracted');
        } catch (RuntimeException) {
            static::assertFileDoesNotExist($this->directory . '/file.txt');
            static::assertSame(['.', '..'], scandir($this->directory . '/plugins'));
        }
    }

    /**
     * @param array<string, string> $files name => content
     */
    private function open(array $files): ZipArchive
    {
        $file = $this->directory . '/plugin.zip';
        $archive = new ZipArchive();
        static::assertTrue($archive->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            $archive->addFromString($name, $content);
        }
        $archive->close();
        $archive = new ZipArchive();
        static::assertTrue($archive->open($file));

        return $archive;
    }

    /**
     * @param array<string, string> $files name => content
     */
    private function extract(array $files): void
    {
        (new PluginExtractor(
            $this->directory . '/plugins',
            new Filesystem(),
            ['Community' => $this->directory . '/Community/'],
            new ShopwareReleaseStruct('5.7.20', '', '1'),
            static::createStub(RequirementValidator::class)
        ))->extract($this->open($files));
    }
}
