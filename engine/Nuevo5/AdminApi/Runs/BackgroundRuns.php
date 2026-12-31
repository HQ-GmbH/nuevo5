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

namespace Nuevo5\AdminApi\Runs;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\PluginSdk\Internal\ChangeDispatcher;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware_Components_Config;
use Throwable;

/**
 * Background worker of the runs (decision of the project lead 2026-12-20): continues the runs of all kinds
 * ({@see BackgroundRunHandler}) whose column "background" is 1, independent of the browser. It is called by the cron
 * job "Nuevo5BackgroundRuns" (every minute, for a limited time, {@see BackgroundRunsCronSubscriber}) and by the
 * console worker "nuevo5:runs:work" (loop for Supervisor or systemd).
 *
 * - One worker at a time (MySQL lock {@see self::LOCK}); the cron job ends at once while another worker works.
 * - Round robin: one step per run and pass, so that a large run does not hold up the others.
 * - A run that cannot be continued (e.g. its changes are no longer valid) or makes no progress is taken out of the
 *   background ("background" = 0) with the reason in "background_error"; the backend shows it.
 * - A step can end PHP itself (memory, time limit, killed process), and the whole worker with it. Its start is therefore
 *   noted in {@see self::STARTS_TABLE} until it returns; a run that ended the worker {@see self::MAX_ENDED} times in a
 *   row is stopped ("aborted"), so that the others go on. The cron job itself is released by
 *   {@see \Nuevo5\Components\Cron\CronjobRuns::releaseEnded()}.
 * - The entity manager is cleared after each step (as the resources do after saving), so that no stale entities
 *   are saved in a long running process. After a database error it is closed: the worker ends, the next one goes on.
 * - When a worker last worked is kept in {@see self::WORKER_TABLE}; {@see self::status()} reports whether runs
 *   wait without a worker.
 * - Kinds with their own run table ({@see OwnTableRunHandler}, e.g. the DATEV export) list their waiting runs, their
 *   status and the stop themselves; everything else is the same.
 * - A plugin with a mistake does not hold up the runs of others: its kind is left out or its runs are skipped, and the
 *   log names it. If two services have the same kind, nuevo5 wins, then the first one.
 */
final class BackgroundRuns
{
    public const LOCK = 'nuevo5_background_runs';

    public const WORKER_TABLE = 's_nuevo5_background_worker';

    public const STARTS_TABLE = 's_nuevo5_background_run_starts';

    public const RUNS = 's_nuevo5_article_mass_edit_runs';

    public const SETTING = 'nuevo5BackgroundRunsCronSeconds';

    /**
     * Default, minimum and maximum of the setting (compared with migration 3181 by a test).
     */
    public const CRON_SECONDS = [45, 5, 600];

    /**
     * Runs wait without a worker if none has worked for this long.
     */
    public const STALE_SECONDS = 180;

    /**
     * One more than the kinds that count themselves allow (e.g. product exports, 3): they name the reason better.
     */
    public const MAX_ENDED = 4;

    public const VIA_CRON = 'cron';

    public const VIA_CONSOLE = 'console';

    private const PENDING_BATCH = 20;

    /**
     * @var array<string, BackgroundRunHandler>
     */
    private array $handlers = [];

    /**
     * @param iterable<BackgroundRunHandler> $handlers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        iterable $handlers,
        private readonly LoggerInterface $logger,
        private readonly ?Shopware_Components_Config $config = null,
        private readonly ?ChangeDispatcher $changes = null,
    ) {
        foreach ($handlers as $handler) {
            $plugin = ServiceClasses::pluginOf($handler::class);
            try {
                $type = $handler->runType();
            } catch (Throwable $exception) {
                if ($plugin === null) {
                    throw $exception;
                }
                $this->reportPlugin($plugin, \sprintf('the kind of background run of %s is left out. %s', $handler::class, $exception->getMessage()), $exception);
                continue;
            }
            $known = $this->handlers[$type] ?? null;
            if ($known !== null && ($plugin !== null || ServiceClasses::pluginOf($known::class) === null)) {
                $this->reportPlugin($plugin, \sprintf('the kind of background run "%s" of %s is left out, it belongs to %s.', $type, $handler::class, $known::class));
                continue;
            }
            if ($known !== null) {
                $this->reportPlugin(ServiceClasses::pluginOf($known::class), \sprintf('the kind of background run "%s" of %s is left out, it belongs to %s.', $type, $known::class, $handler::class));
            }
            $this->handlers[$type] = $handler;
        }
    }

    /**
     * Working time per call of the cron job in seconds (basic setting, clamped).
     */
    public function cronSeconds(): int
    {
        [$default, $min, $max] = self::CRON_SECONDS;
        $value = $this->config?->get(self::SETTING);

        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }

    /**
     * Works on the runs handed to the background for at most $seconds. $stop is asked before each step and
     * answers a reason to stop (e.g. the memory limit of the console worker) or null.
     *
     * @param (callable(): ?string)|null $stop
     *
     * @return array{busy: bool, runs: int, rows: int, stopped: ?string}
     */
    public function work(float $seconds, string $via, ?callable $stop = null): array
    {
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            return ['busy' => true, 'runs' => 0, 'rows' => 0, 'stopped' => null];
        }
        $worked = [];
        $rows = 0;
        $stopped = null;
        try {
            $this->beat($via, false, 0, 0);
            $deadline = microtime(true) + $seconds;
            while (microtime(true) < $deadline) {
                $pending = $this->pending();
                $progress = false;
                foreach ($pending as $run) {
                    if (microtime(true) >= $deadline) {
                        break 2;
                    }
                    $stopped = $stop !== null ? $stop() : null;
                    if ($stopped !== null) {
                        break 2;
                    }
                    $done = $this->step($run['id'], $run['type'], $run['status']);
                    // What this step saved, before the next one; a listener can close the entity manager as well
                    $this->changes?->deliver();
                    if ($done !== null) {
                        $progress = true;
                        $rows += $done;
                        $worked[$run['type'] . ':' . $run['id']] = true;
                    }
                    if (!$this->models->isOpen()) {
                        $stopped = 'entity_manager_closed';
                        break 2;
                    }
                }
                if (!$progress) {
                    break;
                }
            }
            $this->beat($via, true, \count($worked), $rows);
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }

        return ['busy' => false, 'runs' => \count($worked), 'rows' => $rows, 'stopped' => $stopped];
    }

    /**
     * When the workers last worked and how many runs wait for them; "stale": runs wait and no worker has worked for
     * {@see self::STALE_SECONDS} seconds (no cron job and no console worker set up, or both fail).
     *
     * @return array{lastStartedAt: ?string, lastFinishedAt: ?string, via: ?string, pending: int, stale: bool}
     */
    public function status(): array
    {
        $last = $this->connection->fetchAssociative('SELECT name, started_at, finished_at FROM ' . self::WORKER_TABLE . ' ORDER BY started_at DESC LIMIT 1');
        $pending = 0;
        foreach ($this->handlers as $type => $handler) {
            if ($handler instanceof OwnTableRunHandler) {
                $pending += $this->ask($handler, static fn (): int => $handler->pendingCount(), 0);
                continue;
            }
            $statuses = $this->ask($handler, static fn (): array => $handler->workingStatuses(), []);
            if ($statuses === []) {
                continue;
            }
            $pending += (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM ' . self::RUNS . ' WHERE background = 1 AND type = ? AND status IN (' . implode(', ', array_fill(0, \count($statuses), '?')) . ')',
                array_merge([$type], $statuses)
            );
        }
        $started = \is_array($last) && \is_string($last['started_at']) ? date_create_immutable($last['started_at']) : false;
        $finished = \is_array($last) && \is_string($last['finished_at']) ? date_create_immutable($last['finished_at']) : false;
        $stale = $pending > 0 && ($started === false || $started->getTimestamp() < time() - self::STALE_SECONDS);

        return [
            'lastStartedAt' => $started !== false ? $started->format(DATE_ATOM) : null,
            'lastFinishedAt' => $finished !== false ? $finished->format(DATE_ATOM) : null,
            'via' => \is_array($last) ? (string) $last['name'] : null,
            'pending' => $pending,
            'stale' => $stale,
        ];
    }

    /**
     * Hands a run to the background worker or takes it out (pause); clears the reason of an earlier stop.
     */
    public static function hand(Connection $connection, int $runId, bool $background): void
    {
        $connection->update(self::RUNS, ['background' => $background ? 1 : 0, 'background_error' => null], ['id' => $runId]);
    }

    /**
     * Fields of a run for the answers of the Admin API.
     *
     * @param array<string, mixed> $run
     *
     * @return array{background: bool, backgroundError: ?string}
     */
    public static function present(array $run): array
    {
        $error = $run['background_error'] ?? null;

        return ['background' => (int) ($run['background'] ?? 0) === 1, 'backgroundError' => \is_string($error) && $error !== '' ? $error : null];
    }

    /**
     * Kinds of runs the worker knows.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * Kind of run whose progress is available for all modules, null for other kinds.
     */
    public function progressProvider(string $type): ?RunProgressProvider
    {
        $handler = $this->handlers[$type] ?? null;

        return $handler instanceof RunProgressProvider ? $handler : null;
    }

    /**
     * Runs with work in the background, oldest first.
     *
     * @return list<array{id: int, type: string, status: string}>
     */
    private function pending(): array
    {
        $pending = [];
        $types = [];
        foreach ($this->handlers as $type => $handler) {
            if (!$handler instanceof OwnTableRunHandler) {
                $types[] = $type;
                continue;
            }
            $pending = [...$pending, ...$this->ask($handler, static fn (): array => array_map(
                static fn (array $run): array => ['id' => $run['id'], 'type' => $type, 'status' => $run['status']],
                $handler->pendingRuns(self::PENDING_BATCH)
            ), [])];
        }
        if ($types === []) {
            return $pending;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, type, status FROM ' . self::RUNS . ' WHERE background = 1 AND type IN (' . implode(', ', array_fill(0, \count($types), '?')) . ') ORDER BY id LIMIT ' . self::PENDING_BATCH,
            $types
        );
        foreach ($rows as $row) {
            $type = (string) $row['type'];
            $status = (string) $row['status'];
            $handler = $this->handlers[$type];
            $statuses = $this->ask($handler, static fn (): array => $handler->workingStatuses(), null);
            if ($statuses === null) {
                // The plugin does not say which runs it can continue; they wait until it does
                continue;
            }
            if (\in_array($status, $statuses, true)) {
                $pending[] = ['id' => (int) $row['id'], 'type' => $type, 'status' => $status];
            } else {
                // Finished or waiting for a decision (e.g. a checked import): nothing to do in the background
                self::hand($this->connection, (int) $row['id'], false);
            }
        }

        return $pending;
    }

    /**
     * One step on a run; null if nothing was done (busy, stopped).
     */
    private function step(int $runId, string $type, string $status): ?int
    {
        if ($this->noteStart($runId, $type) > self::MAX_ENDED) {
            $this->logger->error('Background processing: a run ended PHP several times and is stopped.', ['run' => $runId, 'type' => $type]);
            $this->stop($runId, 'aborted', $type);
            $this->forgetStart($runId, $type);

            return null;
        }
        try {
            $rows = $this->handlers[$type]->workStep($runId, $status);
        } catch (ProblemException $exception) {
            $code = $exception->toArray()['code'] ?? null;
            if ($exception->getStatus() === 409 && $code === 'busy') {
                // The browser or the console works on it at the moment
                return null;
            }
            $this->stop($runId, \is_string($code) ? $code : 'error', $type);

            return null;
        } catch (Throwable $exception) {
            $this->logger->error('Background processing: a step of a run failed.', ['run' => $runId, 'type' => $type, 'exception' => $exception]);
            $this->stop($runId, 'error', $type);

            return null;
        } finally {
            if ($this->models->isOpen()) {
                $this->models->clear();
            }
            $this->forgetStart($runId, $type);
        }
        $handler = $this->handlers[$type];
        $after = $handler instanceof OwnTableRunHandler ? $this->ask($handler, static fn (): ?string => $handler->runStatus($runId), $status) : $this->connection->fetchOne('SELECT status FROM ' . self::RUNS . ' WHERE id = ?', [$runId]);
        if ($rows === 0 && $after === $status) {
            // No row worked on and no change of status: do not try again and again
            $this->stop($runId, 'stalled', $type);

            return null;
        }

        return $rows;
    }

    /**
     * @return int how often the step was started without returning, this start included
     */
    private function noteStart(int $runId, string $type): int
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::STARTS_TABLE . ' (type, run_id, starts) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE starts = LEAST(starts + 1, 100)',
            [$type, $runId]
        );

        return (int) $this->connection->fetchOne('SELECT starts FROM ' . self::STARTS_TABLE . ' WHERE type = ? AND run_id = ?', [$type, $runId]);
    }

    private function forgetStart(int $runId, string $type): void
    {
        $this->connection->delete(self::STARTS_TABLE, ['type' => $type, 'run_id' => $runId]);
    }

    private function stop(int $runId, string $reason, string $type): void
    {
        $handler = $this->handlers[$type] ?? null;
        if ($handler instanceof OwnTableRunHandler) {
            $this->ask($handler, static function () use ($handler, $runId, $reason): bool {
                $handler->stopRun($runId, mb_substr($reason, 0, 255));

                return true;
            }, false);

            return;
        }
        $this->connection->update(self::RUNS, ['background' => 0, 'background_error' => mb_substr($reason, 0, 255)], ['id' => $runId]);
    }

    /**
     * Asks a kind of run something. A mistake of a plugin gives $otherwise, one of nuevo5 stays an exception.
     *
     * @template T
     * @template D
     *
     * @param Closure(): T $question
     * @param D            $otherwise
     *
     * @return T|D
     */
    private function ask(BackgroundRunHandler $handler, Closure $question, mixed $otherwise): mixed
    {
        try {
            return $question();
        } catch (Throwable $exception) {
            $plugin = ServiceClasses::pluginOf($handler::class);
            if ($plugin === null) {
                throw $exception;
            }
            $this->reportPlugin($plugin, \sprintf('its background runs (%s) are skipped. %s', $handler::class, $exception->getMessage()), $exception);

            return $otherwise;
        }
    }

    private function reportPlugin(?string $plugin, string $message, ?Throwable $exception = null): void
    {
        $this->logger->error(\sprintf('%s: %s', $plugin !== null ? 'Plugin ' . $plugin : 'nuevo5', $message), ['plugin' => $plugin, 'exception' => $exception]);
    }

    private function beat(string $via, bool $finished, int $runs, int $rows): void
    {
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        if ($finished) {
            $this->connection->executeStatement(
                'UPDATE ' . self::WORKER_TABLE . ' SET finished_at = ?, runs = ?, `rows` = ? WHERE name = ?',
                [$now, $runs, $rows, $via]
            );

            return;
        }
        $this->connection->executeStatement(
            'INSERT INTO ' . self::WORKER_TABLE . ' (name, started_at, finished_at, runs, `rows`) VALUES (?, ?, NULL, 0, 0)
             ON DUPLICATE KEY UPDATE started_at = VALUES(started_at), finished_at = NULL, runs = 0, `rows` = 0',
            [$via, $now]
        );
    }
}
