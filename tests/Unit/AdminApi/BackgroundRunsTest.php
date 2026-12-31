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

namespace Shopware\Tests\Unit\AdminApi;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\MassEditRuns;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\BackgroundRunsCronSubscriber;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Nuevo5\PluginSdk\Internal\ChangeDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Tests\Unit\PluginSdk\ChangeWorld;
use Shopware_Components_Config;

/**
 * Background worker of the runs: lock, round robin, stopping runs, heartbeat, state for the backend.
 */
class BackgroundRunsTest extends TestCase
{
    /**
     * id => [type, status, background, background_error]
     *
     * @var array<int, array{type: string, status: string, background: int, error: ?string}>
     */
    private array $runs = [];

    private bool $lockFree = true;

    /**
     * @var list<string>
     */
    private array $beats = [];

    private ?string $lastStarted = null;

    /**
     * @var array<string, int> started steps that have not returned, "type:id" => number
     */
    private array $starts = [];

    public function testEndsAtOnceWhileAnotherWorkerWorks(): void
    {
        $this->lockFree = false;
        $this->runs = [1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null]];
        $handler = new FakeHandler(static fn (): int => throw new RuntimeException('must not be called'));

        $result = $this->worker([$handler])->work(5, BackgroundRuns::VIA_CRON);

        static::assertSame(['busy' => true, 'runs' => 0, 'rows' => 0, 'stopped' => null], $result);
        static::assertSame([], $this->beats);
    }

    public function testRoundRobinUntilAllRunsAreFinished(): void
    {
        $this->runs = [
            1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            2 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            3 => ['type' => 'test', 'status' => 'open', 'background' => 0, 'error' => null],
        ];
        $left = [1 => 2, 2 => 1];
        $calls = [];
        $handler = new FakeHandler(function (int $runId) use (&$left, &$calls): int {
            $calls[] = $runId;
            if (--$left[$runId] === 0) {
                $this->runs[$runId]['status'] = 'done';
            }

            return 10;
        });

        $result = $this->worker([$handler])->work(30, BackgroundRuns::VIA_CONSOLE);

        static::assertSame([1, 2, 1], $calls, 'one step per run and pass; run 3 is not in the background');
        static::assertSame(['busy' => false, 'runs' => 2, 'rows' => 30, 'stopped' => null], $result);
        static::assertSame(['start console', 'finish console 2 30'], $this->beats);
        static::assertSame(0, $this->runs[1]['background'], 'a finished run leaves the background on the next pass');
    }

    public function testListenersOfPluginsHearOfEachStepBeforeTheNext(): void
    {
        $this->runs = [1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null]];
        $calls = [];
        $changes = new ChangeWorld(['Acme' => static function (EntityChange $change) use (&$calls): void {
            $calls[] = 'listener ' . ChangeWorld::line($change);
        }]);
        $handler = new FakeHandler(function (int $runId) use (&$calls, $changes): int {
            $calls[] = 'step';
            $changes->collector->record(ChangedEntity::Article, ChangeType::Updated, [\count($calls)], ['name']);
            if (\count($calls) > 2) {
                $this->runs[$runId]['status'] = 'done';
            }

            return 1;
        });

        $this->worker([$handler], $changes->dispatcher)->work(30, BackgroundRuns::VIA_CRON);

        static::assertSame(['step', 'listener article updated 1 name', 'step', 'listener article updated 3 name'], $calls);
    }

    public function testBusyRunsAreSkippedAndBrokenRunsStopped(): void
    {
        $this->runs = [
            1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            2 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            3 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            4 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
        ];
        $handler = new FakeHandler(static fn (int $runId): int => match ($runId) {
            1 => throw new ProblemException(409, 'Conflict', null, 'about:blank', [], null, ['code' => 'busy']),
            2 => throw new ProblemException(409, 'Conflict', null, 'about:blank', [], null, ['code' => 'operations_invalid']),
            3 => throw new RuntimeException('database gone'),
            default => 0,
        });

        $result = $this->worker([$handler])->work(30, BackgroundRuns::VIA_CRON);

        static::assertSame(0, $result['rows']);
        static::assertSame([1, null], [$this->runs[1]['background'], $this->runs[1]['error']], 'busy: the browser works on it, try again later');
        static::assertSame([0, 'operations_invalid'], [$this->runs[2]['background'], $this->runs[2]['error']]);
        static::assertSame([0, 'error'], [$this->runs[3]['background'], $this->runs[3]['error']]);
        static::assertSame([0, 'stalled'], [$this->runs[4]['background'], $this->runs[4]['error']], 'no row and no change of status');
    }

    /**
     * PHP ended in the step (memory, time limit): nothing returned, so the note about the start stayed.
     */
    public function testARunThatEndsTheWorkerAgainAndAgainIsStopped(): void
    {
        $this->runs = [
            1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
            2 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null],
        ];
        $this->starts = ['test:1' => BackgroundRuns::MAX_ENDED, 'test:2' => BackgroundRuns::MAX_ENDED - 1];
        $handler = new FakeHandler(function (int $runId): int {
            static::assertSame(2, $runId);
            static::assertSame(['test:2' => BackgroundRuns::MAX_ENDED], $this->starts, 'noted before the work');
            $this->runs[$runId]['status'] = 'done';

            return 1;
        });

        $this->worker([$handler])->work(30, BackgroundRuns::VIA_CRON);

        static::assertSame([0, 'aborted'], [$this->runs[1]['background'], $this->runs[1]['error']]);
        static::assertSame('done', $this->runs[2]['status'], 'the others go on');
        static::assertSame([], $this->starts, 'a step that returns starts the count again, as does the stop');
    }

    public function testStopsWhenAskedBeforeTheNextStep(): void
    {
        $this->runs = [1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null]];
        $handler = new FakeHandler(static fn (): int => throw new RuntimeException('must not be called'));

        $result = $this->worker([$handler])->work(30, BackgroundRuns::VIA_CONSOLE, static fn (): string => 'memory');

        static::assertSame('memory', $result['stopped']);
        static::assertSame(1, $this->runs[1]['background']);
    }

    public function testRunsWaitingForADecisionLeaveTheBackground(): void
    {
        $this->runs = [1 => ['type' => 'test', 'status' => 'checked', 'background' => 1, 'error' => null]];
        $handler = new FakeHandler(static fn (): int => throw new RuntimeException('must not be called'));

        $this->worker([$handler])->work(30, BackgroundRuns::VIA_CRON);

        static::assertSame(0, $this->runs[1]['background']);
    }

    public function testStatusIsStaleOnlyWithWaitingRunsAndNoRecentWorker(): void
    {
        $handler = new FakeHandler(static fn (): int => 0);
        $this->runs = [1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null]];

        $this->lastStarted = null;
        $never = $this->worker([$handler])->status();
        static::assertTrue($never['stale']);
        static::assertSame(1, $never['pending']);
        static::assertNull($never['lastStartedAt']);

        $this->lastStarted = date('Y-m-d H:i:s', time() - 30);
        static::assertFalse($this->worker([$handler])->status()['stale']);

        $this->lastStarted = date('Y-m-d H:i:s', time() - BackgroundRuns::STALE_SECONDS - 60);
        static::assertTrue($this->worker([$handler])->status()['stale']);

        $this->runs = [];
        static::assertFalse($this->worker([$handler])->status()['stale'], 'no waiting run: nothing to warn about');
    }

    public function testCronSecondsFromTheSettingWithinTheLimits(): void
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnOnConsecutiveCalls(null, '20', '9999', '1');
        $worker = new BackgroundRuns(static::createStub(Connection::class), static::createStub(ModelManager::class), [], new NullLogger(), $config);

        static::assertSame([45, 20, 600, 5], [$worker->cronSeconds(), $worker->cronSeconds(), $worker->cronSeconds(), $worker->cronSeconds()]);
    }

    public function testCronJobEventAndHandlers(): void
    {
        static::assertSame(['Shopware_CronJob_Nuevo5BackgroundRuns' => 'run'], BackgroundRunsCronSubscriber::getSubscribedEvents());
        static::assertSame(['open', 'restoring'], (new ReflectionClass(MassEditRuns::class))->newInstanceWithoutConstructor()->workingStatuses());
    }

    public function testPresentAndHand(): void
    {
        static::assertSame(['background' => true, 'backgroundError' => null], BackgroundRuns::present(['background' => '1', 'background_error' => null]));
        static::assertSame(['background' => false, 'backgroundError' => 'stalled'], BackgroundRuns::present(['background' => 0, 'background_error' => 'stalled']));

        $this->runs = [7 => ['type' => 'test', 'status' => 'open', 'background' => 0, 'error' => 'error']];
        BackgroundRuns::hand($this->connection(), 7, true);
        static::assertSame([1, null], [$this->runs[7]['background'], $this->runs[7]['error']]);
    }

    // Kinds with their own run table (e.g. the DATEV export)
    public function testRunsOfOwnTablesTogetherWithTheCommonTable(): void
    {
        $this->runs = [1 => ['type' => 'test', 'status' => 'open', 'background' => 1, 'error' => null]];
        $common = new FakeHandler(function (int $runId): int {
            $this->runs[$runId]['status'] = 'done';

            return 3;
        });
        $own = new FakeOwnTableHandler([1 => 'open', 2 => 'open'], static fn (int $runId): int => $runId === 1 ? 5 : 0);

        static::assertSame(3, $this->worker([$common, $own])->status()['pending']);
        $result = $this->worker([$common, $own])->work(30, BackgroundRuns::VIA_CRON);

        static::assertSame('done', $this->runs[1]['status']);
        static::assertSame(['done', 'open'], [$own->runs[1], $own->runs[2]]);
        static::assertSame([2 => 'stalled'], $own->stopped, 'Run 1 of both tables are different runs; the stop goes to the handler');
        static::assertSame(2, $result['runs']);
        static::assertSame(8, $result['rows']);
    }

    /**
     * @param list<BackgroundRunHandler> $handlers
     */
    private function worker(array $handlers, ?ChangeDispatcher $changes = null): BackgroundRuns
    {
        $models = static::createStub(ModelManager::class);
        $models->method('isOpen')->willReturn(true);

        return new BackgroundRuns($this->connection(), $models, $handlers, new NullLogger(), changes: $changes);
    }

    private function connection(): Connection
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchOne')->willReturnCallback(function (string $sql, array $parameters = []): mixed {
            if (str_contains($sql, 'GET_LOCK')) {
                return $this->lockFree ? 1 : 0;
            }
            if (str_contains($sql, 'RELEASE_LOCK')) {
                return 1;
            }
            if (str_starts_with($sql, 'SELECT starts FROM')) {
                return $this->starts[$parameters[0] . ':' . $parameters[1]] ?? false;
            }
            if (str_starts_with($sql, 'SELECT status FROM')) {
                return $this->runs[$parameters[0]]['status'] ?? false;
            }
            if (str_starts_with($sql, 'SELECT COUNT(*)')) {
                $type = $parameters[0];
                $statuses = \array_slice($parameters, 1);

                return \count(array_filter($this->runs, static fn (array $run): bool => $run['background'] === 1 && $run['type'] === $type && \in_array($run['status'], $statuses, true)));
            }

            return false;
        });
        $connection->method('fetchAllAssociative')->willReturnCallback(function (string $sql, array $parameters = []): array {
            $rows = [];
            foreach ($this->runs as $id => $run) {
                if ($run['background'] === 1 && \in_array($run['type'], $parameters, true)) {
                    $rows[] = ['id' => (string) $id, 'type' => $run['type'], 'status' => $run['status']];
                }
            }

            return $rows;
        });
        $connection->method('fetchAssociative')->willReturnCallback(fn (): array|false => $this->lastStarted === null ? false : ['name' => 'cron', 'started_at' => $this->lastStarted, 'finished_at' => $this->lastStarted]);
        $connection->method('update')->willReturnCallback(function (string $table, array $data, array $criteria): int {
            $id = $criteria['id'];
            if (isset($data['background'])) {
                $this->runs[$id]['background'] = $data['background'];
            }
            if (\array_key_exists('background_error', $data)) {
                $this->runs[$id]['error'] = $data['background_error'];
            }

            return 1;
        });
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $parameters = []): int {
            if (str_contains($sql, BackgroundRuns::STARTS_TABLE)) {
                $key = $parameters[0] . ':' . $parameters[1];
                $this->starts[$key] = ($this->starts[$key] ?? 0) + 1;

                return 1;
            }
            $this->beats[] = str_starts_with($sql, 'INSERT') ? 'start ' . $parameters[0] : \sprintf('finish %s %d %d', $parameters[3], $parameters[1], $parameters[2]);

            return 1;
        });
        $connection->method('delete')->willReturnCallback(function (string $table, array $criteria): int {
            unset($this->starts[$criteria['type'] . ':' . $criteria['run_id']]);

            return 1;
        });

        return $connection;
    }
}

/**
 * Kind of run "test" with the statuses "open" (work) and "checked" (waits for a decision).
 */
final class FakeHandler implements BackgroundRunHandler
{
    /**
     * @param Closure(int, string): int $step
     */
    public function __construct(private readonly Closure $step)
    {
    }

    public function runType(): string
    {
        return 'test';
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        return ($this->step)($runId, $status);
    }
}

/**
 * Kind of run "own" with its own run table (id => status); a step that returns rows finishes the run.
 */
final class FakeOwnTableHandler implements OwnTableRunHandler
{
    /**
     * @var array<int, string>
     */
    public array $stopped = [];

    /**
     * @param array<int, string>        $runs
     * @param Closure(int, string): int $step
     */
    public function __construct(public array $runs, private readonly Closure $step)
    {
    }

    public function runType(): string
    {
        return 'own';
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        $rows = ($this->step)($runId, $status);
        if ($rows > 0) {
            $this->runs[$runId] = 'done';
        }

        return $rows;
    }

    public function pendingRuns(int $limit): array
    {
        $pending = [];
        foreach ($this->runs as $id => $status) {
            if ($status === 'open' && !isset($this->stopped[$id])) {
                $pending[] = ['id' => $id, 'status' => $status];
            }
        }

        return \array_slice($pending, 0, $limit);
    }

    public function pendingCount(): int
    {
        return \count($this->pendingRuns(100));
    }

    public function runStatus(int $runId): ?string
    {
        return $this->runs[$runId] ?? null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->stopped[$runId] = $reason;
    }
}
