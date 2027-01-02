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

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\UpdateLeftovers;
use Symfony\Component\Filesystem\Filesystem;

/**
 * After a finished update the files of the package go, after a broken off one they stay.
 */
class UpdateLeftoversTest extends TestCase
{
    private string $root;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/nuevo5_leftovers_' . bin2hex(random_bytes(6));
        $this->filesystem->mkdir($this->root . '/files/update/files/engine/Shopware');
        $this->filesystem->dumpFile($this->root . '/files/update/.htaccess', 'deny');
        $this->filesystem->dumpFile($this->root . '/files/update/update-assets/migrations/1.php', '');
        $this->filesystem->dumpFile($this->root . '/files/other.txt', 'of the shop');
        $this->filesystem->dumpFile($this->root . '/var/updates/.htaccess', 'deny');
        $this->filesystem->dumpFile($this->root . '/var/updates/' . str_repeat('a', 64) . '.zip', 'package');
        $this->filesystem->dumpFile($this->root . '/var/updates/unpacked.json', '{}');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->root);
    }

    public function testDeletesEverythingAfterAFinishedUpdate(): void
    {
        static::assertTrue($this->leftovers()->delete());
        static::assertDirectoryDoesNotExist($this->root . '/files/update');
        static::assertSame([], glob($this->root . '/var/updates/*'));
        static::assertFileExists($this->root . '/var/updates/.htaccess');
        static::assertFileExists($this->root . '/files/other.txt');
        static::assertTrue($this->leftovers()->delete(), 'nothing left');
    }

    public function testKeepsWhatAnUnfinishedUpdateNeeds(): void
    {
        $this->filesystem->dumpFile($this->root . '/files/update/files/engine/Shopware/Kernel.php', 'new');
        static::assertFalse($this->leftovers()->delete());
        $this->filesystem->remove($this->root . '/files/update/files/engine/Shopware/Kernel.php');

        $this->filesystem->dumpFile($this->root . '/files/update/update.json', '{}');
        static::assertFalse($this->leftovers()->delete());
        static::assertFileExists($this->root . '/files/update/update-assets/migrations/1.php');
        static::assertFileExists($this->root . '/var/updates/' . str_repeat('a', 64) . '.zip');
    }

    public function testKeepsWhatCannotBeRead(): void
    {
        if (\function_exists('posix_geteuid') && posix_geteuid() === 0) {
            static::markTestSkipped('root can read everything.');
        }
        $closed = $this->root . '/files/update/files/engine';
        chmod($closed, 0);
        try {
            static::assertFalse($this->leftovers()->delete());
            static::assertTrue($this->leftovers()->hasOpenFiles());
        } finally {
            chmod($closed, 0755);
        }
        static::assertDirectoryExists($closed . '/Shopware');
        static::assertFileExists($this->root . '/files/update/update-assets/migrations/1.php');
    }

    public function testKeepsForeignFilesAndTargetsOfLinks(): void
    {
        $this->filesystem->dumpFile($this->root . '/files/update/notes.txt', 'of the operator');
        $this->filesystem->remove($this->root . '/var/updates/unpacked.json');
        $this->filesystem->symlink($this->root . '/files/other.txt', $this->root . '/files/update/update-assets/link');
        static::assertTrue($this->leftovers()->delete());
        static::assertFileExists($this->root . '/files/update/notes.txt');
        static::assertFileExists($this->root . '/files/other.txt');
        static::assertFileExists($this->root . '/var/updates/' . str_repeat('a', 64) . '.zip', 'not from the backend');
    }

    private function leftovers(): UpdateLeftovers
    {
        $directory = $this->root . '/files/update';

        return new UpdateLeftovers($directory, $directory . '/files', $directory . '/update-assets', $directory . '/update.json', $this->root . '/var/updates');
    }
}
