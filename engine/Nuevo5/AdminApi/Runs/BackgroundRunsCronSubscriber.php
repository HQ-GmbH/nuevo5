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

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;

/**
 * Cron job "Nuevo5BackgroundRuns" (every minute, migration 3181): continues the runs handed to the background for
 * the working time of the basic setting "nuevo5BackgroundRunsCronSeconds" ({@see BackgroundRuns}).
 */
final class BackgroundRunsCronSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5BackgroundRuns';

    public function __construct(private readonly BackgroundRuns $runs)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{busy: bool, runs: int, rows: int, stopped: ?string}
     */
    public function run(Enlight_Event_EventArgs $args): array
    {
        return $this->runs->work($this->runs->cronSeconds(), BackgroundRuns::VIA_CRON);
    }
}
