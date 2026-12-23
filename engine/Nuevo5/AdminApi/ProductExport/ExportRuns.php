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

namespace Nuevo5\AdminApi\ProductExport;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Generates the file of a product export in the background (table s_nuevo5_product_export_runs, migration 3222). The
 * core writes the file in one piece, so a run has one step. An error of the export ends the run with its reason.
 */
class ExportRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'product_export';
    public const TABLE = 's_nuevo5_product_export_runs';

    private const CREATE_LOCK = 'nuevo5_product_export_new';
    private const KEEP_DAYS = 30;

    /**
     * Starts of a worker without a result, before the run is given up
     */
    private const MAX_ATTEMPTS = 3;

    public function __construct(private readonly Connection $connection, private readonly ExportEngine $engine, private readonly ExportDetails $details)
    {
    }

    /**
     * Id of the open run of the export, a new one if there is none.
     */
    public function create(int $exportId): int
    {
        $reason = ExportEngine::obstacle($this->details->row($exportId));
        if ($reason !== null) {
            throw new ProblemException(409, 'Conflict', 'There is no file to generate.', extensions: ['code' => $reason]);
        }
        $locked = ShopLock::acquire($this->connection, self::CREATE_LOCK, 5);
        try {
            $open = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . " WHERE export_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1", [$exportId]);
            if ($open !== false) {
                // Also continues one that stopped after an error
                $this->connection->update(self::TABLE, ['background' => 1, 'background_error' => null, 'attempts' => 0], ['id' => (int) $open]);

                return (int) $open;
            }
            $this->connection->executeStatement(
                'DELETE FROM ' . self::TABLE . " WHERE status <> 'open' AND finished_at < ?",
                [(new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s')]
            );
            $this->connection->insert(self::TABLE, ['export_id' => $exportId, 'status' => 'open', 'background' => 1, 'created_at' => self::now()]);

            return (int) $this->connection->lastInsertId();
        } finally {
            if ($locked) {
                ShopLock::release($this->connection, self::CREATE_LOCK);
            }
        }
    }

    /**
     * The old file stays. A run at work stops with the next articles.
     */
    public function cancel(int $exportId, int $runId): void
    {
        if ($this->connection->fetchOne('SELECT 1 FROM ' . self::TABLE . ' WHERE id = ? AND export_id = ?', [$runId, $exportId]) === false) {
            throw ProblemException::notFound('Unknown run.');
        }
        $this->finish($runId, 'cancelled');
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return ['open'];
    }

    public function workStep(int $runId, string $status): int
    {
        $run = $this->connection->fetchAssociative('SELECT export_id, status, attempts FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);
        if ($run === false || $run['status'] !== 'open') {
            throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
        }
        if ((int) $run['attempts'] >= self::MAX_ATTEMPTS) {
            // Each time the whole worker ended, and the runs of the other modules with it
            $this->fail($runId, new ExportFailure(ExportFailure::CRASHED));

            return 1;
        }
        $this->connection->update(self::TABLE, ['attempts' => (int) $run['attempts'] + 1], ['id' => $runId]);
        try {
            $articles = $this->engine->generate((int) $run['export_id'], function (int $done, int $total) use ($runId): void {
                $this->connection->update(self::TABLE, ['done' => $done, 'total' => $total], ['id' => $runId]);
                if ($this->runStatus($runId) !== 'open') {
                    throw new ExportFailure(ExportFailure::CANCELLED);
                }
            });
            $this->finish($runId, 'done', ['done' => $articles, 'total' => $articles]);
        } catch (ExportFailure $failure) {
            if ($failure->reason !== ExportFailure::CANCELLED) {
                $this->fail($runId, $failure);
            }
        } catch (ProblemException $exception) {
            // Busy: the worker was not ended
            $this->connection->update(self::TABLE, ['attempts' => (int) $run['attempts']], ['id' => $runId]);
            throw $exception;
        }

        return 1;
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => 'open'],
            $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open' ORDER BY id LIMIT " . max(1, $limit))
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " WHERE background = 1 AND status = 'open'");
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $status !== false ? (string) $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->connection->update(self::TABLE, ['background' => 0, 'background_error' => $reason], ['id' => $runId]);
    }

    public function runRights(): array
    {
        return [[ExportDetails::RESOURCE, 'read'], [ExportDetails::RESOURCE, 'generate']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);
        if ($run === false) {
            return null;
        }
        $error = \is_string($run['error']) ? json_decode($run['error'], true) : null;

        return RunProgress::ofRow($run, (int) $run['done'], (int) $run['total'], $run['status'] !== 'open', ['exportId' => (int) $run['export_id'], 'error' => $error]);
    }

    private function fail(int $runId, ExportFailure $failure): void
    {
        // Without details about the own filter: not everybody who sees the run may read it
        $error = ['reason' => $failure->reason, 'templateError' => $failure->templateError?->toArray()];
        $this->finish($runId, 'failed', ['error' => json_encode($error, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE)]);
    }

    /**
     * Leaves a run alone that is finished already, e.g. cancelled meanwhile.
     *
     * @param array{done?: int, total?: int, error?: string} $values
     */
    private function finish(int $runId, string $status, array $values = []): void
    {
        $this->connection->update(self::TABLE, ['status' => $status, 'background' => 0, 'background_error' => null, 'finished_at' => self::now()] + $values, ['id' => $runId, 'status' => 'open']);
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
