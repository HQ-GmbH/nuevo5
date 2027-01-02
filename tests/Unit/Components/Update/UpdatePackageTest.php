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

namespace Shopware\Tests\Unit\Components\Update;

use GuzzleHttp\Psr7\Response;
use Nuevo5\Components\Update\PackageContents;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Download, check, unpacking and start of the updater, in a shop of its own in a temporary directory.
 */
class UpdatePackageTest extends TestCase
{
    private UpdateWorld $world;

    protected function setUp(): void
    {
        $this->world = new UpdateWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testDownloadsUnpacksAndHandsOverToTheUpdater(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files(more: ['engine/Neu/Datei.php' => 'neu']));
        $package = $this->world->package();
        static::assertSame([0, false], [$package->size($manifest), $package->isDownloaded($manifest)]);
        static::assertSame($manifest->size, $package->download($manifest, 5));
        static::assertTrue($package->isDownloaded($manifest));
        // A second call asks nobody
        $requests = \count($this->world->requests);
        $package->download($manifest, 5);
        static::assertCount($requests, $this->world->requests);

        static::assertSame(UpdateException::NOT_UNPACKED, $this->reason(fn () => $package->start($manifest, 'de_DE', 'admin')));
        static::assertSame(['done' => 8, 'total' => 8, 'complete' => true], $package->unpack($manifest, 5));
        static::assertSame(['done' => 8, 'total' => 8, 'complete' => true], $package->unpack($manifest, 5));
        static::assertStringEqualsFile($this->world->root . '/files/update/files/engine/Neu/Datei.php', 'neu');
        static::assertStringEqualsFile($this->world->root . '/files/update/update-assets/version', '1.2.0');
        static::assertDirectoryDoesNotExist($this->world->root . '/files/update/files/update-assets');
        static::assertStringContainsString('denied', (string) file_get_contents($this->world->root . '/files/update/.htaccess'));
        static::assertStringContainsString('denied', (string) file_get_contents($this->world->root . '/var/updates/.htaccess'));
        // Nothing of the shop has changed until here
        static::assertStringEqualsFile($this->world->root . '/recovery/update/index.php', 'old');
        static::assertFileDoesNotExist($this->world->root . '/shopware.php');
        static::assertFalse($package->isRunning());

        $code = $package->start($manifest, 'de_DE', 'admin/software-updates');
        static::assertStringEqualsFile($this->world->root . '/recovery/update/index.php', 'new');
        $stored = (string) file_get_contents($this->world->root . '/files/update/update.json');
        static::assertStringNotContainsString($code, $stored);
        static::assertSame(['locale' => 'de_DE', 'version' => '1.2.0', 'returnPath' => 'admin/software-updates', 'accessHash' => hash('sha256', $code)], json_decode($stored, true));

        static::assertTrue($package->isRunning());
        foreach ([fn () => $package->start($manifest, 'de_DE', 'admin'), fn () => $package->unpack($manifest, 5), fn () => $package->remove()] as $call) {
            static::assertSame(UpdateException::RUNNING, $this->reason($call));
        }
    }

    public function testADownloadGoesOnWhereItStopped(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $file = $this->world->root . '/var/updates/' . $manifest->sha256 . '.zip.part';
        mkdir(\dirname($file), 0750, true);
        file_put_contents($file, substr($this->world->server[UpdateWorld::path('nuevo5-1.2.0.zip')], 0, 100));
        file_put_contents(\dirname($file) . '/' . str_repeat('a', 64) . '.zip', 'package of an older update');
        $package = $this->world->package();
        static::assertSame(100, $package->size($manifest));
        static::assertSame($manifest->size, $package->download($manifest, 5));
        static::assertSame(sprintf('bytes=100-%d', $manifest->size - 1), $this->world->requests[0]->getHeaderLine('Range'));
        static::assertFileDoesNotExist(\dirname($file) . '/' . str_repeat('a', 64) . '.zip');
    }

    /**
     * Slow connections must not keep a request open for longer than a step.
     */
    public function testAStepOfTheDownloadStopsWhenItsTimeIsOver(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files(more: ['media.bin' => random_bytes(600000)]), ['unpackedSize' => 1000000]);
        $package = $this->world->package();
        $first = $package->download($manifest, 0);
        static::assertGreaterThan(0, $first);
        static::assertLessThan($manifest->size, $first);
        static::assertFalse($package->isDownloaded($manifest));
        static::assertSame($manifest->size, $package->download($manifest, 5));

        // Without ranges the next step would start again, so the file comes in one go
        $package->remove();
        $this->world->supportsRanges = false;
        static::assertSame($manifest->size, $package->download($manifest, 0));
    }

    /**
     * Some shops have deleted the installer; the package brings it back.
     */
    public function testTheInstallerComesBackLocked(): void
    {
        $lock = $this->world->root . '/recovery/install/data/install.lock';
        $manifest = $this->world->publish(UpdateWorld::files(more: ['recovery/install/index.php' => 'installer']));
        $package = $this->world->package();
        $package->download($manifest, 5);
        $package->unpack($manifest, 5);
        static::assertFileDoesNotExist($lock);
        $package->start($manifest, 'de_DE', 'admin');
        static::assertFileExists($this->world->root . '/recovery/install/index.php');
        static::assertFileExists($lock);
    }

    /**
     * Some servers ignore the range and send the whole file.
     */
    public function testAServerWithoutRangesStartsAgain(): void
    {
        $this->world->supportsRanges = false;
        $manifest = $this->world->publish(UpdateWorld::files());
        $file = $this->world->root . '/var/updates/' . $manifest->sha256 . '.zip.part';
        mkdir(\dirname($file), 0750, true);
        file_put_contents($file, 'begin');
        static::assertSame($manifest->size, $this->world->package()->download($manifest, 5));
    }

    public function testRequestsSayNothingAboutTheShop(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $source = $this->world->source();
        $source->description($source->releases()[0]);
        $this->world->package()->download($manifest, 5);
        static::assertSame(['https://api.github.com/repos/HQ-GmbH/nuevo5/releases?per_page=100&page=1', 'https://github.com' . UpdateWorld::path(), 'https://github.com' . UpdateWorld::path('nuevo5-1.2.0.zip')], array_map(static fn ($request): string => (string) $request->getUri(), $this->world->requests));
        foreach ($this->world->requests as $request) {
            static::assertSame('nuevo5', $request->getHeaderLine('User-Agent'));
            static::assertFalse($request->hasHeader('Referer') || $request->hasHeader('Cookie'));
        }
        static::assertSame(['https'], $this->world->options['allow_redirects']['protocols']);
        static::assertNotFalse($this->world->options['verify']);
    }

    /**
     * A swapped package never gets opened.
     */
    public function testDeletesAPackageThatIsNotTheDescribedOne(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $package = $this->world->package();
        $right = $this->world->server[UpdateWorld::path('nuevo5-1.2.0.zip')];
        foreach (['same size' => str_repeat('x', $manifest->size), 'longer' => $right . 'x'] as $name => $content) {
            $this->world->server[UpdateWorld::path('nuevo5-1.2.0.zip')] = $content;
            $this->world->supportsRanges = $name === 'same size';
            static::assertSame(UpdateException::PACKAGE, $this->reason(fn () => $package->download($manifest, 5)), $name);
            static::assertSame(0, $package->size($manifest), $name);
        }

        // Swapped on the disk after the download
        $this->world->server[UpdateWorld::path('nuevo5-1.2.0.zip')] = $right;
        $package->download($manifest, 5);
        file_put_contents($this->world->root . '/var/updates/' . $manifest->sha256 . '.zip', str_repeat('x', $manifest->size));
        static::assertSame(UpdateException::PACKAGE, $this->reason(fn () => $package->unpack($manifest, 5)));
        static::assertFalse($package->isDownloaded($manifest));
    }

    public function testAMissingPackageAndServerErrorsAreNoPackage(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $this->world->server = [];
        static::assertSame(UpdateException::UNREACHABLE, $this->reason(fn () => $this->world->package()->download($manifest, 5)));
        static::assertSame(UpdateException::UNREACHABLE, $this->reason(fn () => $this->world->source()->description($this->world->source()->releases()[0])));
        static::assertSame(UpdateException::NOT_DOWNLOADED, $this->reason(fn () => $this->world->package()->unpack($manifest, 5)));
    }

    public function testUnpackingGoesOnAfterABreak(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $package = $this->world->package();
        $package->download($manifest, 5);
        // No time at all: nothing is unpacked, but everything is prepared
        static::assertSame(['done' => 0, 'total' => 7, 'complete' => false], $package->unpack($manifest, 0));
        $progress = $this->world->root . '/var/updates/unpacked.json';
        file_put_contents($progress, json_encode(['sha256' => $manifest->sha256, 'done' => 2, 'total' => 7, 'complete' => false]));
        static::assertTrue($package->unpack($manifest, 5)['complete']);
        // The first two were already there according to the progress, only "vendor" and "engine" are new
        static::assertCount(2, glob($this->world->root . '/files/update/files/*') ?: []);

        $package->remove();
        static::assertFileDoesNotExist($progress);
        static::assertDirectoryDoesNotExist($this->world->root . '/files/update/files');
        static::assertFalse($package->isDownloaded($manifest));
    }

    /**
     * Files of an update by hand are not touched.
     */
    public function testRemoveLeavesWhatItHasNotUnpacked(): void
    {
        mkdir($this->world->root . '/files/update/files', 0777, true);
        file_put_contents($this->world->root . '/files/update/files/a.php', 'by hand');
        $this->world->package()->remove();
        static::assertFileExists($this->world->root . '/files/update/files/a.php');
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('unsafeProvider')]
    public function testRefusesPackagesThatAreNotSafe(array $files): void
    {
        $manifest = $this->world->publish($files);
        static::assertSame(UpdateException::PACKAGE, $this->reason(fn () => $this->world->package()->download($manifest, 5)));
        static::assertFalse($this->world->package()->isDownloaded($manifest));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function unsafeProvider(): iterable
    {
        yield 'outside of the shop' => [UpdateWorld::files(more: ['../evil.php' => ''])];
        yield 'absolute path' => [UpdateWorld::files(more: ['/etc/evil' => ''])];
        yield 'backslash' => [UpdateWorld::files(more: ['engine\\..\\..\\evil.php' => ''])];
        yield 'settings of the shop' => [UpdateWorld::files(more: ['config.php' => ''])];
        yield 'files of the updater' => [UpdateWorld::files(more: ['files/update/update.json' => '{}'])];
        yield 'plugin of the operator' => [UpdateWorld::files(more: ['custom/plugins/Foo/Foo.php' => ''])];
        yield 'old kind of plugin' => [UpdateWorld::files(more: ['engine/Shopware/Plugins/Local/Core/Foo/Bootstrap.php' => ''])];
        yield 'list deletes the shop' => [UpdateWorld::files(more: ['update-assets/cleanup.txt' => "../\n"])];
        yield 'list deletes media' => [UpdateWorld::files(more: ['update-assets/cleanup.txt' => "media/image\n"])];
        yield 'list deletes plugins' => [UpdateWorld::files(more: ['update-assets/cleanup.txt' => "custom/plugins\n"])];
        yield 'other version inside' => [['engine/Nuevo5/Components/Update/Nuevo5Version.php' => "const VERSION = '1.1.0';"] + UpdateWorld::files()];
        yield 'without migrations' => [array_diff_key(UpdateWorld::files(), ['update-assets/migrations/9001-test.php' => 0])];
        yield 'without updater' => [array_diff_key(UpdateWorld::files(), ['recovery/update/index.php' => 0])];
    }

    /**
     * Files of the release that only look similar are allowed.
     */
    public function testAllowsPlaceholdersAndPluginsOfTheProject(): void
    {
        $files = UpdateWorld::files(more: ['custom/plugins/.gitkeep' => '', 'engine/Shopware/Plugins/Local/Core/.gitkeep' => '', 'custom/project/HQGmbHEnterpriseSearch/plugin.xml' => '', 'config.php.dist' => '']);
        $file = $this->world->root . '/package.zip';
        file_put_contents($file, $this->world->zip($files));
        static::assertCount(\count($files), PackageContents::check($file, '1.2.0', 50, UpdateManifest::MAX_UNPACKED_BYTES));
        static::assertSame(UpdateException::PACKAGE, $this->reason(static fn () => PackageContents::check($file, '1.2.0', 3, UpdateManifest::MAX_UNPACKED_BYTES)));
        static::assertSame(UpdateException::PACKAGE, $this->reason(static fn () => PackageContents::check($file, '1.2.0', 50, 10)));
    }

    /**
     * GitHub sends the files from another server; no other redirect is followed.
     */
    public function testOnlyFollowsRedirectsToGitHub(): void
    {
        $manifest = $this->world->publish(UpdateWorld::files());
        $path = UpdateWorld::path('nuevo5-1.2.0.zip');
        $this->world->server['/production-asset/1'] = $this->world->server[$path];
        foreach ([
            'https://release-assets.githubusercontent.com/production-asset/1?token=x' => null,
            'https://github.com/production-asset/1' => null,
            'http://release-assets.githubusercontent.com/production-asset/1' => UpdateException::UNREACHABLE,
            'https://example.com/production-asset/1' => UpdateException::UNREACHABLE,
            'https://githubusercontent.com.example.com/production-asset/1' => UpdateException::UNREACHABLE,
            'https://release-assets.githubusercontent.com:8443/production-asset/1' => UpdateException::UNREACHABLE,
            'https://raw.githack.com/production-asset/1' => UpdateException::UNREACHABLE,
        ] as $address => $reason) {
            $this->world->requests = [];
            $this->world->answers[$path] = new Response(302, ['Location' => $address]);
            $package = $this->world->package();
            static::assertSame($reason, $this->reason(fn () => $package->download($manifest, 5)), $address);
            static::assertSame($reason === null, $package->isDownloaded($manifest), $address);
            static::assertCount($reason === null ? 2 : 1, $this->world->requests, $address);
            $package->remove();
        }
    }

    #[DataProvider('repositoryProvider')]
    public function testOnlyAcceptsTheNameOfARepository(mixed $repository, ?string $expected): void
    {
        static::assertSame($expected, $this->world->source(true, $repository)->repository());
    }

    /**
     * @return iterable<array{mixed, string|null}>
     */
    public static function repositoryProvider(): iterable
    {
        yield [false, null];
        yield [5, null];
        yield [null, 'HQ-GmbH/nuevo5'];
        yield ['my-company/nuevo5.fork', 'my-company/nuevo5.fork'];
        yield ['', null];
        yield ['nuevo5', null];
        yield ['https://github.com/HQ-GmbH/nuevo5', null];
        yield ['HQ-GmbH/..', null];
        yield ['HQ-GmbH/nuevo5?x=1', null];
        yield ["HQ-GmbH/nuevo5\n", null];
    }

    /**
     * @param callable(): mixed $call
     */
    private function reason(callable $call): ?string
    {
        try {
            $call();
        } catch (UpdateException $exception) {
            return $exception->reason;
        }

        return null;
    }
}
