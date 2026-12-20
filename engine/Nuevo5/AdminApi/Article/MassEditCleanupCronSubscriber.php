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

namespace Nuevo5\AdminApi\Article;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;

/**
 * Cron job "Nuevo5MassEditCleanup" (daily, migration 3121): deletes runs of the mass editing older than the
 * retention period of the basic settings ({@see MassEditRunCleaner}).
 */
final class MassEditCleanupCronSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Nuevo5MassEditCleanup';

    public function __construct(private readonly MassEditRunCleaner $cleaner)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'run'];
    }

    /**
     * @return array{days: int, found: int, deleted: int, busy: int, skipped: int}
     */
    public function run(Enlight_Event_EventArgs $args): array
    {
        return $this->cleaner->cleanup($this->cleaner->retentionDays());
    }
}
