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

namespace Nuevo5\AdminApi\Cronjob;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Cron\CronjobRuns;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Reads the cron jobs with their state and changes them without disturbing a run (docs/backend/system-info.md).
 *
 * A job without end time is running or hanging; {@see CronjobRuns} tells which. Times are stored in the time zone of
 * PHP, as the cron manager does.
 *
 * @phpstan-type CronjobRow array{id: int, name: string, action: string, data: string, next: string|null, start: string|null, end: string|null, interval: int, active: bool, disableOnError: bool, informTemplate: string, informMail: string, pluginId: int|null, pluginName: string|null, pluginLabel: string|null, working: bool, runEnded: bool}
 */
class CronjobRepository
{
    public const STATE_INACTIVE = 'inactive';
    public const STATE_RUNNING = 'running';
    public const STATE_STUCK = 'stuck';
    public const STATE_UNCLEAR = 'unclear';
    public const STATE_FAILED = 'failed';
    public const STATE_DUE = 'due';
    public const STATE_WAITING = 'waiting';

    public const EVENT_PREFIX = 'Shopware_CronJob_';

    /**
     * SQL of the switch as the shop acts on it. The cron manager never starts a job without end time, and none without
     * next time. If the job has never started either, no run hangs: it was delivered switched off (e.g. deleting the
     * accounts of guests), although the column "active" says 1. The classic module shows it as switched off as well.
     */
    public const ACTIVE = 'IF(IF(c.`end` IS NULL, c.`start`, c.`next`) IS NULL, 0, c.active)';

    /**
     * Jobs of the shop although they carry the plugin id 0 of the jobs created by hand: two of the installation, and the
     * background processing after it was missing and created again.
     */
    public const CORE_ACTIONS = ['cleanupcancelledbaskets', 'cleanupguestcustomers', 'nuevo5backgroundruns'];

    /**
     * The installation delivers jobs with a start on 16 October 2010. No shop has run them then.
     */
    private const DELIVERED_START = '2010-10-16 23:59:59';

    /**
     * Seconds a change waits for the end of a short run, e.g. of the background processing.
     */
    private const WAIT = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function query(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'c.id',
                'c.name',
                'c.action',
                'c.data',
                'c.`next` AS next_run',
                'c.`start` AS last_start',
                'c.`end` AS last_end',
                'c.`interval` AS run_interval',
                self::ACTIVE . ' AS active',
                'c.disable_on_error',
                'c.inform_template',
                'c.inform_mail',
                'c.pluginID AS plugin_id',
                'p.name AS plugin_name',
                'p.label AS plugin_label',
                '(c.`end` IS NULL AND ' . CronjobRuns::workingSql('c.id') . ') AS working',
                '(c.`end` IS NULL AND (c.`start` IS NULL OR r.started_at = c.`start`)) AS run_ended'
            )
            ->from('s_crontab', 'c')
            ->leftJoin('c', 's_core_plugins', 'p', 'p.id = c.pluginID')
            ->leftJoin('c', CronjobRuns::TABLE, 'r', 'r.cronjob_id = c.id');
    }

    /**
     * @return CronjobRow
     */
    public function find(int $id): array
    {
        $row = $this->query()->where('c.id = :id')->setParameter('id', $id)->executeQuery()->fetchAssociative();
        if ($row === false) {
            throw ProblemException::notFound('Unknown cron job.');
        }

        return self::row($row);
    }

    /**
     * @param array<string, mixed> $row row of query()
     *
     * @return CronjobRow
     */
    public static function row(array $row): array
    {
        $working = (int) $row['working'] === 1;
        $start = self::text($row['last_start']);
        $end = self::text($row['last_end']);
        // The end stays: without it the job would count as interrupted
        if ($start !== null && $end !== null && $start <= self::DELIVERED_START) {
            $start = null;
        }

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'action' => (string) $row['action'],
            'data' => (string) $row['data'],
            'next' => self::text($row['next_run']),
            'start' => $start,
            'end' => $end,
            'interval' => (int) $row['run_interval'],
            'active' => (int) $row['active'] === 1,
            'disableOnError' => (int) $row['disable_on_error'] === 1,
            'informTemplate' => (string) $row['inform_template'],
            'informMail' => (string) $row['inform_mail'],
            'pluginId' => $row['plugin_id'] !== null ? (int) $row['plugin_id'] : null,
            'pluginName' => self::text($row['plugin_name']),
            'pluginLabel' => self::text($row['plugin_label']),
            'working' => $working,
            'runEnded' => !$working && (int) $row['run_ended'] === 1,
        ];
    }

    /**
     * @param CronjobRow $row
     */
    public static function state(array $row): string
    {
        if ($row['working']) {
            return self::STATE_RUNNING;
        }
        if (!$row['active']) {
            return self::STATE_INACTIVE;
        }
        if ($row['end'] === null) {
            return $row['runEnded'] ? self::STATE_STUCK : self::STATE_UNCLEAR;
        }
        if (self::error($row['data']) !== null) {
            return self::STATE_FAILED;
        }

        return strtotime((string) $row['next']) <= time() ? self::STATE_DUE : self::STATE_WAITING;
    }

    /**
     * Result of the last run; classes are never restored.
     */
    public static function result(string $data): mixed
    {
        return $data !== '' ? @unserialize($data, ['allowed_classes' => false]) : null;
    }

    public static function error(string $data): ?string
    {
        $result = self::result($data);

        return \is_array($result) && \is_string($result['error'] ?? null) && $result['error'] !== '' ? $result['error'] : null;
    }

    /**
     * Event the cron manager calls for an action: "article_stock" is "Shopware_CronJob_ArticleStock".
     */
    public static function event(string $action): string
    {
        if (str_starts_with($action, 'Shopware_')) {
            return $action;
        }

        return self::EVENT_PREFIX . str_replace(' ', '', ucwords(str_replace('_', ' ', $action)));
    }

    /**
     * "core", "plugin" or "own" (created by hand).
     *
     * @param CronjobRow $row
     */
    public static function origin(array $row): string
    {
        if ($row['pluginId'] === null || \in_array(strtolower(substr(self::event($row['action']), \strlen(self::EVENT_PREFIX))), self::CORE_ACTIONS, true)) {
            return 'core';
        }

        return $row['pluginId'] === 0 ? 'own' : 'plugin';
    }

    /**
     * Jobs of the shop and of installed plugins stay: the shop or the plugin would miss them.
     *
     * @param CronjobRow $row
     */
    public static function isDeletable(array $row): bool
    {
        return match (self::origin($row)) {
            'own' => true,
            'plugin' => $row['pluginName'] === null,
            default => false,
        };
    }

    /**
     * Id of another job with the same event, null if there is none.
     */
    public function idOfEvent(string $action, ?int $exceptId = null): ?int
    {
        $event = strtolower(self::event($action));
        foreach ($this->connection->fetchAllKeyValue('SELECT id, action FROM s_crontab') as $id => $stored) {
            if ((int) $id !== $exceptId && strtolower(self::event((string) $stored)) === $event) {
                return (int) $id;
            }
        }

        return null;
    }

    /**
     * Changes a job in one transaction while no run of it can start: a run writes back all columns at its end.
     * 409 with the code "running" if it works for longer.
     *
     * @template T
     *
     * @param Closure(CronjobRow): T $change
     *
     * @return T
     */
    public function change(int $id, Closure $change): mixed
    {
        $this->find($id);
        $lock = CronjobRuns::lockName($id);
        if (!ShopLock::acquire($this->connection, $lock, self::WAIT)) {
            throw new ProblemException(409, 'Conflict', 'The cron job is running right now.', 'about:blank', [], null, ['code' => 'running']);
        }
        try {
            return $this->connection->transactional(function () use ($id, $change): mixed {
                if ($this->connection->fetchOne('SELECT id FROM s_crontab WHERE id = ? FOR UPDATE', [$id]) === false) {
                    throw ProblemException::notFound('Unknown cron job.');
                }
                // The lock is held by this connection, not by a run
                $row = $this->find($id);
                $row['runEnded'] = $row['end'] === null && ($row['runEnded'] || $this->isNoteOf($id, $row['start']));
                $row['working'] = false;

                return $change($row);
            });
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    private function isNoteOf(int $id, ?string $start): bool
    {
        return $start === null || $this->connection->fetchOne('SELECT started_at FROM ' . CronjobRuns::TABLE . ' WHERE cronjob_id = ?', [$id]) === $start;
    }

    private static function text(mixed $value): ?string
    {
        return $value !== null ? (string) $value : null;
    }
}
