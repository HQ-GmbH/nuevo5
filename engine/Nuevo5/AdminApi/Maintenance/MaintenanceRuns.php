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

namespace Nuevo5\AdminApi\Maintenance;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use LogicException;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Maintenance runs in the background (docs/backend/maintenance-runs.md, table s_nuevo5_maintenance_runs, migration
 * 3207). There is one unfinished run per kind. A run can be paused, continued and cancelled between two steps.
 */
class MaintenanceRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'maintenance';
    public const TABLE = 's_nuevo5_maintenance_runs';

    public const OPEN = 'open';
    public const DONE = 'done';
    public const CANCELLED = 'cancelled';

    private const CREATE_LOCK = 'nuevo5_maintenance_new';
    private const KEEP_DAYS = 30;

    /**
     * @param iterable<MaintenanceTask> $tasks
     */
    public function __construct(private readonly Connection $connection, private readonly iterable $tasks)
    {
    }

    /**
     * Id of the run that does the work. An unfinished run with the same task goes on; one with another task has to be
     * finished or cancelled first: 409 with the code "running" and its "runId".
     *
     * @param array<string, mixed> $options
     */
    public function create(string $kind, ?int $shopId = null, array $options = []): int
    {
        if (!\in_array($kind, [...MaintenanceKind::ALL, MaintenanceKind::DEMO_DATA], true)) {
            throw new LogicException(sprintf('Unknown kind of maintenance run "%s".', $kind));
        }
        if (!ShopLock::acquire($this->connection, self::CREATE_LOCK, 5)) {
            throw new ProblemException(409, 'Conflict', 'Another run is being created at the moment.', extensions: ['code' => 'busy']);
        }
        try {
            $encoded = json_encode((object) $options, \JSON_THROW_ON_ERROR);
            $open = $this->latest($kind, self::OPEN);
            if ($open !== null) {
                if (($open['shop_id'] !== null ? (int) $open['shop_id'] : null) !== $shopId || $open['options'] !== $encoded) {
                    throw new ProblemException(409, 'Conflict', 'Another run of this kind is not finished yet.', extensions: ['code' => 'running', 'runId' => (int) $open['id']]);
                }
                $this->hand((int) $open['id'], true);

                return (int) $open['id'];
            }
            $this->connection->executeStatement(
                'DELETE FROM ' . self::TABLE . ' WHERE status <> ? AND finished_at < ?',
                [self::OPEN, (new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s')]
            );
            $this->connection->insert(self::TABLE, [
                'kind' => $kind,
                'shop_id' => $shopId,
                'options' => $encoded,
                'status' => self::OPEN,
                'background' => 1,
                'created_at' => self::now(),
            ]);

            return (int) $this->connection->lastInsertId();
        } finally {
            ShopLock::release($this->connection, self::CREATE_LOCK);
        }
    }

    /**
     * Hands an unfinished run to the background worker or takes it out.
     */
    public function hand(int $runId, bool $background): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET background = ?, background_error = NULL WHERE id = ? AND status = ?',
            [$background ? 1 : 0, $runId, self::OPEN]
        );
    }

    /**
     * What is done already stays.
     */
    public function cancel(int $runId): void
    {
        $cancelled = $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ?, background = 0, background_error = NULL, finished_at = ? WHERE id = ? AND status = ?',
            [self::CANCELLED, self::now(), $runId, self::OPEN]
        );
        $run = $cancelled > 0 ? $this->find($runId) : null;
        if ($run !== null && ((int) $run['stage_index'] > 0 || (int) $run['stage_done'] > 0)) {
            $this->cleanUp((string) $run['kind']);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $runId): ?array
    {
        return $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]) ?: null;
    }

    /**
     * Latest run of a kind, whatever its state.
     *
     * @return array<string, mixed>|null
     */
    public function latest(string $kind, ?string $status = null): ?array
    {
        return $this->connection->fetchAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE kind = ?' . ($status !== null ? ' AND status = ?' : '') . ' ORDER BY id DESC LIMIT 1',
            $status !== null ? [$kind, $status] : [$kind]
        ) ?: null;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array{id: int, kind: string, shopId: int|null, status: string, background: bool, backgroundError: string|null, done: int, total: int|null, stage: array{name: string, shopId: int|null, number: int, count: int}|null, failed: int, removed: int, failedShopIds: list<int>, createdAt: string, finishedAt: string|null}
     */
    public function present(array $run): array
    {
        $stages = self::decodeStages($run);
        $index = (int) $run['stage_index'];
        $stage = $run['status'] === self::OPEN ? $stages[$index] ?? null : null;

        return [
            'id' => (int) $run['id'],
            'kind' => (string) $run['kind'],
            'shopId' => $run['shop_id'] !== null ? (int) $run['shop_id'] : null,
            'status' => (string) $run['status'],
        ] + BackgroundRuns::present($run) + [
            'done' => self::done($run, $stage),
            'total' => $run['stages'] !== null ? (int) $run['total'] : null,
            'stage' => $stage !== null ? ['name' => $stage->name, 'shopId' => $stage->shopId, 'number' => $index + 1, 'count' => \count($stages)] : null,
            'failed' => (int) $run['failed'],
            'removed' => (int) $run['removed'],
            'failedShopIds' => self::failedShops($run),
            'createdAt' => (string) $run['created_at'],
            'finishedAt' => $run['finished_at'] !== null ? (string) $run['finished_at'] : null,
        ];
    }

    /**
     * What the steps have noted so far.
     *
     * @param array<string, mixed> $run
     *
     * @return list<array<string, mixed>>
     */
    public static function notes(array $run): array
    {
        return array_values(array_filter(self::decodeList($run['notes']), is_array(...)));
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return [self::OPEN];
    }

    public function workStep(int $runId, string $status): int
    {
        $kind = (string) ($this->openRun($runId)['kind'] ?? '');
        $lock = MaintenanceKind::lock($kind);
        if (!ShopLock::acquire($this->connection, $lock)) {
            throw new ProblemException(409, 'Conflict', 'The same work is done elsewhere at the moment.', extensions: ['code' => 'busy']);
        }
        try {
            // Read again: another process may have worked on it until now
            $run = $this->openRun($runId);
            $options = json_decode((string) $run['options'], true);
            $job = new MaintenanceJob($kind, $run['shop_id'] !== null ? (int) $run['shop_id'] : null, \is_array($options) ? $options : [], (string) $run['created_at']);
            $task = $this->task($kind);
            if ($run['stages'] === null) {
                $this->plan($runId, $task->stages($job));

                return 1;
            }
            $stages = self::decodeStages($run);
            $stage = $stages[(int) $run['stage_index']] ?? null;
            if ($stage === null) {
                $this->finish($runId);

                return 1;
            }
            $step = $task->work($job, $stage, (int) $run['stage_position']);
            if ($step->finished && $step->following !== null) {
                $stages = [...\array_slice($stages, 0, (int) $run['stage_index'] + 1), ...$step->following];
            }
            $this->save($run, $stage, $step, $stages);
            if ($this->runStatus($runId) === self::CANCELLED) {
                // Cancelled during the step: its result came after the clean-up
                $this->cleanUp($kind);
            }

            // A stage may end without a record, e.g. if some were deleted since the plan
            return max(1, $step->done);
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => self::OPEN],
            $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE background = 1 AND status = ? ORDER BY id LIMIT ' . max(1, $limit), [self::OPEN])
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE background = 1 AND status = ?', [self::OPEN]);
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $status !== false ? (string) $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET background = 0, background_error = ? WHERE id = ? AND status = ?',
            [$reason, $runId, self::OPEN]
        );
    }

    public function runRights(): array
    {
        // config/read: the page "Setup" shows the run of the demo data
        return [['performance', 'read'], ['performance', 'update'], ['config', 'read'], ...CacheCleaner::RIGHTS];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->find($runId);
        if ($run === null) {
            return null;
        }
        $data = $this->present($run);

        return new RunProgress(
            $data['status'],
            $data['done'],
            $data['total'],
            $data['status'] !== self::OPEN,
            $data['background'],
            $data['backgroundError'],
            ['kind' => $data['kind'], 'stage' => $data['stage']['name'] ?? null, 'stageShopId' => $data['stage']['shopId'] ?? null, 'failed' => $data['failed'], 'removed' => $data['removed']],
            $data['createdAt'],
            $data['finishedAt']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function openRun(int $runId): array
    {
        $run = $this->find($runId);
        if ($run === null || $run['status'] !== self::OPEN) {
            throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
        }

        return $run;
    }

    private function task(string $kind): MaintenanceTask
    {
        foreach ($this->tasks as $task) {
            if ($task->supports($kind)) {
                return $task;
            }
        }
        throw new LogicException(sprintf('No task for the maintenance run "%s".', $kind));
    }

    private function cleanUp(string $kind): void
    {
        $task = $this->task($kind);
        if ($task instanceof MaintenanceCleanup) {
            $task->cleanUp();
        }
    }

    /**
     * @param list<MaintenanceStage> $stages
     */
    private function plan(int $runId, array $stages): void
    {
        $this->connection->update(self::TABLE, self::encodeStages($stages), ['id' => $runId, 'status' => self::OPEN]);
        if ($stages === []) {
            $this->finish($runId);
        }
    }

    /**
     * Leaves a run alone that was cancelled during the step.
     *
     * @param array<string, mixed>   $run
     * @param list<MaintenanceStage> $stages
     */
    private function save(array $run, MaintenanceStage $stage, MaintenanceStep $step, array $stages): void
    {
        $index = (int) $run['stage_index'];
        $values = [
            'stage_index' => $step->finished ? $index + 1 : $index,
            'stage_position' => $step->finished ? 0 : $step->position,
            'stage_done' => $step->finished ? 0 : (int) $run['stage_done'] + $step->done,
            'done' => (int) $run['done'] + ($step->finished ? $stage->total : 0),
            'failed' => (int) $run['failed'] + $step->failed,
            'removed' => (int) $run['removed'] + $step->removed,
        ];
        if ($step->failedShops !== []) {
            $values['failed_shops'] = json_encode([...self::failedShops($run), ...$step->failedShops], \JSON_THROW_ON_ERROR);
        }
        if ($step->notes !== []) {
            $values['notes'] = json_encode([...self::notes($run), ...$step->notes], \JSON_THROW_ON_ERROR);
        }
        if ($step->finished && $step->following !== null) {
            $values += self::encodeStages($stages);
        }
        $this->connection->update(self::TABLE, $values, ['id' => (int) $run['id'], 'status' => self::OPEN]);
        if ($step->finished && $index + 1 >= \count($stages)) {
            $this->finish((int) $run['id']);
        }
    }

    private function finish(int $runId): void
    {
        $this->connection->update(
            self::TABLE,
            ['status' => self::DONE, 'background' => 0, 'background_error' => null, 'finished_at' => self::now()],
            ['id' => $runId, 'status' => self::OPEN]
        );
    }

    /**
     * The totals are counted before the work: more records than planned do not exceed them.
     *
     * @param array<string, mixed> $run
     */
    private static function done(array $run, ?MaintenanceStage $stage): int
    {
        return (int) $run['done'] + ($stage !== null ? min((int) $run['stage_done'], $stage->total) : 0);
    }

    /**
     * @param list<MaintenanceStage> $stages
     *
     * @return array{stages: string, total: int}
     */
    private static function encodeStages(array $stages): array
    {
        return [
            'stages' => json_encode(array_map(static fn (MaintenanceStage $stage): array => [$stage->name, $stage->total, $stage->shopId], $stages), \JSON_THROW_ON_ERROR),
            'total' => array_sum(array_map(static fn (MaintenanceStage $stage): int => $stage->total, $stages)),
        ];
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return list<MaintenanceStage>
     */
    private static function decodeStages(array $run): array
    {
        $stages = [];
        foreach (self::decodeList($run['stages']) as $stage) {
            if (\is_array($stage)) {
                $stages[] = new MaintenanceStage((string) ($stage[0] ?? ''), (int) ($stage[1] ?? 0), isset($stage[2]) ? (int) $stage[2] : null);
            }
        }

        return $stages;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return list<int>
     */
    private static function failedShops(array $run): array
    {
        return array_map(static fn (mixed $id): int => (int) $id, self::decodeList($run['failed_shops']));
    }

    /**
     * @return list<mixed>
     */
    private static function decodeList(mixed $json): array
    {
        $list = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($list) ? array_values($list) : [];
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
