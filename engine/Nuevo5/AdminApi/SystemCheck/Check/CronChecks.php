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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\Cron\CronAlertSettings;
use Nuevo5\AdminApi\SystemCheck\Cron\CronWatch;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;

/**
 * State of the cron jobs, always live.
 */
final class CronChecks implements SystemCheckProvider
{
    public const KEY = 'cron';

    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly CronWatch $watch,
        private readonly CronAlertSettings $settings,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        // A job that stays switched off on purpose must not keep the light yellow for ever
        yield new ListCheck(self::KEY, SystemCheck::GROUP_CRON, [['systeminfo', 'read']], $this->acknowledgements, $this->problems(...), live: true, listed: true, acknowledgeable: [CronWatch::DISABLED, CronWatch::FAILED]);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function problems(CheckContext $context): iterable
    {
        foreach ($this->watch->read($this->settings->read()['thresholdMinutes'], $context->now)['problems'] as $problem) {
            yield new CheckFinding(
                $problem['type'],
                match (true) {
                    $problem['type'] === CronWatch::NOT_SET_UP => Severity::Hint,
                    CronWatch::isSerious($problem['type']) => Severity::Error,
                    default => Severity::Warning,
                },
                $problem['type'] . ($problem['detail'] !== null ? '_' . $problem['detail'] : ''),
                $problem['jobId'],
                $problem['jobId'] > 0 ? RecordLabels::CRONJOB : null,
                params: ['since' => (string) CronStatus::time($problem['since']), 'jobs' => $problem['count']]
            );
        }
    }
}
