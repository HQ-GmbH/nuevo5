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

namespace Shopware\Tests\Unit\Components\Filesystem;

use Nuevo5\Components\Filesystem\ZipEntries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

class ZipEntriesTest extends TestCase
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

    public function testNamesOfAUsualArchive(): void
    {
        $archive = $this->archive(['MyPlugin/plugin.xml', 'MyPlugin/Resources/views/index.tpl']);

        static::assertSame(['MyPlugin/plugin.xml', 'MyPlugin/Resources/views/index.tpl'], ZipEntries::names($archive));
        ZipEntries::assertDirectory($archive, 'MyPlugin');
        $archive->close();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function outsideNames(): array
    {
        return [
            'parent directory' => ['../file.txt'],
            'parent directory inside' => ['MyPlugin/../../file.txt'],
            'absolute' => ['/file.txt'],
            'backslash' => ['MyPlugin\\..\\..\\file.txt'],
            'drive' => ['C:/file.txt'],
        ];
    }

    #[DataProvider('outsideNames')]
    public function testEntriesOutsideOfTheTargetAreRefused(string $name): void
    {
        $archive = $this->archive([$name, 'MyPlugin/plugin.xml']);

        $this->expectException(RuntimeException::class);
        ZipEntries::names($archive);
    }

    public function testEveryEntryBelongsToTheDirectory(): void
    {
        $archive = $this->archive(['Other/file.txt', 'MyPlugin/plugin.xml']);

        $this->expectException(RuntimeException::class);
        ZipEntries::assertDirectory($archive, 'MyPlugin');
    }

    public function testDirectoryWithTheSameBeginningIsAnotherOne(): void
    {
        $archive = $this->archive(['MyPlugin/plugin.xml', 'MyPluginOther/file.txt']);

        $this->expectException(RuntimeException::class);
        ZipEntries::assertDirectory($archive, 'MyPlugin');
    }

    /**
     * @param list<string> $names
     */
    private function archive(array $names): ZipArchive
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5zip');
        $this->files[] = $file;
        $archive = new ZipArchive();
        static::assertTrue($archive->open($file, ZipArchive::OVERWRITE));
        foreach ($names as $name) {
            $archive->addFromString($name, 'content');
        }
        $archive->close();
        $archive = new ZipArchive();
        static::assertTrue($archive->open($file));

        return $archive;
    }
}
