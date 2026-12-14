<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\Filesystem;

use Doctrine\Deprecations\Deprecation;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\StorageAttributes;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Filesystem\CompatibleFilesystem;
use Nuevo5\Components\Filesystem\LegacyDirectoryListing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Shopware\Components\Filesystem\PrefixFilesystem;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;

/**
 * nuevo5: Flysystem 3; tested against a local filesystem in a temporary directory instead of mocks of Flysystem 1.
 */
class PrefixFilesystemTest extends TestCase
{
    private const PREFIX = 'plugins/swag_simple_test/';

    private string $root;

    private CompatibleFilesystem $inner;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/n5prefix' . bin2hex(random_bytes(4));
        $this->inner = new CompatibleFilesystem(new LocalFilesystemAdapter($this->root));
    }

    protected function tearDown(): void
    {
        $this->inner->deleteDirectory('');
        if (is_dir($this->root)) {
            rmdir($this->root);
        }
    }

    /**
     * Call protected/private method of a class.
     *
     * @param object       $object     instantiated object that we will run method on
     * @param string       $methodName Method name to call
     * @param array<mixed> $parameters array of parameters to pass into method
     *
     * @return mixed method return
     */
    public function invokeMethod($object, $methodName, array $parameters = [])
    {
        $reflection = new ReflectionClass(\get_class($object));
        $method = $reflection->getMethod($methodName);

        return $method->invokeArgs($object, $parameters);
    }

    public function testEmptyPrefix(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The prefix must not be empty.');

        new PrefixFilesystem(static::createStub(FilesystemOperator::class), '');
    }

    /**
     * @return list<array{string, string}>
     */
    public static function getPrefixNormalizationData(): array
    {
        return [
            ['simplePrefix', 'simplePrefix/'],
            ['simplePrefix/', 'simplePrefix/'],
            ['/simplePrefix/', 'simplePrefix/'],
            ['//simplePrefix//', 'simplePrefix/'],
            ['subfolder/my_prefix', 'subfolder/my_prefix/'],
            ['subfolder/my_prefix/', 'subfolder/my_prefix/'],
            ['/subfolder/my_prefix', 'subfolder/my_prefix/'],
            ['/subfolder/my_prefix/', 'subfolder/my_prefix/'],
            ['//subfolder/my_prefix//', 'subfolder/my_prefix/'],
        ];
    }

    /**
     * @return list<array{string, string, string}>
     */
    public static function getStripPrefixData(): array
    {
        return [
            ['simplePrefix', 'simplePrefix/swag/file.txt', 'swag/file.txt'],
            ['simplePrefix/', 'simplePrefix/swag/', 'swag/'],
            ['/simplePrefix/', 'simplePrefix/simplePrefix/foo.txt', 'simplePrefix/foo.txt'],
            ['//simplePrefix//', 'prefix/swag.txt', 'prefix/swag.txt'],
        ];
    }

    #[DataProvider('getPrefixNormalizationData')]
    public function testPrefixNormalization(string $prefix, string $expectedPrefix): void
    {
        $prefixFilesystem = new PrefixFilesystem(static::createStub(FilesystemOperator::class), $prefix);

        static::assertSame($expectedPrefix, $this->invokeMethod($prefixFilesystem, 'normalizePrefix', [$prefix]));
    }

    #[DataProvider('getStripPrefixData')]
    public function testStripPrefix(string $prefix, string $path, string $expectedPath): void
    {
        $prefixFilesystem = new PrefixFilesystem(static::createStub(FilesystemOperator::class), $prefix);

        static::assertSame($expectedPath, $prefixFilesystem->stripPrefix($path));
    }

    public function testReadAndWriteArePrefixed(): void
    {
        $prefixFilesystem = new PrefixFilesystem($this->inner, self::PREFIX);

        $prefixFilesystem->write('test/file.txt', 'Inhalt');

        static::assertTrue($this->inner->fileExists(self::PREFIX . 'test/file.txt'));
        static::assertTrue($prefixFilesystem->has('test/file.txt'));
        static::assertTrue($prefixFilesystem->fileExists('test/file.txt'));
        static::assertTrue($prefixFilesystem->directoryExists('test'));
        static::assertSame('Inhalt', $prefixFilesystem->read('test/file.txt'));
        $stream = $prefixFilesystem->readStream('test/file.txt');
        static::assertSame('Inhalt', stream_get_contents($stream));
        fclose($stream);
        static::assertSame(6, $prefixFilesystem->fileSize('test/file.txt'));
        static::assertSame('text/plain', $prefixFilesystem->mimeType('test/file.txt'));
        static::assertGreaterThan(0, $prefixFilesystem->lastModified('test/file.txt'));
        static::assertSame('public', $prefixFilesystem->visibility('test/file.txt'));

        $prefixFilesystem->copy('test/file.txt', 'test/copy.txt');
        $prefixFilesystem->move('test/copy.txt', 'other/moved.txt');
        static::assertTrue($this->inner->fileExists(self::PREFIX . 'other/moved.txt'));
        static::assertFalse($prefixFilesystem->fileExists('test/copy.txt'));

        $prefixFilesystem->delete('other/moved.txt');
        $prefixFilesystem->deleteDirectory('other');
        static::assertFalse($this->inner->directoryExists(self::PREFIX . 'other'));
        $prefixFilesystem->createDirectory('created');
        static::assertTrue($this->inner->directoryExists(self::PREFIX . 'created'));
    }

    public function testListContentsStripsThePrefix(): void
    {
        $this->inner->write(self::PREFIX . 'my/file.txt', 'Inhalt');
        $this->inner->createDirectory(self::PREFIX . 'testDir');
        $this->inner->write('outside.txt', 'x');
        $prefixFilesystem = new PrefixFilesystem($this->inner, self::PREFIX);

        $paths = [];
        foreach ($prefixFilesystem->listContents('', true) as $item) {
            $paths[$item->path()] = $item->type();
        }
        ksort($paths);

        static::assertSame(['my' => StorageAttributes::TYPE_DIRECTORY, 'my/file.txt' => StorageAttributes::TYPE_FILE, 'testDir' => StorageAttributes::TYPE_DIRECTORY], $paths);
    }

    public function testLegacyMethodsOfFlysystem1ReportDeprecations(): void
    {
        Deprecation::enableTrackingDeprecations();
        $link = BridgeDeprecation::DOCUMENTATION . '#flysystem-put';
        $before = Deprecation::getTriggeredDeprecations()[$link] ?? 0;
        $prefixFilesystem = new PrefixFilesystem($this->inner, self::PREFIX);

        // the bridges are meant for plugins; the guard of the functional tests allows them here on purpose
        CoreBridgeGuard::allow(function () use ($prefixFilesystem): void {
            static::assertTrue($prefixFilesystem->put('legacy.txt', 'alt'));
            static::assertTrue($prefixFilesystem->update('legacy.txt', 'neu'));
            static::assertSame(3, $prefixFilesystem->getSize('legacy.txt'));
            static::assertGreaterThan(0, $prefixFilesystem->getTimestamp('legacy.txt'));
            static::assertSame('text/plain', $prefixFilesystem->getMimetype('legacy.txt'));
            static::assertSame('public', $prefixFilesystem->getVisibility('legacy.txt'));
            $metadata = $prefixFilesystem->getMetadata('legacy.txt');
            static::assertSame(['file', 'legacy.txt', 3], [$metadata['type'], $metadata['path'], $metadata['size'] ?? null]);
            static::assertTrue($prefixFilesystem->rename('legacy.txt', 'renamed.txt'));
            static::assertTrue($prefixFilesystem->createDir('dir'));
            static::assertTrue($prefixFilesystem->deleteDir('dir'));
            static::assertSame('neu', $prefixFilesystem->readAndDelete('renamed.txt'));
            static::assertFalse($this->inner->fileExists(self::PREFIX . 'renamed.txt'));
        });

        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[$link] ?? 0);
    }

    public function testListContentsKeepsArrayKeysOfFlysystem1ForPlugins(): void
    {
        Deprecation::enableTrackingDeprecations();
        $keys = BridgeDeprecation::DOCUMENTATION . '#flysystem-listcontents-keys';
        $count = BridgeDeprecation::DOCUMENTATION . '#flysystem-listcontents-count';
        $beforeKeys = Deprecation::getTriggeredDeprecations()[$keys] ?? 0;
        $beforeCount = Deprecation::getTriggeredDeprecations()[$count] ?? 0;
        $this->inner->write(self::PREFIX . 'export/liste.csv', 'a;b');
        $prefixFilesystem = new PrefixFilesystem($this->inner, self::PREFIX);

        CoreBridgeGuard::allow(static function () use ($prefixFilesystem): void {
            $listing = $prefixFilesystem->listContents('export');
            static::assertCount(1, $listing);
            $entries = $listing->toArray();
            static::assertSame('export/liste.csv', $entries[0]['path']);
            static::assertSame('file', $entries[0]['type']);
            static::assertSame('liste.csv', $entries[0]['basename']);
            static::assertSame('export', $entries[0]['dirname']);
            static::assertSame('liste', $entries[0]['filename']);
            static::assertSame('csv', $entries[0]['extension']);
            static::assertSame(3, $entries[0]['size']);
            static::assertGreaterThan(0, $entries[0]['timestamp']);
            static::assertTrue(isset($entries[0]['basename']));
        });

        static::assertSame($beforeKeys + 6, Deprecation::getTriggeredDeprecations()[$keys] ?? 0);
        static::assertSame($beforeCount + 1, Deprecation::getTriggeredDeprecations()[$count] ?? 0);

        // filter(), sortByPath() and iterating again after count() keep working
        static::assertSame(['export/liste.csv'], array_map(
            static fn (StorageAttributes $item): string => $item->path(),
            $this->inner->listContents(self::PREFIX . 'export')->filter(static fn (StorageAttributes $item): bool => $item->isFile())->sortByPath()->map(
                static fn (StorageAttributes $item): StorageAttributes => $item->withPath('export/' . basename($item->path()))
            )->toArray()
        ));
        CoreBridgeGuard::allow(function (): void {
            $listing = $this->inner->listContents(self::PREFIX . 'export');
            static::assertInstanceOf(LegacyDirectoryListing::class, $listing);
            static::assertCount(1, $listing);
            static::assertSame(1, iterator_count($listing->getIterator()));
        });
    }

    public function testPathTraversalIsNotAllowed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Path traversal is not allowed.');

        $prefixFilesystem = new PrefixFilesystem(static::createStub(FilesystemOperator::class), self::PREFIX);
        $prefixFilesystem->has('../../../foo.bar');
    }

    public function testPathTraversalInTargetIsNotAllowed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Path traversal is not allowed.');

        $prefixFilesystem = new PrefixFilesystem(static::createStub(FilesystemOperator::class), self::PREFIX);
        $prefixFilesystem->move('file.txt', '../../foo.bar');
    }
}
