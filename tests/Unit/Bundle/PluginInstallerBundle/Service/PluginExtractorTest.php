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
        $extract(['Frontend/N5Example/Bootstrap.php' => '1', 'Frontend/N5Example/old.php' => '1']);
        $extract(['Frontend/N5Example/Bootstrap.php' => '2']);
        static::assertSame(['.', '..', 'Bootstrap.php'], scandir($this->directory . '/plugins/Frontend/N5Example'));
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
