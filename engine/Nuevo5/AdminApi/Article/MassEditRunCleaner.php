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
use DateTimeInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware_Components_Config;

/**
 * Deletes old runs of the mass editing with their backups (step C3c12, decision of the project lead 19.12.2026).
 *
 * The retention period is the basic setting "nuevo5MassEditRetentionDays" (form "Mehrfachänderung", default 90
 * days, 0 = never). Deleted are runs that are finished ("done"), restored ("restored") or still open ("open") and
 * whose last state change (finished_at, otherwise created_at) is older than the period. Runs being restored
 * ("restoring") stay, because their backup is still needed, and so does a run that a request is working on at this
 * moment (lock of {@see ArticleMassEditController}, "busy"). Used by the cron job "Nuevo5MassEditCleanup" and the
 * console command "nuevo5:mass-edit:cleanup".
 */
final class MassEditRunCleaner
{
    public const CONFIG = 'nuevo5MassEditRetentionDays';

    public const DEFAULT_DAYS = 90;

    public const MAX_DAYS = 36500;

    /**
     * Also the runs of the article import whose test run was not followed by an import ("checking", "checked").
     */
    public const STATUSES = ['open', 'done', 'restored', 'checking', 'checked'];

    /**
     * Rows deleted per statement, so that a large run does not hold one long transaction.
     */
    private const ITEM_CHUNK = 5000;

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Retention period of the basic setting; invalid values count as the default.
     */
    public function retentionDays(): int
    {
        return self::normalizeDays($this->config->get(self::CONFIG, self::DEFAULT_DAYS));
    }

    public static function normalizeDays(mixed $value): int
    {
        if (\is_string($value)) {
            $value = trim($value);
        }
        if (\is_int($value) || (\is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1)) {
            $days = (int) $value;
        } elseif (\is_float($value) && $value >= 0 && $value <= self::MAX_DAYS && floor($value) === $value) {
            $days = (int) $value;
        } else {
            return self::DEFAULT_DAYS;
        }
        if ($days < 0) {
            return self::DEFAULT_DAYS;
        }

        return min($days, self::MAX_DAYS);
    }

    /**
     * Runs whose last state change is before this point are deleted; null when deleting is off (0 days).
     */
    public static function cutoff(int $days, DateTimeInterface $now): ?DateTimeImmutable
    {
        if ($days <= 0) {
            return null;
        }

        return DateTimeImmutable::createFromInterface($now)->modify(\sprintf('-%d days', min($days, self::MAX_DAYS)));
    }

    /**
     * Runs that would be deleted, oldest first; "busy" marks runs a request is working on right now.
     *
     * @return list<array{id: int, status: string, userName: string, createdAt: string, finishedAt: string|null, total: int, busy: bool}>
     */
    public function candidates(int $days, ?DateTimeInterface $now = null): array
    {
        $cutoff = self::cutoff($days, $now ?? new DateTimeImmutable());
        if ($cutoff === null) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, status, user_name, created_at, finished_at, total, IS_USED_LOCK(' . \sprintf(ShopLock::NAME, 'CONCAT(:prefix, id)') . ') IS NOT NULL AS busy'
            . ' FROM ' . ArticleMassEditController::RUNS
            . ' WHERE status IN (:statuses) AND COALESCE(finished_at, created_at) < :cutoff ORDER BY id',
            ['prefix' => ArticleMassEditController::LOCK_PREFIX, 'statuses' => self::STATUSES, 'cutoff' => $cutoff->format('Y-m-d H:i:s')],
            ['statuses' => ArrayParameterType::STRING]
        );

        $runs = [];
        foreach ($rows as $row) {
            $runs[] = [
                'id' => (int) $row['id'],
                'status' => (string) $row['status'],
                'userName' => (string) $row['user_name'],
                'createdAt' => (string) $row['created_at'],
                'finishedAt' => $row['finished_at'] === null ? null : (string) $row['finished_at'],
                'total' => (int) $row['total'],
                'busy' => (bool) $row['busy'],
            ];
        }

        return $runs;
    }

    /**
     * Deletes the runs older than the retention period with their rows and backups.
     *
     * "busy": runs a request was working on (tried again next time); "skipped": runs whose state changed meanwhile.
     *
     * @return array{days: int, found: int, deleted: int, busy: int, skipped: int}
     */
    public function cleanup(int $days, ?DateTimeInterface $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $cutoff = self::cutoff($days, $now);
        $result = ['days' => max(0, $days), 'found' => 0, 'deleted' => 0, 'busy' => 0, 'skipped' => 0];
        if ($cutoff === null) {
            return $result;
        }

        foreach ($this->candidates($days, $now) as $run) {
            ++$result['found'];
            ++$result[$this->deleteRun($run['id'], $cutoff)];
        }

        if ($result['deleted'] > 0 || $result['busy'] > 0) {
            $this->logger->info('Mass edit: old runs deleted after the retention period', $result);
        }

        return $result;
    }

    /**
     * Deletes one run while holding its lock: "busy" if a request is working on it, "skipped" if its state changed
     * in the meantime (e.g. continued or being restored), otherwise "deleted".
     *
     * @return 'deleted'|'busy'|'skipped'
     */
    private function deleteRun(int $runId, DateTimeImmutable $cutoff): string
    {
        $lock = ArticleMassEditController::LOCK_PREFIX . $runId;
        if (!ShopLock::acquire($this->connection, $lock)) {
            return 'busy';
        }
        try {
            $still = $this->connection->fetchOne(
                'SELECT id FROM ' . ArticleMassEditController::RUNS
                . ' WHERE id = :id AND status IN (:statuses) AND COALESCE(finished_at, created_at) < :cutoff',
                ['id' => $runId, 'statuses' => self::STATUSES, 'cutoff' => $cutoff->format('Y-m-d H:i:s')],
                ['statuses' => ArrayParameterType::STRING]
            );
            if ($still === false) {
                return 'skipped';
            }
            do {
                $removed = (int) $this->connection->executeStatement(
                    'DELETE FROM ' . ArticleMassEditController::ITEMS . ' WHERE run_id = ? LIMIT ' . self::ITEM_CHUNK,
                    [$runId]
                );
            } while ($removed >= self::ITEM_CHUNK);
            $this->connection->delete(ArticleMassEditController::RUNS, ['id' => $runId]);

            return 'deleted';
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }
}
