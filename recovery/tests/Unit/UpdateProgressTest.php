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
use Shopware\Components\Migrations\AbstractMigration;
use Shopware\Components\Migrations\Manager;
use Shopware\Recovery\Update\UpdateLeftovers;
use Shopware\Recovery\Update\UpdateProgress;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Old files are only deleted and the shop only opens after the files, the migrations and the texts.
 */
class UpdateProgressTest extends TestCase
{
    private const DONE = ['DB_DONE' => true];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5_progress_' . bin2hex(random_bytes(6));
        (new Filesystem())->dumpFile($this->directory . '/files/engine/new.php', '');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testNamesTheFirstOpenStep(): void
    {
        static::assertSame(UpdateProgress::FILES, $this->progress(true, true)->openStep(self::DONE));
        unlink($this->directory . '/files/engine/new.php');
        static::assertSame(UpdateProgress::MIGRATIONS, $this->progress(true, true)->openStep(self::DONE));
        static::assertSame(UpdateProgress::SNIPPETS, $this->progress(true, false)->openStep([]));
        static::assertNull($this->progress(true, false)->openStep(self::DONE), 'also an update without new migrations');
    }

    public function testAManualUpdateHasNoFilesToReplace(): void
    {
        static::assertSame(UpdateProgress::MIGRATIONS, $this->progress(false, true)->openStep(self::DONE));
        static::assertNull($this->progress(false, false)->openStep(self::DONE));
    }

    public function testThePackageMayHaveNoMigrations(): void
    {
        static::assertNull($this->progress(false, true, $this->directory . '/missing')->openStep(self::DONE));
    }

    public function testTheTextsOnlyCountAfterTheOtherSteps(): void
    {
        static::assertSame(['language' => 'de'], $this->progress(false, true)->withSnippets(['language' => 'de']));
        static::assertEquals(['language' => 'de'] + self::DONE, $this->progress(false, false)->withSnippets(['language' => 'de']));
    }

    private function progress(bool $hasPackage, bool $hasMigrations, ?string $migrationPath = null): UpdateProgress
    {
        $migrations = static::createStub(Manager::class);
        $migrations->method('getMigrationPath')->willReturn($migrationPath ?? $this->directory);
        $migrations->method('getCurrentVersion')->willReturn(7);
        $migrations->method('getNextMigrationForVersion')->willReturn($hasMigrations ? static::createStub(AbstractMigration::class) : null);
        $package = new UpdateLeftovers($this->directory, $this->directory . '/files', $this->directory . '/update-assets', $this->directory . '/update.json', $this->directory . '/var');

        return new UpdateProgress($hasPackage ? $package : null, $migrations);
    }
}
