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

use Enlight\Event\SubscriberInterface;

/**
 * Cron job "Nuevo5CronWatch" (every 15 minutes, migration 3210). It notices single jobs that hang or fail, but not that
 * nothing starts any more: that takes the command nuevo5:cron:check or a monitoring from outside.
 */
final class CronWatchSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5CronWatch';

    public function __construct(private readonly CronAlert $alert)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{problems: int, mail: string|null}
     */
    public function run(): array
    {
        $result = $this->alert->run(CronAlert::VIA_CRON);

        return ['problems' => \count($result['problems']), 'mail' => $result['mail']];
    }
}
