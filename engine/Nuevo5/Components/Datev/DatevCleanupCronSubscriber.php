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

namespace Nuevo5\Components\Datev;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;

/**
 * Cron job "Nuevo5DatevCleanup" (daily, migration 3190): deletes runs of the DATEV export older than the retention
 * period of the DATEV settings ({@see DatevRuns::cleanup()}). Successful final exports are kept.
 */
final class DatevCleanupCronSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5DatevCleanup';

    public function __construct(private readonly DatevRuns $runs)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{deleted: int}
     */
    public function run(Enlight_Event_EventArgs $args): array
    {
        return ['deleted' => \count($this->runs->cleanup())];
    }
}
