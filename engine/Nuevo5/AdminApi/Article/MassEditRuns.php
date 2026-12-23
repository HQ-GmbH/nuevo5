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

namespace Nuevo5\AdminApi\Article;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use JsonException;
use Nuevo5\AdminApi\Controller\ArticleMassEditController as Runs;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\PluginSdk\Internal\RunOrigin;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * Steps of the runs of the mass editing (C3c12): changing and restoring rows, for the Admin API (POST …/step,
 * …/restore) and the background worker ({@see \Nuevo5\AdminApi\Runs\BackgroundRuns}). Moved from
 * {@see Runs} without a change of behaviour.
 */
final class MassEditRuns implements BackgroundRunHandler, RunProgressProvider
{
    public const TYPE = 'mass_edit';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ArticleMassEditor $editor,
        private readonly LoggerInterface $logger,
        private readonly RunOrigin $origin,
    ) {
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return ['open', 'restoring'];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->origin->during($runId, fn (): int => $status === 'restoring' ? $this->restore($runId, Runs::DEFAULT_STEP) : $this->step($runId, Runs::DEFAULT_STEP));
    }

    public function runRights(): array
    {
        return [['articlelist', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . Runs::RUNS . ' WHERE id = ? AND type = ?', [$runId, self::TYPE]);
        if ($run === false) {
            return null;
        }
        $counts = array_map(intval(...), $this->connection->fetchAllKeyValue('SELECT state, COUNT(*) FROM ' . Runs::ITEMS . ' WHERE run_id = ? GROUP BY state', [$runId]));
        $result = [
            'changed' => $counts[Runs::STATE_DONE] ?? 0,
            'unchanged' => $counts[Runs::STATE_UNCHANGED] ?? 0,
            'failed' => $counts[Runs::STATE_FAILED] ?? 0,
            'restored' => $counts[Runs::STATE_RESTORED] ?? 0,
            'restoreFailed' => $counts[Runs::STATE_RESTORE_FAILED] ?? 0,
        ];
        $total = (int) $run['total'];
        $done = $total - ($counts[Runs::STATE_OPEN] ?? 0);
        if ($run['status'] === 'restoring') {
            // Restoring goes over the changed rows only
            $done = $result['restored'] + $result['restoreFailed'];
            $total = $done + $result['changed'];
        }

        return RunProgress::ofRow($run, $done, $total, !\in_array($run['status'], $this->workingStatuses(), true), $result);
    }

    /**
     * One step of a run: changes the next $limit open rows.
     *
     * @return int rows worked on
     */
    public function step(int $runId, int $limit): int
    {
        return $this->locked($runId, function () use ($runId, $limit): int {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw self::conflict('The run is finished or being restored.', 'closed');
            }
            try {
                $operations = $this->editor->checkOperations(json_decode((string) $run['operations'], true, 64, JSON_THROW_ON_ERROR));
            } catch (ProblemException|JsonException) {
                // e.g. a free text field or a manufacturer was deleted in the meantime
                throw self::conflict('The changes of the run are no longer valid.', 'operations_invalid');
            }

            $items = $this->connection->fetchAllAssociative(
                'SELECT position, variant_id, article_first FROM ' . Runs::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, Runs::STATE_OPEN]
            );
            foreach ($items as $item) {
                try {
                    $result = $this->editor->apply((int) $item['variant_id'], (int) $item['article_first'] === 1, $operations);
                } catch (Throwable $exception) {
                    $this->logger->error('Mass editing of articles: a row could not be saved.', ['run' => $runId, 'variant' => (int) $item['variant_id'], 'exception' => $exception]);
                    $result = ['state' => 'failed', 'backup' => null, 'errors' => [['field' => '', 'code' => 'error']], 'warnings' => []];
                }
                $this->connection->update(Runs::ITEMS, [
                    'state' => match ($result['state']) {
                        'done' => Runs::STATE_DONE,
                        'unchanged' => Runs::STATE_UNCHANGED,
                        default => Runs::STATE_FAILED,
                    },
                    'backup' => $result['backup'] !== null ? self::json($result['backup']) : null,
                    'errors' => $result['errors'] !== [] ? self::json($result['errors']) : null,
                    'warnings' => $result['warnings'] !== [] ? self::json($result['warnings']) : null,
                ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                if (!$this->models->isOpen()) {
                    // The entity manager is closed after a database error; the next request continues
                    break;
                }
            }
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . Runs::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, Runs::STATE_OPEN]) === 0) {
                $this->finish($runId, 'done');
            }

            return \count($items);
        });
    }

    /**
     * One step of restoring: writes back the values before the change of the next $limit changed rows, the last
     * changed row first.
     *
     * @return int rows worked on
     */
    public function restore(int $runId, int $limit): int
    {
        return $this->locked($runId, function () use ($runId, $limit): int {
            $run = $this->run($runId);
            if ($run['status'] === 'restored') {
                throw self::conflict('The run is restored already.', 'restored');
            }
            if ($run['status'] !== 'restoring') {
                $this->connection->update(Runs::RUNS, ['status' => 'restoring', 'finished_at' => null], ['id' => $runId]);
            }
            $items = $this->connection->fetchAllAssociative(
                'SELECT position, variant_id, backup FROM ' . Runs::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position DESC LIMIT ' . $limit,
                [$runId, Runs::STATE_DONE]
            );
            foreach ($items as $item) {
                $backup = self::decode($item['backup']);
                try {
                    $errors = $this->editor->restore((int) $item['variant_id'], $backup);
                } catch (Throwable $exception) {
                    $this->logger->error('Mass editing of articles: a row could not be restored.', ['run' => $runId, 'variant' => (int) $item['variant_id'], 'exception' => $exception]);
                    $errors = [['field' => '', 'code' => 'error']];
                }
                $this->connection->update(Runs::ITEMS, [
                    'state' => $errors === [] ? Runs::STATE_RESTORED : Runs::STATE_RESTORE_FAILED,
                    'errors' => $errors !== [] ? self::json($errors) : null,
                ], ['run_id' => $runId, 'position' => (int) $item['position']]);
                if (!$this->models->isOpen()) {
                    break;
                }
            }
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . Runs::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, Runs::STATE_DONE]) === 0) {
                $this->finish($runId, 'restored');
            }

            return \count($items);
        });
    }

    /**
     * Hands a run to the background worker: "step" continues an open run, "restore" starts or continues restoring.
     */
    public function background(int $runId, string $kind): void
    {
        $this->locked($runId, function () use ($runId, $kind): bool {
            $run = $this->run($runId);
            if ($kind === 'step') {
                if ($run['status'] !== 'open') {
                    throw self::conflict('The run is finished or being restored.', 'closed');
                }
                $this->connection->update(Runs::RUNS, ['background' => 1, 'background_error' => null], ['id' => $runId]);

                return true;
            }
            if ($run['status'] === 'restored') {
                throw self::conflict('The run is restored already.', 'restored');
            }
            // Status first and in the same statement: the worker never sees "background" with the old status
            $this->connection->update(Runs::RUNS, ['status' => 'restoring', 'finished_at' => null, 'background' => 1, 'background_error' => null], ['id' => $runId]);

            return true;
        });
    }

    /**
     * Runs $work while holding the lock of the run (one request at a time per run).
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function locked(int $runId, callable $work): mixed
    {
        $name = Runs::LOCK_PREFIX . $runId;
        if (!ShopLock::acquire($this->connection, $name)) {
            throw self::conflict('The run is being worked on by another request.', 'busy');
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, $name);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function run(int $id): array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . Runs::RUNS . ' WHERE id = ? AND type = ?', [$id, self::TYPE]);
        if ($run === false) {
            throw ProblemException::notFound('Unknown run.');
        }

        return $run;
    }

    private function finish(int $runId, string $status): void
    {
        $this->connection->update(Runs::RUNS, ['status' => $status, 'finished_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s')], ['id' => $runId]);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function conflict(string $detail, string $code, array $extra = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extra);
    }

    /**
     * @param array<mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(mixed $value): array
    {
        if (!\is_string($value) || $value === '') {
            return [];
        }
        $data = json_decode($value, true);

        return \is_array($data) ? $data : [];
    }
}
