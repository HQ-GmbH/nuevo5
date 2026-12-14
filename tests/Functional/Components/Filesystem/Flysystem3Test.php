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

namespace Shopware\Tests\Functional\Components\Filesystem;

use Composer\InstalledVersions;
use Doctrine\Deprecations\Deprecation;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToReadFile;
use LogicException;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Filesystem\CompatibleFilesystem;
use Nuevo5\Components\Filesystem\LegacyFlysystemClasses;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Flysystem 3 (Roadmap D5d): filesystems of the core, media service, filesystems of plugins and the bridges for
 * plugins (class names and methods of Flysystem 1).
 */
class Flysystem3Test extends TestCase
{
    use ContainerTrait;

    public function testVersionContainsSecurityFix(): void
    {
        // GHSA-cxf4-7mrp-vvpr affects league/flysystem up to 3.35.2
        static::assertTrue(version_compare((string) InstalledVersions::getVersion('league/flysystem'), '3.36.0.0', '>='));
    }

    public function testFilesystemsOfTheCore(): void
    {
        foreach (['shopware.filesystem.public', 'shopware.filesystem.private'] as $serviceId) {
            $filesystem = $this->getContainer()->get($serviceId);
            // plugins may declare the class of Flysystem itself as type
            static::assertInstanceOf(\League\Flysystem\Filesystem::class, $filesystem, $serviceId);
            static::assertInstanceOf(CompatibleFilesystem::class, $filesystem, $serviceId);
            static::assertInstanceOf(LocalFilesystemAdapter::class, $filesystem->getAdapter());

            $path = 'n5-flysystem3-test/' . bin2hex(random_bytes(4)) . '.txt';
            $filesystem->write($path, 'Inhalt');
            static::assertTrue($filesystem->fileExists($path));
            static::assertSame('Inhalt', $filesystem->read($path));
            static::assertSame('public', $filesystem->visibility($path));
            $filesystem->deleteDirectory('n5-flysystem3-test');
            static::assertFalse($filesystem->has($path));
        }
    }

    public function testErrorsAreReportedAsFlysystemExceptions(): void
    {
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');

        $this->expectException(UnableToReadFile::class);
        $filesystem->read('n5-does-not-exist/' . bin2hex(random_bytes(4)) . '.txt');
    }

    public function testMediaService(): void
    {
        $mediaService = $this->getContainer()->get(MediaServiceInterface::class);
        static::assertInstanceOf(CompatibleFilesystem::class, $mediaService->getFilesystem());

        $path = 'media/unknown/n5-flysystem3-' . bin2hex(random_bytes(4)) . '.txt';
        static::assertTrue($mediaService->write($path, 'alt'));
        static::assertTrue($mediaService->write($path, 'neu'));
        static::assertTrue($mediaService->has($path));
        static::assertSame('neu', $mediaService->read($path));
        static::assertSame(3, $mediaService->getSize($path));
        static::assertContains($mediaService->encode($path), $mediaService->listFiles('media/unknown'));

        $newPath = $path . '.neu';
        static::assertTrue($mediaService->rename($path, $newPath));
        static::assertFalse($mediaService->has($path));
        static::assertTrue($mediaService->delete($newPath));
        static::assertFalse($mediaService->has($newPath));
    }

    /**
     * Flysystem 1 reported an empty path as not existing; Flysystem 3 reports the root directory as existing.
     * Api\Resource\Media::getUniqueFileName() relies on the old behaviour (paths outside media/ encode to '').
     */
    public function testEmptyPathDoesNotExistLikeFlysystem1(): void
    {
        $filesystem = $this->getContainer()->get('shopware.filesystem.public');
        static::assertInstanceOf(CompatibleFilesystem::class, $filesystem);
        static::assertFalse($filesystem->has(''));
        static::assertFalse($filesystem->has('/'));
        static::assertTrue($filesystem->directoryExists(''));

        $mediaService = $this->getContainer()->get(MediaServiceInterface::class);
        $tempPath = sys_get_temp_dir() . '/n5-flysystem3/' . bin2hex(random_bytes(4));
        static::assertFalse($mediaService->has($tempPath));
    }

    public function testFilesystemOfPluginsIsPrefixed(): void
    {
        $filesystem = new \Shopware\Components\Filesystem\PrefixFilesystem($this->getContainer()->get('shopware.filesystem.private'), 'plugins/n5_flysystem3_test');

        $filesystem->write('daten/datei.txt', 'Inhalt');
        $paths = [];
        foreach ($filesystem->listContents('', true) as $item) {
            $paths[] = $item->path();
        }
        sort($paths);
        static::assertSame(['daten', 'daten/datei.txt'], $paths);
        static::assertTrue($this->getContainer()->get('shopware.filesystem.private')->fileExists('plugins/n5_flysystem3_test/daten/datei.txt'));

        $this->getContainer()->get('shopware.filesystem.private')->deleteDirectory('plugins/n5_flysystem3_test');
    }

    public function testClassNamesOfFlysystem1(): void
    {
        LegacyFlysystemClasses::register();
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');

        $interface = 'League\Flysystem\FilesystemInterface';
        static::assertTrue(interface_exists($interface));
        static::assertInstanceOf($interface, $filesystem);
        static::assertSame(FilesystemOperator::class, (new ReflectionClass($interface))->getName());

        try {
            $filesystem->read('n5-does-not-exist/' . bin2hex(random_bytes(4)) . '.txt');
            static::fail('Exception expected');
        } catch (\League\Flysystem\FileNotFoundException $exception) {
            static::assertInstanceOf(UnableToReadFile::class, $exception);
        }
    }

    public function testMethodsOfFlysystem1AreBridgedForPlugins(): void
    {
        Deprecation::enableTrackingDeprecations();
        $link = BridgeDeprecation::DOCUMENTATION . '#flysystem-put';
        $before = Deprecation::getTriggeredDeprecations()[$link] ?? 0;
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');
        static::assertInstanceOf(CompatibleFilesystem::class, $filesystem);
        $path = 'n5-flysystem3-test/legacy.txt';

        CoreBridgeGuard::allow(static function () use ($filesystem, $path): void {
            static::assertTrue($filesystem->put($path, 'alt'));
            static::assertTrue($filesystem->update($path, 'neu'));
            static::assertSame(3, $filesystem->getSize($path));
            static::assertSame('text/plain', $filesystem->getMimetype($path));
            static::assertSame('neu', $filesystem->readAndDelete($path));
            static::assertTrue($filesystem->deleteDir('n5-flysystem3-test'));
        });

        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[$link] ?? 0);
    }

    public function testCoreBridgeGuardDetectsMethodsOfFlysystem1(): void
    {
        $filesystem = $this->getContainer()->get('shopware.filesystem.private');
        static::assertInstanceOf(CompatibleFilesystem::class, $filesystem);
        $line = __LINE__ + 3;

        try {
            $filesystem->getTimestamp('n5-does-not-exist.txt');
            static::fail('LogicException of the guard expected');
        } catch (LogicException $exception) {
            static::assertStringContainsString(__FILE__ . ':' . $line, $exception->getMessage());
        }
        static::assertSame([__FILE__ . ':' . $line => 1], CoreBridgeGuard::takeViolations(__FILE__));
    }
}
