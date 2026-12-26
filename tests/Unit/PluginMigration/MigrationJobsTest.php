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

use DateTimeImmutable;
use FilesystemIterator;
use Nuevo5\PluginMigration\Job\MigrationJob;
use Nuevo5\PluginMigration\Job\MigrationJobException;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * Uploads of the plugin migration in the backend (step M1c): consent, changes, adapted copy as ZIP, owner, expiry.
 */
class MigrationJobsTest extends TestCase
{
    private string $directory;

    private MigrationJobs $jobs;

    protected function setUp(): void
    {
        $this->directory = FixturePlugin::createTemporaryDirectory();
        $this->jobs = new MigrationJobs($this->directory . '/jobs');
    }

    protected function tearDown(): void
    {
        FixturePlugin::remove($this->directory);
    }

    public function testOpenSourcePluginNeedsNoConsent(): void
    {
        $job = $this->jobs->create($this->zipFixture('N5FixtureClean'), 7);

        static::assertFalse($job->consentRequired);
        static::assertTrue($job->mayAdapt());
        static::assertSame('N5FixtureClean', $job->report['plugin']['name']);
        static::assertSame([], $this->jobs->changes($job));

        $applied = $this->jobs->apply($job);
        static::assertSame(0, $applied->changedFiles);
        static::assertNotNull($applied->reportAfter);
        $entries = self::entries($this->jobs->archive($applied));
        static::assertContains('N5FixtureClean/plugin.xml', $entries);
        static::assertContains('N5FixtureClean/N5FixtureClean.php', $entries);
        static::assertSame('N5FixtureClean-nuevo5.zip', MigrationJobs::downloadName($applied));
    }

    public function testPluginWithoutOpenSourceLicenceNeedsConsent(): void
    {
        $job = $this->jobs->create($this->zipFixture('N5FixtureLegacy'), 7);
        static::assertTrue($job->consentRequired);
        static::assertFalse($job->mayAdapt());
        static::assertStringContainsString('Zustimmung', $job->consentRequest);

        foreach (['changes', 'apply'] as $method) {
            try {
                $this->jobs->{$method}($job);
                static::fail($method . ' must need the consent');
            } catch (MigrationJobException $exception) {
                static::assertSame(MigrationJobException::CONSENT_MISSING, $exception->reason);
            }
        }
        try {
            $this->jobs->archive($job);
            static::fail('no archive before apply');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::NOT_APPLIED, $exception->reason);
        }

        $job = $this->jobs->giveConsent($job);
        static::assertTrue($job->mayAdapt());
        $patches = $this->jobs->changes($job);
        static::assertNotSame([], $patches);

        $applied = $this->jobs->apply($job);
        static::assertSame(\count($patches), $applied->changedFiles);
        $reloaded = $this->jobs->find($job->id, 7);
        static::assertNotNull($reloaded);
        static::assertNotNull($reloaded->appliedAt);
        static::assertNotNull($reloaded->consentGivenAt);
        static::assertSame($applied->reportAfter, $reloaded->reportAfter);

        $zip = new ZipArchive();
        static::assertTrue($zip->open($this->jobs->archive($reloaded)));
        static::assertSame($patches[0]->after, $zip->getFromName('N5FixtureLegacy/' . $patches[0]->file));
        $zip->close();

        // A second run replaces the copy
        $again = $this->jobs->apply($reloaded);
        static::assertSame($applied->changedFiles, $again->changedFiles);
    }

    public function testNamespaceFolderOfLegacyPluginsIsKept(): void
    {
        $job = $this->jobs->create($this->zipFixture('N5FixtureClean', 'Frontend/'), 7);
        $entries = self::entries($this->jobs->archive($this->jobs->apply($job)));
        static::assertContains('Frontend/N5FixtureClean/plugin.xml', $entries);
    }

    public function testAdaptedPluginAndInstallationAreRecorded(): void
    {
        $job = $this->jobs->create($this->zipFixture('N5FixtureClean', 'Frontend/'), 7);
        try {
            $this->jobs->adaptedPlugin($job);
            static::fail('expected not_applied');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::NOT_APPLIED, $exception->reason);
        }

        $job = $this->jobs->apply($job);
        $plugin = $this->jobs->adaptedPlugin($job);
        static::assertSame('N5FixtureClean', $plugin['name']);
        static::assertSame('Frontend', $plugin['namespace']);
        static::assertSame('plugin.xml', $plugin['format']);
        static::assertFileExists($plugin['directory'] . '/plugin.xml');

        $now = new DateTimeImmutable('2026-12-17 10:00:00');
        $this->jobs->markInstalled($job, 'N5FixtureClean', 'custom/plugins/N5FixtureClean', $now);
        $job = $this->jobs->find($job->id, 7, $now);
        static::assertInstanceOf(MigrationJob::class, $job);
        static::assertSame('custom/plugins/N5FixtureClean', $job->installedTo);
        static::assertSame('N5FixtureClean', $job->installedName);
        static::assertNull($job->activatedAt);
        $job = $this->jobs->markActivated($job, $now);
        static::assertEquals($now, $this->jobs->find($job->id, 7, $now)?->activatedAt);

        // A copy in the shop is not replaced by a new apply
        try {
            $this->jobs->apply($job);
            static::fail('expected already_installed');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::ALREADY_INSTALLED, $exception->reason);
        }
    }

    public function testUploadsBelongToOneUserAndExpire(): void
    {
        $now = new DateTimeImmutable('2026-12-17 10:00:00');
        $job = $this->jobs->create($this->zipFixture('N5FixtureClean'), 7, $now);

        static::assertNotNull($this->jobs->find($job->id, 7, $now));
        static::assertNull($this->jobs->find($job->id, 8, $now));
        static::assertNull($this->jobs->find('../' . $job->id, 7, $now));
        static::assertNull($this->jobs->find('20261217-100000-0123456789abcdef', 7, $now));
        static::assertCount(1, $this->jobs->list(7, $now));
        static::assertCount(0, $this->jobs->list(8, $now));

        $later = $now->modify('+1 day');
        static::assertNull($this->jobs->find($job->id, 7, $later));
        $this->jobs->removeExpired($later);
        static::assertDirectoryDoesNotExist($this->directory . '/jobs/' . $job->id);
    }

    public function testDeleteRemovesTheWorkDirectory(): void
    {
        $job = $this->jobs->create($this->zipFixture('N5FixtureClean'), 7);
        $this->jobs->delete($job);
        static::assertDirectoryDoesNotExist($this->directory . '/jobs/' . $job->id);
        static::assertNull($this->jobs->find($job->id, 7));
    }

    public function testUnsafeArchiveLeavesNothingBehind(): void
    {
        $file = $this->directory . '/unsafe.zip';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        $zip->addFromString('../evil/plugin.xml', '<plugin/>');
        $zip->close();

        try {
            $this->jobs->create($file, 7);
            static::fail('unsafe archive accepted');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::INVALID_ARCHIVE, $exception->reason);
        }
        static::assertSame([], $this->jobs->list(7));
        static::assertSame(['.htaccess'], array_values(array_diff(scandir($this->directory . '/jobs') ?: [], ['.', '..'])));
    }

    public function testNumberOfUploadsPerUserIsLimited(): void
    {
        $zip = $this->zipFixture('N5FixtureClean');
        for ($i = 0; $i < MigrationJobs::MAX_JOBS_PER_USER; ++$i) {
            $this->jobs->create($zip, 7);
        }
        try {
            $this->jobs->create($zip, 7);
            static::fail('limit not applied');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::TOO_MANY_JOBS, $exception->reason);
        }
        $this->jobs->create($zip, 8);
        static::assertCount(1, $this->jobs->list(8), 'the limit counts per user');
    }

    /**
     * A copy that could not be written completely (full disk, missing rights) is neither offered nor kept.
     */
    public function testHalfWrittenCopyIsNotOffered(): void
    {
        $job = $this->jobs->apply($this->jobs->create($this->zipFixture('N5FixtureClean'), 7));
        $directory = $this->directory . '/jobs/' . $job->id;
        $source = (glob($directory . '/source/*', \GLOB_ONLYDIR) ?: [$directory . '/source'])[0];
        $source = is_file($source . '/plugin.xml') ? $source : $directory . '/source';
        // The scanner does not read other files of libraries
        mkdir($source . '/vendor');
        file_put_contents($source . '/vendor/notes.txt', 'text');
        chmod($source . '/vendor/notes.txt', 0);
        if (is_readable($source . '/vendor/notes.txt')) {
            static::markTestSkipped('needs a user without access to all files');
        }

        try {
            $this->jobs->apply($job);
            static::fail('file that cannot be copied was left out');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::NOT_WRITABLE, $exception->reason);
        }
        static::assertDirectoryDoesNotExist($directory . '/adapted');
        $again = $this->jobs->find($job->id, 7);
        static::assertNotNull($again);
        static::assertNull($again->appliedAt);

        chmod($source . '/vendor/notes.txt', 0600);
        static::assertNotNull($this->jobs->apply($again)->appliedAt, 'works again once the reason is gone');
    }

    public function testDirectoryThatIsNotWritableIsNamed(): void
    {
        mkdir($this->directory . '/closed', 0500);
        if (is_writable($this->directory . '/closed')) {
            static::markTestSkipped('needs a user without access to all files');
        }
        try {
            (new MigrationJobs($this->directory . '/closed/jobs'))->create($this->zipFixture('N5FixtureClean'), 7);
            static::fail('directory that is not writable accepted');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::NOT_WRITABLE, $exception->reason);
        }
    }

    private function zipFixture(string $name, string $prefix = ''): string
    {
        $source = FixturePlugin::materialize($name);
        $file = $this->directory . '/' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isFile()) {
                $zip->addFile($entry->getPathname(), $prefix . substr($entry->getPathname(), \strlen($source) + 1));
            }
        }
        $zip->close();
        FixturePlugin::remove($source);

        return $file;
    }

    /**
     * @return list<string>
     */
    private static function entries(string $file): array
    {
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file));
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $entries[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();

        return $entries;
    }
}
