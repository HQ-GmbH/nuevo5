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

namespace Nuevo5\AdminApi\Order;

use DateTimeImmutable;
use Enlight\Event\SubscriberInterface;
use Nuevo5\AdminApi\Article\MassEditRunCleaner;

/**
 * Deletes old runs of the batch processing after the daily cron job of the mass editing "Nuevo5MassEditCleanup", with
 * its retention period (basic setting "nuevo5MassEditRetentionDays", 0 = never). Orders, documents and mails stay.
 */
final class OrderBatchCleanupSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Nuevo5MassEditCleanup';

    public function __construct(
        private readonly OrderBatchRuns $runs,
        private readonly MassEditRunCleaner $cleaner,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanup'];
    }

    public function cleanup(): int
    {
        $cutoff = MassEditRunCleaner::cutoff($this->cleaner->retentionDays(), new DateTimeImmutable());

        return $cutoff === null ? 0 : $this->runs->cleanup($cutoff);
    }
}
