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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use FilesystemIterator;
use Nuevo5\AdminApi\PluginMigration\PluginMigrationRuns;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\Components\Cron\CronjobRuns;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Unit\PluginMigration\FixturePlugin;
use SplFileInfo;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * PHP really ends in the background processing (memory, killed process): the next call of the cron goes on, and a run
 * that ends it again and again is taken out. Each call is a process of its own (_files/background-cron.php).
 */
class BackgroundRunsAbortTest extends TestCase
{
    use ContainerTrait;

    private string $directory;

    /**
     * @var array<string, mixed>
     */
    private array $job;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = FixturePlugin::createTemporaryDirectory();
        $job = $this->connection()->fetchAssociative('SELECT * FROM s_crontab WHERE action IN (?, ?)', CronjobRuns::REPEATABLE);
        static::assertIsArray($job);
        $this->job = $job;
        $this->connection()->executeStatement("UPDATE s_crontab SET active = 1, `next` = '2026-01-01 00:00:00', `start` = NULL, `end` = '2026-01-01 00:00:00' WHERE id = ?", [$job['id']]);
    }

    protected function tearDown(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('UPDATE s_crontab SET active = ?, `next` = ?, `start` = ?, `end` = ?, action = ?, data = ? WHERE id = ?', [$this->job['active'], $this->job['next'], $this->job['start'], $this->job['end'], $this->job['action'], $this->job['data'], $this->job['id']]);
        $connection->executeStatement('DELETE FROM ' . PluginMigrationRuns::TABLE);
        $connection->executeStatement('DELETE FROM ' . BackgroundRuns::STARTS_TABLE);
        $connection->delete(BackgroundRuns::RUNS, ['type' => 'n5_kill']);
        FixturePlugin::remove($this->directory);
        parent::tearDown();
    }

    public function testAPluginThatNeedsTooMuchMemoryFailsByItself(): void
    {
        $connection = $this->connection();
        $jobs = new MigrationJobs($this->directory . '/jobs');
        $jobId = $jobs->prepare($this->zip('N5FixtureLegacy'), 1);
        $connection->insert(PluginMigrationRuns::TABLE, ['user_id' => $this->administrator(), 'job_id' => $jobId, 'kind' => 'check', 'name' => 'x', 'status' => 'running', 'background' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        $run = static function () use ($connection): array {
            $row = $connection->fetchAssociative('SELECT status, attempts, background_error FROM ' . PluginMigrationRuns::TABLE);
            static::assertIsArray($row);

            return [$row['status'], (int) $row['attempts'], $row['background_error']];
        };

        foreach ([1, 2, 3] as $attempt) {
            $output = $this->cron('memory');
            static::assertStringContainsString('started', $output);
            static::assertStringContainsString('Allowed memory size', $output);
            static::assertSame(['running', $attempt, null], $run());
            static::assertNull($this->end(), 'nobody could note the end');
        }
        static::assertStringContainsString('ended', $this->cron('work'));
        static::assertSame(['failed', 3, 'aborted'], $run());
        static::assertNotNull($this->end());
        static::assertSame([], glob($this->directory . '/jobs/*'));
    }

    /**
     * No shutdown function runs then, and this kind of run does not count its attempts itself.
     */
    #[RequiresPhpExtension('posix')]
    public function testARunWhoseProcessIsKilledIsTakenOut(): void
    {
        $connection = $this->connection();
        $connection->insert(BackgroundRuns::RUNS, ['type' => 'n5_kill', 'created_at' => date('Y-m-d H:i:s'), 'status' => 'open', 'source' => '', 'operations' => '', 'background' => 1]);
        $id = (int) $connection->lastInsertId();

        for ($call = 0; $call < BackgroundRuns::MAX_ENDED; ++$call) {
            $output = $this->cron('kill');
            static::assertStringContainsString('started', $output);
            static::assertStringNotContainsString('ended', $output);
        }
        static::assertStringContainsString('ended', $this->cron('kill'));
        static::assertSame(['background' => 0, 'background_error' => 'aborted'], array_map(static fn (mixed $value): mixed => is_numeric($value) ? (int) $value : $value, (array) $connection->fetchAssociative('SELECT background, background_error FROM ' . BackgroundRuns::RUNS . ' WHERE id = ?', [$id])));
        static::assertNotNull($this->end());
    }

    /**
     * Without proof that the process has ended, and for all other jobs, only the release in the backend helps.
     */
    public function testOnlyProvablyEndedRepeatableJobsAreReleased(): void
    {
        $connection = $this->connection();
        $start = '2026-12-22 10:00:00';
        $connection->executeStatement('UPDATE s_crontab SET `start` = ?, `end` = NULL WHERE id = ?', [$start, $this->job['id']]);
        $connection->executeStatement('REPLACE INTO ' . CronjobRuns::TABLE . ' (cronjob_id, started_at) VALUES (?, ?)', [$this->job['id'], '2026-12-21 10:00:00']);
        CronjobRuns::releaseEnded($connection);
        static::assertNull($this->end(), 'the note belongs to another run');

        $connection->update(CronjobRuns::TABLE, ['started_at' => $start], ['cronjob_id' => (int) $this->job['id']]);
        $connection->executeStatement("UPDATE s_crontab SET action = 'N5Other' WHERE id = ?", [$this->job['id']]);
        CronjobRuns::releaseEnded($connection);
        static::assertNull($this->end(), 'another job could repeat work');

        $connection->executeStatement('UPDATE s_crontab SET action = ? WHERE id = ?', [$this->job['action'], $this->job['id']]);
        CronjobRuns::releaseEnded($connection);
        static::assertNotNull($this->end());
    }

    private function zip(string $fixture): string
    {
        $source = FixturePlugin::materialize($fixture);
        $file = $this->directory . '/plugin.zip';
        $zip = new ZipArchive();
        $zip->open($file, ZipArchive::CREATE);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isFile()) {
                $zip->addFile($entry->getPathname(), substr($entry->getPathname(), \strlen($source) + 1));
            }
        }
        $zip->close();
        FixturePlugin::remove($source);

        return $file;
    }

    private function cron(string $case): string
    {
        $process = new Process([\PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/_files/background-cron.php', $case, $this->directory . '/jobs']);
        $process->setTimeout(180);
        try {
            $process->run();
        } catch (ProcessSignaledException) {
            // Killed, as intended
        }

        return $process->getOutput() . $process->getErrorOutput();
    }

    private function end(): mixed
    {
        return $this->connection()->fetchOne('SELECT `end` FROM s_crontab WHERE id = ?', [$this->job['id']]);
    }

    private function administrator(): int
    {
        return (int) $this->connection()->fetchOne('SELECT u.id FROM s_core_auth u INNER JOIN s_core_auth_roles r ON r.id = u.roleID WHERE r.admin = 1 AND u.active = 1 ORDER BY u.id LIMIT 1');
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
