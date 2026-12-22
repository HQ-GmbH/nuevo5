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

namespace Nuevo5\AdminApi\SearchSettings;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunProgressProvider;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchIndexerInterface;

/**
 * Rebuilds the search index in the background (table s_nuevo5_search_index_runs, migration 3203). The indexer works in
 * one piece, so a run has one step.
 */
class SearchIndexRuns implements OwnTableRunHandler, RunProgressProvider
{
    public const TYPE = 'search_index';
    public const TABLE = 's_nuevo5_search_index_runs';

    private const LOCK = 'nuevo5_search_index';
    private const CREATE_LOCK = 'nuevo5_search_index_new';
    private const KEEP_DAYS = 30;

    /**
     * @param Closure(): SearchIndexerInterface $indexer
     */
    public function __construct(private readonly Connection $connection, private readonly Closure $indexer)
    {
    }

    /**
     * Id of the run that rebuilds the index: a waiting one if there is any, so that the same work is not queued twice.
     * One at work has perhaps read the search fields already, so a new one follows it.
     */
    public function create(): int
    {
        $locked = ShopLock::acquire($this->connection, self::CREATE_LOCK, 5);
        try {
            $open = $this->openRun();
            if ($open !== null && !($this->isWorking() && $this->openCount() === 1)) {
                // Also continues one that stopped after an error
                $this->connection->update(self::TABLE, ['background' => 1, 'background_error' => null], ['id' => $open]);

                return $open;
            }
            $this->connection->executeStatement(
                'DELETE FROM ' . self::TABLE . " WHERE status = 'done' AND finished_at < ?",
                [(new DateTimeImmutable('-' . self::KEEP_DAYS . ' days'))->format('Y-m-d H:i:s')]
            );
            $this->connection->insert(self::TABLE, ['status' => 'open', 'background' => 1, 'created_at' => self::now()]);

            return (int) $this->connection->lastInsertId();
        } finally {
            if ($locked) {
                ShopLock::release($this->connection, self::CREATE_LOCK);
            }
        }
    }

    public function openRun(): ?int
    {
        $id = $this->connection->fetchOne('SELECT id FROM ' . self::TABLE . " WHERE status = 'open' ORDER BY id DESC LIMIT 1");

        return $id !== false ? (int) $id : null;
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
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            throw new ProblemException(409, 'Conflict', 'Another process rebuilds the search index.', extensions: ['code' => 'busy']);
        }
        try {
            if ($this->runStatus($runId) !== 'open') {
                throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
            }
            ($this->indexer)()->build();
            $this->connection->update(self::TABLE, ['status' => 'done', 'background' => 0, 'finished_at' => self::now()], ['id' => $runId]);

            return 1;
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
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
        return [['config', 'read'], ['performance', 'read']];
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);
        $finished = $run !== false && $run['status'] !== 'open';

        return $run !== false ? RunProgress::ofRow($run, $finished ? 1 : 0, 1, $finished) : null;
    }

    private function openCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . " WHERE status = 'open'");
    }

    /**
     * Whether the index is being built at the moment.
     */
    private function isWorking(): bool
    {
        if (!ShopLock::acquire($this->connection, self::LOCK)) {
            return true;
        }
        ShopLock::release($this->connection, self::LOCK);

        return false;
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
