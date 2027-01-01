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

namespace Shopware\Tests\Unit\PluginMigration;

use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use Nuevo5\PluginMigration\Migration\PluginSource;
use Nuevo5\PluginMigration\Migration\Workspace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * Safe extraction of uploaded plugin ZIP files (Zip Slip, links, limits) and the work directories below var/.
 */
class SafeZipExtractorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = FixturePlugin::createTemporaryDirectory();
    }

    protected function tearDown(): void
    {
        FixturePlugin::remove($this->directory);
    }

    public function testValidArchiveIsExtracted(): void
    {
        $zip = $this->createZip([
            'N5FixtureZip/' => null,
            'N5FixtureZip/plugin.xml' => '<plugin/>',
            'N5FixtureZip/Resources/views/a.tpl' => 'a',
            '__MACOSX/N5FixtureZip/._plugin.xml' => 'x',
            'N5FixtureZip/.DS_Store' => 'x',
            'N5FixtureZip/Resources/Thumbs.db' => 'x',
        ]);

        $count = (new SafeZipExtractor())->extract($zip, $this->directory . '/out');

        static::assertSame(2, $count);
        static::assertSame('<plugin/>', file_get_contents($this->directory . '/out/N5FixtureZip/plugin.xml'));
        static::assertFileExists($this->directory . '/out/N5FixtureZip/Resources/views/a.tpl');
        static::assertDirectoryDoesNotExist($this->directory . '/out/__MACOSX');
    }

    public function testNamesTheFilesWithoutExtracting(): void
    {
        $zip = $this->createZip(['a/' => null, 'a/b.txt' => 'x', '__MACOSX/a/._b.txt' => 'x']);

        static::assertSame(['a/b.txt'], (new SafeZipExtractor())->fileNames($zip));

        $this->expectException(ExtractionException::class);
        (new SafeZipExtractor(1))->fileNames($this->createZip(['a/b.txt' => 'x', '../c.txt' => 'x']));
    }

    /**
     * @param array<string, string|null> $entries
     */
    #[DataProvider('unsafeArchiveProvider')]
    public function testUnsafeArchiveIsRejected(array $entries, string $message, string $reason): void
    {
        $zip = $this->createZip($entries);

        try {
            (new SafeZipExtractor())->extract($zip, $this->directory . '/out');
            static::fail('Unsafe archive was extracted');
        } catch (ExtractionException $exception) {
            static::assertStringContainsString($message, $exception->getMessage());
            static::assertSame($reason, $exception->reason);
        }
        static::assertDirectoryDoesNotExist($this->directory . '/out');
        static::assertFileDoesNotExist($this->directory . '/escaped.txt');
    }

    /**
     * @return iterable<string, array{array<string, string|null>, string, string}>
     */
    public static function unsafeArchiveProvider(): iterable
    {
        yield 'parent directory' => [['a/../../escaped.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'leading parent directory' => [['../escaped.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'absolute path' => [['/tmp/escaped.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'backslash' => [['a\\..\\..\\escaped.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'drive letter' => [['C:/escaped.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'empty segment' => [['a//b.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'only dots' => [['a/./b.txt' => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'control character' => [["a/b\n.txt" => 'x'], 'Unzulässiger Pfad', 'path'];
        yield 'duplicate in other case' => [['a/B.txt' => 'x', 'a/b.txt' => 'y'], 'Doppelter Eintrag', 'duplicate'];
        yield 'file and directory' => [['a/b' => 'x', 'a/b/c.txt' => 'y'], 'gleichem Namen', 'name_conflict'];
    }

    public function testSymbolicLinkIsRejected(): void
    {
        $file = $this->directory . '/link.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        $zip->addFromString('plugin/link', '/etc/passwd');
        $zip->setExternalAttributesName('plugin/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();

        $this->expectException(ExtractionException::class);
        $this->expectExceptionMessage('Symbolische Verknüpfung');

        (new SafeZipExtractor())->extract($file, $this->directory . '/out');
    }

    public function testEncryptedEntryIsRejected(): void
    {
        $method = null;
        foreach (['EM_AES_256', 'EM_TRAD_PKWARE'] as $name) {
            if (\defined(ZipArchive::class . '::' . $name) && ZipArchive::isEncryptionMethodSupported((int) \constant(ZipArchive::class . '::' . $name), true)) {
                $method = (int) \constant(ZipArchive::class . '::' . $name);
                break;
            }
        }
        if ($method === null) {
            static::markTestSkipped('libzip cannot write encrypted entries');
        }
        $file = $this->directory . '/encrypted.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        $zip->addFromString('plugin/a.php', '<?php');
        $zip->setEncryptionName('plugin/a.php', $method, 'fixture-only');
        $zip->close();

        $this->expectException(ExtractionException::class);
        $this->expectExceptionMessage('Verschlüsselter Eintrag');

        (new SafeZipExtractor())->extract($file, $this->directory . '/out');
    }

    public function testLimits(): void
    {
        $zip = $this->createZip(['a.txt' => str_repeat('a', 2000), 'b.txt' => str_repeat('b', 2000), 'c.txt' => 'c']);

        foreach ([
            'Einträge' => new SafeZipExtractor(2),
            'Datei zu groß' => new SafeZipExtractor(10, 1000),
            'zu groß' => new SafeZipExtractor(10, 3000, 3000),
        ] as $message => $extractor) {
            try {
                $extractor->extract($zip, $this->directory . '/out');
                static::fail('Limit not enforced: ' . $message);
            } catch (ExtractionException $exception) {
                static::assertStringContainsString($message, $exception->getMessage());
            }
            static::assertDirectoryDoesNotExist($this->directory . '/out');
        }
    }

    /**
     * Content and archive directory do not agree: nothing of it stays, not even the good files before.
     */
    public function testDamagedEntriesLeaveNothingBehind(): void
    {
        $file = $this->directory . '/stored.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        foreach (['plugin/a.txt' => 'fine', 'plugin/b.txt' => 'original content'] as $name => $content) {
            $zip->addFromString($name, $content);
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
        $zip->close();
        $content = (string) file_get_contents($file);
        static::assertSame(1, substr_count($content, 'original content'));
        static::assertSame(2, substr_count($content, pack('V', 16) . pack('V', 16)), 'sizes in both headers');
        foreach ([
            'content' => str_replace('original content', 'another  content', $content),
            'size' => str_replace(pack('V', 16) . pack('V', 16), pack('V', 16) . pack('V', 5), $content),
        ] as $name => $damaged) {
            file_put_contents($file, $damaged);
            try {
                (new SafeZipExtractor())->extract($file, $this->directory . '/out');
                static::fail('Damaged archive was extracted: ' . $name);
            } catch (ExtractionException $exception) {
                static::assertSame(ExtractionException::UNREADABLE, $exception->reason, $name);
            }
            static::assertDirectoryDoesNotExist($this->directory . '/out', $name);
        }
        file_put_contents($file, $content);
        static::assertSame(2, (new SafeZipExtractor())->extract($file, $this->directory . '/out'));
    }

    public function testArchivesInsideAreOnlyFiles(): void
    {
        $inner = $this->createZip(['../escaped.txt' => 'x']);
        $zip = $this->createZip(['plugin/inner.zip' => (string) file_get_contents($inner)]);

        static::assertSame(1, (new SafeZipExtractor())->extract($zip, $this->directory . '/out'));
        static::assertFileEquals($inner, $this->directory . '/out/plugin/inner.zip');
        static::assertFileDoesNotExist($this->directory . '/escaped.txt');
    }

    public function testExistingTargetAndInvalidFileAreRejected(): void
    {
        $zip = $this->createZip(['a.txt' => 'a']);
        mkdir($this->directory . '/exists');
        try {
            (new SafeZipExtractor())->extract($zip, $this->directory . '/exists');
            static::fail('Existing target accepted');
        } catch (ExtractionException) {
        }

        file_put_contents($this->directory . '/broken.zip', 'no zip');
        $this->expectException(ExtractionException::class);
        (new SafeZipExtractor())->extract($this->directory . '/broken.zip', $this->directory . '/out');
    }

    public function testPluginSourceExtractsIntoWorkDirectoryAndCleansUp(): void
    {
        $zip = $this->createZip(['N5FixtureZip/plugin.xml' => '<plugin/>', 'N5FixtureZip/N5FixtureZip.php' => '<?php']);
        $workspace = new Workspace($this->directory . '/var/plugin-migration');

        $source = PluginSource::open($zip, $workspace);

        static::assertTrue($source->isExtracted());
        static::assertStringStartsWith($this->directory . '/var/plugin-migration/', $source->root);
        static::assertSame('N5FixtureZip', basename($source->root));
        $source->close();
        static::assertStringContainsString('Require all denied', (string) file_get_contents($this->directory . '/var/plugin-migration/.htaccess'));
        static::assertSame([], array_values(array_diff((array) scandir($this->directory . '/var/plugin-migration'), ['.', '..', '.htaccess'])));
    }

    public function testPluginSourceRemovesWorkDirectoryOnUnsafeArchive(): void
    {
        $zip = $this->createZip(['../escaped.txt' => 'x']);
        $workspace = new Workspace($this->directory . '/var/plugin-migration');

        try {
            PluginSource::open($zip, $workspace);
            static::fail('Unsafe archive accepted');
        } catch (ExtractionException) {
        }
        static::assertSame([], array_values(array_diff((array) scandir($this->directory . '/var/plugin-migration'), ['.', '..', '.htaccess'])));
    }

    public function testWorkspaceRemovesOnlyItsOwnDirectories(): void
    {
        $workspace = new Workspace($this->directory . '/var/plugin-migration');
        mkdir($this->directory . '/other');

        $this->expectException(RuntimeException::class);
        $workspace->remove($this->directory . '/other');
    }

    /**
     * @param array<string, string|null> $entries null creates a directory entry
     */
    private function createZip(array $entries): string
    {
        $file = $this->directory . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        foreach ($entries as $name => $content) {
            if ($content === null) {
                $zip->addEmptyDir(rtrim($name, '/'));
            } else {
                $zip->addFromString($name, $content);
            }
        }
        $zip->close();

        return $file;
    }
}
