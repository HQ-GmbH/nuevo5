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

use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\BackgroundRunsCronSubscriber;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use Shopware_Components_Config;

/**
 * Whether the server calls the cron jobs of the shop, and how to set it up.
 */
class CronStatus
{
    /**
     * A due job may wait this long, e.g. for a longer one before it.
     */
    private const OVERDUE_SECONDS = 900;

    public function __construct(
        private readonly CronjobRepository $cronjobs,
        private readonly BackgroundRuns $backgroundRuns,
        private readonly WebserverProtectionCheck $webserver,
        private readonly Shopware_Components_Config $config,
        private readonly string $rootDir,
    ) {
    }

    /**
     * @return array{command: string, phpVersion: string, url: string|null, urlProtected: bool, lastStartAt: string|null, overdue: int, blocked: int, background: array{problem: string|null, jobId: int|null, lastStartedAt: string|null, via: string|null, pending: int}}
     */
    public function read(): array
    {
        $jobs = array_map(CronjobRepository::row(...), $this->cronjobs->query()->executeQuery()->fetchAllAssociative());
        $overdue = $blocked = 0;
        $lastStart = null;
        $backgroundJob = null;
        foreach ($jobs as $job) {
            $state = CronjobRepository::state($job);
            $lastStart = max($lastStart, $job['start']);
            if (\in_array($state, [CronjobRepository::STATE_STUCK, CronjobRepository::STATE_UNCLEAR], true)) {
                ++$blocked;
            } elseif ($job['active'] && $job['end'] !== null && $job['next'] !== null && strtotime($job['next']) < time() - self::OVERDUE_SECONDS) {
                ++$overdue;
            }
            if (strcasecmp(CronjobRepository::event($job['action']), BackgroundRunsCronSubscriber::EVENT) === 0) {
                $backgroundJob = $job;
            }
        }
        $background = $this->backgroundRuns->status();
        $baseUrl = $this->webserver->baseUrl();

        return [
            'command' => '* * * * * cd ' . escapeshellarg($this->rootDir) . ' && php bin/console sw:cron:run >/dev/null 2>&1',
            'phpVersion' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'url' => $baseUrl !== null ? $baseUrl . '/backend/cron' : null,
            'urlProtected' => (string) $this->config->get('cronSecureAllowedKey') !== '' || (string) $this->config->get('cronSecureAllowedIp') !== '' || (bool) $this->config->get('cronSecureByAccount'),
            'lastStartAt' => self::time($lastStart),
            'overdue' => $overdue,
            'blocked' => $blocked,
            'background' => [
                'problem' => $this->backgroundProblem($backgroundJob, $background['lastStartedAt']),
                'jobId' => $backgroundJob['id'] ?? null,
                'lastStartedAt' => $background['lastStartedAt'],
                'via' => $background['via'],
                'pending' => $background['pending'],
            ],
        ];
    }

    public static function time(?string $stored): ?string
    {
        $time = $stored !== null ? date_create_immutable($stored) : false;

        return $time !== false ? $time->format(DATE_ATOM) : null;
    }

    /**
     * Null while the background processing works, by the cron job or by the console worker.
     *
     * @param array<string, mixed>|null $job
     */
    private function backgroundProblem(?array $job, ?string $lastStartedAt): ?string
    {
        $limit = time() - max(BackgroundRuns::STALE_SECONDS, 3 * (int) ($job['interval'] ?? 0));
        if ($lastStartedAt !== null && strtotime($lastStartedAt) >= $limit) {
            return null;
        }
        if ($job === null) {
            return 'missing';
        }
        if ($job['working']) {
            return null;
        }
        if (!$job['active']) {
            return 'inactive';
        }

        return $job['end'] === null ? 'blocked' : 'not_running';
    }
}
