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

use Closure;
use DateTimeImmutable;
use FilesystemIterator;
use Nuevo5\PluginMigration\Job\MigrationJob;
use Nuevo5\PluginMigration\Job\MigrationJobException;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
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
     * Large plugins are checked and adapted by the background worker, which can end at any place.
     */
    public function testWorkThatEndsEarlyLeavesNothingHalf(): void
    {
        $stop = new RuntimeException('stop');
        $stopAt = static fn (float $limit): Closure => static function (float $share) use ($limit, $stop): void {
            if ($share >= $limit) {
                throw $stop;
            }
        };
        $ends = static function (callable $work) use ($stop): void {
            try {
                $work();
                static::fail('expected to end early');
            } catch (RuntimeException $exception) {
                static::assertSame($stop, $exception);
            }
        };

        $id = $this->jobs->prepare($this->zipFixture('N5FixtureLegacy'), 7);
        static::assertSame([null, []], [$this->jobs->find($id, 7), $this->jobs->list(7)], 'not an upload before its check');
        $ends(fn () => $this->jobs->check($id, $stopAt(0.6)));
        static::assertNull($this->jobs->find($id, 7));
        $job = $this->withProgress(fn (Closure $progress): MigrationJob => $this->jobs->check($id, $progress));
        static::assertSame(['report.json', 'source'], array_values(array_intersect($this->files($id), ['prepared.json', 'report.json', 'source', 'work'])));

        $job = $this->jobs->giveConsent($job);
        $ends(fn () => $this->jobs->apply($job, null, $stopAt(0.4)));
        static::assertNull($this->jobs->find($id, 7)?->appliedAt);
        static::assertSame([], array_intersect($this->files($id), ['work', 'adapted', 'adapted.zip', 'report-after.json']));

        $job = $this->withProgress(fn (Closure $progress): MigrationJob => $this->jobs->apply($job, null, $progress));
        $archive = md5_file($this->jobs->archive($job));
        foreach ([0, 0.3, 0.6] as $limit) {
            $ends(fn () => $this->jobs->apply($job, null, $stopAt($limit)));
            $kept = $this->jobs->find($id, 7);
            static::assertNotNull($kept);
            static::assertEquals($job->appliedAt?->getTimestamp(), $kept->appliedAt?->getTimestamp());
            static::assertSame($archive, md5_file($this->jobs->archive($kept)), 'the copy before stays');
            static::assertNotContains('work', $this->files($id));
        }
        $this->jobs->discard($id);
        static::assertNull($this->jobs->find($id, 7));
        try {
            $this->jobs->check($id);
            static::fail('expected expired');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::EXPIRED, $exception->reason);
        }
    }

    public function testUploadsWaitingForTheirCheckCountAndExpire(): void
    {
        $now = new DateTimeImmutable();
        $zip = $this->zipFixture('N5FixtureClean');
        $ids = [];
        for ($i = 0; $i < MigrationJobs::MAX_JOBS_PER_USER; ++$i) {
            $ids[] = $this->jobs->prepare($zip, 7, $now);
        }
        try {
            $this->jobs->prepare($zip, 7, $now);
            static::fail('limit not applied');
        } catch (MigrationJobException $exception) {
            static::assertSame(MigrationJobException::TOO_MANY_JOBS, $exception->reason);
        }
        // The worker may take longer than the hour after which the rest of an aborted request is removed
        touch($this->directory . '/jobs/' . $ids[0], $now->getTimestamp() - 7200);
        $this->jobs->removeExpired($now);
        static::assertDirectoryExists($this->directory . '/jobs/' . $ids[0]);
        $this->jobs->removeExpired($now->modify('+1 day'));
        static::assertDirectoryDoesNotExist($this->directory . '/jobs/' . $ids[0]);
    }

    /**
     * The changes come from the stored result of the check; without it, or with other rules by now, the plugin is scanned
     * again.
     */
    public function testChangesDoNotNeedASecondScan(): void
    {
        $job = $this->jobs->giveConsent($this->jobs->create($this->zipFixture('N5FixtureLegacy'), 7));
        $changes = $this->jobs->changes($job);
        static::assertNotSame([], $changes);

        $file = $this->directory . '/jobs/' . $job->id . '/scan.json';
        $state = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);
        $state['findings'][0][0] = 'rule-of-an-older-version';
        file_put_contents($file, json_encode($state, \JSON_THROW_ON_ERROR));
        static::assertEquals($changes, $this->jobs->changes($job));
        unlink($file);
        static::assertEquals($changes, $this->jobs->changes($job));

        file_put_contents($file, json_encode(['findings' => [], 'complete' => true], \JSON_THROW_ON_ERROR));
        static::assertSame([], $this->jobs->changes($job), 'the stored result is used');
    }

    /**
     * Older plugins are often not written in UTF-8, which neither the files of the upload nor the answers can hold.
     */
    public function testPluginInAnotherCharacterSet(): void
    {
        $file = $this->directory . '/latin1.zip';
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::CREATE));
        $zip->addFromString('N5Latin/plugin.xml', '<?xml version="1.0" encoding="utf-8"?><plugin><label>Latin</label><version>1.0.0</version><license>MIT</license></plugin>');
        $zip->addFromString('N5Latin/N5Latin.php', "<?php\nnamespace N5Latin;\n\nclass N5Latin extends \\Shopware\\Components\\Plugin\n{\n    public function f(\$a)\n    {\n        return utf8_encode(\$a . 'gr\xfcn');\n    }\n}\n");
        $zip->close();

        $job = $this->jobs->create($file, 7);
        static::assertNotSame([], $job->report['findings']);
        static::assertEquals($job->report, $this->jobs->find($job->id, 7)?->report);
        static::assertNotNull($this->jobs->apply($job)->appliedAt);
    }

    /**
     * A copy that could not be written completely (full disk, missing rights) is neither offered nor kept; the complete
     * one from before stays.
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
        static::assertDirectoryDoesNotExist($directory . '/work');
        $again = $this->jobs->find($job->id, 7);
        static::assertNotNull($again);
        static::assertNotContains('N5FixtureClean/vendor/notes.txt', self::entries($this->jobs->archive($again)));

        chmod($source . '/vendor/notes.txt', 0600);
        static::assertContains('N5FixtureClean/vendor/notes.txt', self::entries($this->jobs->archive($this->jobs->apply($again))), 'works again once the reason is gone');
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

    /**
     * The progress of the work only rises and ends before 1.
     *
     * @param callable(Closure(float): void): MigrationJob $work
     */
    private function withProgress(callable $work): MigrationJob
    {
        $shares = [];
        $job = $work(static function (float $share) use (&$shares): void {
            $shares[] = $share;
        });
        $sorted = $shares;
        sort($sorted);
        static::assertSame($sorted, $shares);
        $last = array_pop($sorted);
        static::assertGreaterThan(0.5, $last);
        static::assertLessThan(1, $last);

        return $job;
    }

    /**
     * @return list<string> names in the directory of an upload
     */
    private function files(string $id): array
    {
        return array_values(array_diff(scandir($this->directory . '/jobs/' . $id) ?: [], ['.', '..']));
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
