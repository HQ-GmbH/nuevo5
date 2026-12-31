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

namespace Nuevo5\AdminApi\SystemCheck\Cron;

use DateTimeImmutable;
use Nuevo5\AdminApi\Cronjob\CronjobRepository;
use Nuevo5\AdminApi\Cronjob\CronjobTitles;
use Nuevo5\AdminApi\Cronjob\CronStatus;

/**
 * What is wrong with the cron jobs: nothing starts any more, or single jobs hang, fail or never get their turn.
 *
 * @phpstan-import-type CronjobRow from CronjobRepository
 *
 * @phpstan-type Problem array{key: string, type: string, jobId: int, jobName: array{de: string, en: string}|null, detail: string|null, since: string|null, count: int}
 */
class CronWatch
{
    /**
     * Due jobs, and nothing starts any more
     */
    public const CRON = 'cron';

    /**
     * Due jobs, and none has ever started: the server does not call them yet, e.g. in a new shop
     */
    public const NOT_SET_UP = 'not_set_up';

    /**
     * A job has been working for hours
     */
    public const LONG = 'long';

    /**
     * Others start, some never do
     */
    public const STARVING = 'starving';

    /**
     * The process of a job ended without finishing it
     */
    public const STUCK = 'stuck';

    /**
     * Switched off by the shop after an error
     */
    public const DISABLED = 'disabled';

    /**
     * The last run ended with an error
     */
    public const FAILED = 'failed';

    /**
     * Mass editing, import and export do not continue; detail: why (CronStatus)
     */
    public const BACKGROUND = 'background';

    /**
     * A process that hangs but lives keeps its lock and would count as working for ever.
     */
    private const LONG_SECONDS = 21600;

    public function __construct(
        private readonly CronjobRepository $cronjobs,
        private readonly CronStatus $status,
    ) {
    }

    /**
     * @return array{problems: list<Problem>, working: list<int>} working: ids of the jobs that work right now
     */
    public function read(int $thresholdMinutes, DateTimeImmutable $now): array
    {
        $jobs = array_map(CronjobRepository::row(...), $this->cronjobs->query()->orderBy('c.id')->executeQuery()->fetchAllAssociative());

        return self::find($jobs, $this->status->read()['background'], $thresholdMinutes * 60, $now->getTimestamp());
    }

    /**
     * @param list<CronjobRow>                                  $jobs
     * @param array{problem: string|null, jobId: int|null, ...} $background CronStatus::read()
     *
     * @return array{problems: list<Problem>, working: list<int>}
     */
    public static function find(array $jobs, array $background, int $threshold, int $now): array
    {
        $problems = $working = $late = [];
        $lastStart = null;
        $busy = false;
        $hanging = [];
        foreach ($jobs as $job) {
            $lastStart = max($lastStart, $job['start']);
            $state = CronjobRepository::state($job);
            if ($state === CronjobRepository::STATE_RUNNING) {
                $working[] = $job['id'];
                if ($job['start'] !== null && strtotime($job['start']) < $now - self::LONG_SECONDS) {
                    $problems[] = self::ofJob(self::LONG, $job);
                } else {
                    $busy = true;
                }
                continue;
            }
            if ($state === CronjobRepository::STATE_INACTIVE) {
                // Jobs switched off by hand have no error or do not have the option
                if ($job['disableOnError'] && CronjobRepository::error($job['data']) !== null) {
                    $problems[] = self::ofJob(self::DISABLED, $job);
                }
                continue;
            }
            if ($state === CronjobRepository::STATE_STUCK || $state === CronjobRepository::STATE_UNCLEAR) {
                $problems[] = self::ofJob(self::STUCK, $job);
                $hanging[] = $job['id'];
                continue;
            }
            if ($state === CronjobRepository::STATE_FAILED) {
                $problems[] = self::ofJob(self::FAILED, $job);
            }
            if ($job['next'] !== null && strtotime($job['next']) < $now - $threshold) {
                $late[] = $job['next'];
            }
        }

        $reason = $background['problem'];
        // Everything that waits only waits for the setup
        $missing = $lastStart === null && ($late !== [] || $reason === 'not_running');
        $halted = false;
        if ($missing) {
            array_unshift($problems, self::general(self::NOT_SET_UP, null, null, max(1, \count($late))));
        } elseif ($late !== []) {
            $halted = !$busy && strtotime((string) $lastStart) < $now - $threshold;
            array_unshift($problems, $halted
                ? self::general(self::CRON, null, $lastStart, \count($late))
                : self::general(self::STARVING, null, min($late), \count($late)));
        }
        // Not another problem, only its consequence
        $known = (($halted || $missing) && $reason === 'not_running') || ($reason === 'blocked' && \in_array($background['jobId'], $hanging, true));
        if ($reason !== null && !$known) {
            $problems[] = self::general(self::BACKGROUND, $reason, null, 1);
        }

        return ['problems' => $problems, 'working' => $working];
    }

    /**
     * Nothing or an important part stands still; everything else concerns single jobs or the setup of a new shop.
     */
    public static function isSerious(string $type): bool
    {
        return $type === self::CRON || $type === self::BACKGROUND;
    }

    /**
     * @param CronjobRow $job
     *
     * @return Problem
     */
    private static function ofJob(string $type, array $job): array
    {
        // As in the list of the cron jobs
        $name = ['de' => CronjobTitles::title($job, 'de'), 'en' => CronjobTitles::title($job, 'en')];

        return ['key' => $type . '-' . $job['id'], 'type' => $type, 'jobId' => $job['id'], 'jobName' => $name, 'detail' => null, 'since' => $job['start'], 'count' => 1];
    }

    /**
     * @return Problem
     */
    private static function general(string $type, ?string $detail, ?string $since, int $count): array
    {
        return ['key' => $type, 'type' => $type, 'jobId' => 0, 'jobName' => null, 'detail' => $detail, 'since' => $since, 'count' => $count];
    }
}
