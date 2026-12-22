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

namespace Nuevo5\AdminApi\ListExport;

use Enlight\Event\SubscriberInterface;

/**
 * Deletes list exports older than a day after the cron job of the background processing (every minute), so that
 * files with personal data do not stay longer than announced.
 */
final class ListExportCleanupSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Nuevo5BackgroundRuns';

    public function __construct(private readonly ListExportRuns $exports)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanup'];
    }

    public function cleanup(): int
    {
        return $this->exports->cleanup();
    }
}
