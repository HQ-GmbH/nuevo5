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

namespace Nuevo5\AdminApi\PluginMigration;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnedRunProgress;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\PluginMigration\Job\MigrationJob;
use Nuevo5\PluginMigration\Job\MigrationJobException;
use Nuevo5\PluginMigration\Job\MigrationJobs;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Checks and adaptations of uploaded plugins (docs/backend/plugin-migration.md, table of migration 3371). The request
 * that starts one also works on it; if that takes too long, the background worker does the work, and the page can be
 * closed.
 *
 * The worker does all of it in one step: the size of an upload is limited, and the checked files together need the memory
 * of one process anyway. Meanwhile it records the progress and notices a cancellation. Nothing of a step that ended early
 * is kept ({@see MigrationJobs::check()}, {@see MigrationJobs::apply()}).
 *
 * @phpstan-type Run array{id: int, kind: string, jobId: string, name: string, status: string, error: string|null, createdAt: string}
 */
class PluginMigrationRuns implements OwnTableRunHandler, OwnedRunProgress
{
    public const TYPE = 'plugin_migration';
    public const TABLE = 's_nuevo5_plugin_migration_runs';

    public const CHECK = 'check';
    public const APPLY = 'apply';

    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    /**
     * How long the request that starts a run works on it
     */
    public const DIRECT_SECONDS = 15;

    private const LOCK_PREFIX = 'nuevo5_plugin_migration_';

    /**
     * A step that ends PHP itself (memory, time) is repeated by the next worker, but not for ever: all other runs wait
     * behind it
     */
    private const MAX_ATTEMPTS = 3;

    /**
     * How long a cancellation waits for the worker to notice it
     */
    private const CANCEL_SECONDS = 15;

    /**
     * Time limit of a worker that has one, e.g. a cron job called over HTTP
     */
    private const WORK_SECONDS = 300;

    private const KEEP_HOURS = 24;

    public function __construct(
        private readonly Connection $connection,
        private readonly MigrationJobs $jobs,
        private readonly RunUsers $users,
        private readonly LoggerInterface $logger,
        private readonly float $directSeconds = self::DIRECT_SECONDS,
    ) {
    }

    /**
     * Extracts and checks an uploaded archive.
     *
     * @throws MigrationJobException
     *
     * @return MigrationJob|Run the checked upload, or the run if the background worker goes on
     */
    public function check(string $zipFile, string $fileName, AdminApiContext $context): MigrationJob|array
    {
        $this->cleanup();
        $id = $this->jobs->prepare($zipFile, $this->userId($context));
        try {
            $run = $this->insert(self::CHECK, $id, $fileName, $context);
        } catch (Throwable $exception) {
            $this->jobs->discard($id);
            throw $exception;
        }

        return $this->direct($run, $context);
    }

    /**
     * Creates the adapted copy of an upload.
     *
     * @throws MigrationJobException
     *
     * @return MigrationJob|Run the upload with its copy, or the run if the background worker goes on
     */
    public function apply(MigrationJob $job, AdminApiContext $context): MigrationJob|array
    {
        $this->cleanup();
        $run = $this->exclusive($job->id, function () use ($job, $context): int {
            $this->jobs->assertMayApply($job);
            $name = $job->report['plugin']['name'] ?? '';

            return $this->insert(self::APPLY, $job->id, \is_string($name) ? $name : '', $context);
        });

        return $this->direct($run, $context);
    }

    /**
     * Does something with an upload while no run works on it.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @throws ProblemException 409 "busy"
     *
     * @return T
     */
    public function exclusive(string $jobId, callable $work): mixed
    {
        return $this->locked($jobId, function () use ($jobId, $work): mixed {
            if ($this->connection->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE job_id = ? AND status = ?', [$jobId, self::RUNNING]) !== false) {
                throw self::busy();
            }

            return $work();
        });
    }

    /**
     * Own runs that are waiting, working or failed, the latest first.
     *
     * @return list<Run>
     */
    public function open(AdminApiContext $context): array
    {
        return array_map(self::present(...), $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE user_id = ? AND status IN (?, ?) AND created_at >= ? ORDER BY id DESC LIMIT 20',
            [$this->userId($context), self::RUNNING, self::FAILED, self::before()]
        ));
    }

    /**
     * Cancels a run or removes a failed one from the list. The upload and the copy created before stay as they were
     * before the run.
     */
    public function cancel(int $id, AdminApiContext $context): void
    {
        $run = $this->find($id, $context) ?? throw ProblemException::notFound('Unknown run.');
        // The worker notices that the run is gone and cleans up itself
        if ((int) $this->connection->delete(self::TABLE, ['id' => $id]) === 0 || $run['status'] !== self::RUNNING) {
            return;
        }
        try {
            $this->locked((string) $run['job_id'], function () use ($run): void {
                $this->discard($run);
            }, self::CANCEL_SECONDS);
        } catch (ProblemException) {
            // Still in one large file; see above
        }
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return [self::RUNNING];
    }

    public function workStep(int $runId, string $status): int
    {
        // The console worker has no time limit and must not get one
        if ((int) \ini_get('max_execution_time') > 0 && \function_exists('set_time_limit')) {
            @set_time_limit(self::WORK_SECONDS);
        }
        $run = $this->row($runId);
        if ($run === null) {
            return 1;
        }
        try {
            $context = $this->users->context((int) $run['user_id'], null);
            if ((int) $context->getRole()?->getAdmin() !== 1) {
                throw new ProblemException(409, 'Conflict', 'The user is no administrator any more.', extensions: ['code' => 'forbidden']);
            }
            $this->work($run, null);
        } catch (MigrationJobException $exception) {
            // Recorded in the run
            $this->logger->warning('A plugin could not be adapted in the background.', ['run' => $runId, 'reason' => $exception->reason, 'exception' => $exception]);
        }

        return 1;
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => self::RUNNING],
            $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE background = 1 AND status = ? ORDER BY id LIMIT ' . max(1, $limit), [self::RUNNING])
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE background = 1 AND status = ?', [self::RUNNING]);
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $status !== false ? (string) $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $run = $this->row($runId);
        if ($run !== null) {
            $this->fail($run, $reason);
        }
    }

    public function runRights(): array
    {
        // The tool itself is for administrators only; isOwnRun() decides about the run
        return [['pluginmanager', 'read']];
    }

    public function isOwnRun(int $runId, AdminApiContext $context): bool
    {
        return $context->getIntegrationTokenId() === null && $this->find($runId, $context) !== null;
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->row($runId);

        return $run !== null ? RunProgress::ofRow($run, (int) $run['done'], 100, $run['status'] !== self::RUNNING) : null;
    }

    /**
     * @throws MigrationJobException
     *
     * @return MigrationJob|Run
     */
    private function direct(int $id, AdminApiContext $context): MigrationJob|array
    {
        $run = $this->row($id) ?? throw new RuntimeException('The run is gone.');
        try {
            $this->work($run, microtime(true) + $this->directSeconds);
        } catch (MigrationJobException $exception) {
            // The answer names the reason, nothing is left to show
            $this->connection->delete(self::TABLE, ['id' => $id]);
            throw $exception;
        } catch (ProblemException) {
            // The worker was faster and goes on
        }
        $run = $this->row($id) ?? throw new ProblemException(409, 'Conflict', 'The run was cancelled.', extensions: ['code' => 'cancelled']);
        $job = $run['status'] === self::DONE ? $this->jobs->find((string) $run['job_id'], $this->userId($context)) : null;

        return $job ?? self::present($run);
    }

    /**
     * Works on the run until it is finished.
     *
     * @param array<string, mixed> $run
     * @param float|null           $until when to leave it to the background worker; null: this is the worker
     *
     * @throws MigrationJobException if the plugin cannot be adapted; the run has failed then
     */
    private function work(array $run, ?float $until): void
    {
        $this->locked((string) $run['job_id'], function () use ($run, $until): void {
            $id = (int) $run['id'];
            $run = $this->row($id);
            if ($run === null || $run['status'] !== self::RUNNING) {
                return;
            }
            $attempts = (int) $run['attempts'];
            if ($attempts >= self::MAX_ATTEMPTS) {
                $this->fail($run, 'aborted');

                return;
            }
            // Before the work, so that it also counts if PHP ends in between
            $this->connection->update(self::TABLE, ['attempts' => $attempts + 1], ['id' => $id]);
            $stopped = new RuntimeException('The work ends here.');
            try {
                $this->perform($run, $this->progress($id, $until, $stopped));
            } catch (Throwable $exception) {
                if ($this->runStatus($id) !== self::RUNNING) {
                    $this->discard($run);

                    return;
                }
                if ($exception === $stopped) {
                    // From the start by the worker; the time limit is none of the attempts
                    $this->connection->update(self::TABLE, ['attempts' => $attempts, 'done' => 0], ['id' => $id]);

                    return;
                }
                $this->fail($run, $exception instanceof MigrationJobException ? $exception->reason : 'error');
                throw $exception;
            }
            $done = $this->connection->update(self::TABLE, ['status' => self::DONE, 'done' => 100, 'background' => 0, 'finished_at' => self::now()], ['id' => $id]);
            if ((int) $done === 0 && $run['kind'] === self::CHECK) {
                // Cancelled at the last moment
                $this->jobs->discard((string) $run['job_id']);
            }
        });
    }

    /**
     * @param array<string, mixed> $run
     * @param Closure(float): void $progress
     */
    private function perform(array $run, Closure $progress): void
    {
        $jobId = (string) $run['job_id'];
        if ($run['kind'] === self::CHECK) {
            $this->jobs->check($jobId, $progress);

            return;
        }
        $job = $this->jobs->find($jobId, (int) $run['user_id']) ?? throw new MigrationJobException(MigrationJobException::EXPIRED, 'The upload is gone.');
        $this->jobs->apply($job, null, $progress);
    }

    /**
     * Records the progress once a second and throws $stopped if the run was cancelled or the time is up.
     *
     * @return Closure(float): void
     */
    private function progress(int $id, ?float $until, RuntimeException $stopped): Closure
    {
        $next = 0.0;

        return function (float $share) use ($id, $until, $stopped, &$next): void {
            $now = microtime(true);
            if ($until !== null && $now >= $until) {
                throw $stopped;
            }
            if ($now < $next) {
                return;
            }
            $next = $now + 1;
            if ($this->runStatus($id) !== self::RUNNING) {
                throw $stopped;
            }
            $this->connection->update(self::TABLE, ['done' => min(99, (int) ($share * 100))], ['id' => $id]);
        };
    }

    private function insert(string $kind, string $jobId, string $name, AdminApiContext $context): int
    {
        $this->connection->insert(self::TABLE, [
            'user_id' => $this->userId($context),
            'job_id' => $jobId,
            'kind' => $kind,
            'name' => mb_substr(mb_scrub($name, 'UTF-8'), 0, 255),
            'status' => self::RUNNING,
            'background' => 1,
            'created_at' => self::now(),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $run
     */
    private function fail(array $run, string $reason): void
    {
        $this->connection->update(self::TABLE, [
            'status' => self::FAILED,
            'background' => 0,
            'background_error' => mb_substr($reason, 0, 255),
            'finished_at' => self::now(),
        ], ['id' => (int) $run['id']]);
        $this->discard($run);
    }

    /**
     * @param array<string, mixed> $run
     */
    private function discard(array $run): void
    {
        if ($run['kind'] === self::CHECK) {
            $this->jobs->discard((string) $run['job_id']);
        } else {
            $this->jobs->discardWork((string) $run['job_id']);
        }
    }

    /**
     * The uploads are deleted after a day, so older runs have nothing left to work on or to show.
     */
    private function cleanup(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE created_at < ?', [self::before()]);
    }

    private function userId(AdminApiContext $context): int
    {
        return (int) ($context->getIdentity()->id ?? 0);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $id): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]) ?: null;
    }

    /**
     * The run of this user; those of others do not exist for it.
     *
     * @return array<string, mixed>|null
     */
    private function find(int $id, AdminApiContext $context): ?array
    {
        $run = $this->row($id);

        return $run !== null && (int) $run['user_id'] === $this->userId($context) ? $run : null;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return Run
     */
    private static function present(array $run): array
    {
        return [
            'id' => (int) $run['id'],
            'kind' => (string) $run['kind'],
            'jobId' => (string) $run['job_id'],
            'name' => (string) $run['name'],
            'status' => (string) $run['status'],
            'error' => $run['background_error'] !== null ? (string) $run['background_error'] : null,
            'createdAt' => (new DateTimeImmutable((string) $run['created_at']))->format(\DATE_ATOM),
        ];
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(string $jobId, callable $work, int $seconds = 0): mixed
    {
        // The random part of the id; the name of a lock is limited to 51 characters
        $lock = self::LOCK_PREFIX . substr($jobId, -16);
        if (!ShopLock::acquire($this->connection, $lock, $seconds)) {
            throw self::busy();
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    private static function busy(): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The upload is being checked or adapted at the moment.', extensions: ['code' => 'busy']);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    private static function before(): string
    {
        return (new DateTimeImmutable('-' . self::KEEP_HOURS . ' hours'))->format('Y-m-d H:i:s');
    }
}
