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

use Gaufrette\Adapter\Local;
use Gaufrette\Filesystem as Files;
use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\Cleanup;
use Shopware\Recovery\Update\PathBuilder;
use Shopware\Recovery\Update\Steps\FinishResult;
use Shopware\Recovery\Update\Steps\UnpackStep;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Replacing the files of the shop. The backup of the replaced files must never stop an update.
 */
class UnpackStepTest extends TestCase
{
    private string $root;

    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->root = sys_get_temp_dir() . '/nuevo5_unpack_' . bin2hex(random_bytes(6));
        $this->filesystem->dumpFile($this->root . '/shopware.php', 'one');
        $this->filesystem->dumpFile($this->root . '/engine/Old.php', 'one');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->root);
    }

    public function testReplacesFilesAndKeepsTheOldOnes(): void
    {
        $this->update(['shopware.php' => 'two', 'engine/New.php' => 'two']);
        static::assertStringEqualsFile($this->root . '/shopware.php', 'two');
        static::assertStringEqualsFile($this->root . '/engine/New.php', 'two');
        static::assertStringEqualsFile($this->root . '/engine/Old.php', 'one');
        static::assertStringEqualsFile($this->root . '/files/backup/auto_update/shopware.php', 'one');
    }

    /**
     * Also an update that goes on after a break starts again at zero.
     */
    public function testTheNextUpdateKeepsTheBackupOfTheLastOne(): void
    {
        $this->update(['shopware.php' => 'two']);
        $this->update(['shopware.php' => 'three']);
        $this->update(['engine/Old.php' => 'four']);
        static::assertStringEqualsFile($this->root . '/shopware.php', 'three');
        static::assertStringEqualsFile($this->root . '/files/backup/auto_update/engine/Old.php', 'one');
        $kept = array_map(static fn (string $file): string => (string) file_get_contents($file), glob($this->root . '/files/backup/auto_update_*/shopware.php') ?: []);
        sort($kept);
        static::assertSame(['one', 'two'], $kept);

        // Once the update is finished, all of them go, and nothing else
        $this->filesystem->mkdir($this->root . '/var/cache');
        $this->filesystem->dumpFile($this->root . '/files/backup/mine/dump.sql', 'backup of the operator');
        (new Cleanup($this->root, $this->root . '/files/backup/auto_update'))->cleanup(false);
        static::assertSame([$this->root . '/files/backup/mine'], glob($this->root . '/files/backup/*'));
        static::assertFileExists($this->root . '/files/backup/mine/dump.sql');
    }

    /**
     * @param array<string, string> $files
     */
    private function update(array $files): void
    {
        $source = $this->root . '/files/update/files';
        foreach ($files as $name => $content) {
            $this->filesystem->dumpFile($source . '/' . $name, $content);
        }
        $shop = new Files(new Local($this->root));
        $result = (new UnpackStep($shop, $shop, new PathBuilder($this->root, $source, $this->root . '/files/backup/auto_update')))->run(0, 0);
        static::assertInstanceOf(FinishResult::class, $result);
    }
}
