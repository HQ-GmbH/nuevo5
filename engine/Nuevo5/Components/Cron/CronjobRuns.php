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

namespace Nuevo5\Components\Cron;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Notes about the runs of the cron jobs: while a job works, its connection holds a lock, and the table names the start
 * of the run that holds it. The database releases the lock as soon as the process ends, whatever the reason.
 *
 * A job without end time has therefore
 * - a working process if the lock is held,
 * - no process any more if the lock is free and the note belongs to exactly this start,
 * - an unknown state in all other cases, e.g. a run from before the update or without the lock.
 */
final class CronjobRuns
{
    public const TABLE = 's_nuevo5_cronjob_runs';

    /**
     * Jobs that may start again by themselves after their process has ended: the background processing goes on with each
     * run where it stopped, and takes out a run that ends it again and again. Other jobs could repeat work, e.g. mails;
     * they wait for the release in the backend. The cron manager stores the long form of the action.
     */
    public const REPEATABLE = ['Nuevo5BackgroundRuns', 'Shopware_CronJob_Nuevo5BackgroundRuns'];

    /**
     * Seconds a starting job waits for a change in the backend that holds the lock for a moment.
     */
    private const WAIT = 3;

    public static function lockName(int $id): string
    {
        return 'cronjob_' . $id;
    }

    /**
     * SQL condition: a process works on the job right now.
     *
     * @param string $id SQL expression of the job id, e.g. "c.id"
     */
    public static function workingSql(string $id): string
    {
        return 'IS_USED_LOCK(' . sprintf(ShopLock::NAME, "CONCAT('cronjob_', " . $id . ')') . ') IS NOT NULL';
    }

    /**
     * True if this connection holds the lock of the job from now on.
     */
    public static function start(Connection $connection, int $id): bool
    {
        if (!ShopLock::acquire($connection, self::lockName($id), self::WAIT)) {
            // Another process works on the same job: neither of the two runs may count as ended later
            $connection->delete(self::TABLE, ['cronjob_id' => $id]);

            return false;
        }
        $connection->executeStatement(
            'REPLACE INTO ' . self::TABLE . ' (cronjob_id, started_at, finished_at) SELECT id, `start`, NULL FROM s_crontab WHERE id = ?',
            [$id]
        );

        return true;
    }

    /**
     * Releases the repeatable jobs whose process has provably ended without an end time (memory, time limit, killed).
     */
    public static function releaseEnded(Connection $connection): void
    {
        $ended = $connection->fetchAllAssociative(
            'SELECT c.id, c.`start` AS started_at FROM s_crontab c INNER JOIN ' . self::TABLE . ' r ON r.cronjob_id = c.id AND r.started_at = c.`start`
             WHERE c.action IN (?, ?) AND c.active = 1 AND c.`end` IS NULL AND NOT (' . self::workingSql('c.id') . ')',
            self::REPEATABLE
        );
        foreach ($ended as $job) {
            // The start again: another cron process may have released and started the job meanwhile
            $connection->executeStatement(
                'UPDATE s_crontab SET `end` = ? WHERE id = ? AND `start` = ? AND `end` IS NULL',
                [date('Y-m-d H:i:s'), $job['id'], $job['started_at']]
            );
        }
    }

    public static function finish(Connection $connection, int $id): void
    {
        try {
            $connection->update(self::TABLE, ['finished_at' => date('Y-m-d H:i:s')], ['cronjob_id' => $id]);
        } finally {
            ShopLock::release($connection, self::lockName($id));
        }
    }
}
