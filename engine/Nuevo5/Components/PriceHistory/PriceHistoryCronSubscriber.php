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

namespace Nuevo5\Components\PriceHistory;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;

/**
 * Cron job "Nuevo5PriceHistory": records price changes that bypassed the models and deletes old history rows.
 */
class PriceHistoryCronSubscriber implements SubscriberInterface
{
    public function __construct(private readonly PriceHistorySynchronizer $synchronizer)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return ['Shopware_CronJob_Nuevo5PriceHistory' => 'run'];
    }

    public function run(Enlight_Event_EventArgs $args): bool
    {
        $this->synchronizer->sync();
        $this->synchronizer->cleanup();

        return true;
    }
}
