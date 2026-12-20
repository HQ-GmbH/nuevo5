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

namespace Nuevo5\AdminApi\ImportExport;

use Enlight\Event\SubscriberInterface;

/**
 * Deletes old files of the article import and export (uploads and exports older than a day, exports whose run was
 * deleted) after the daily cron job of the mass editing "Nuevo5MassEditCleanup", which deletes the old runs
 * ({@see \Nuevo5\AdminApi\Article\MassEditRunCleaner}).
 */
final class ImportExportCleanupSubscriber implements SubscriberInterface
{
    public const EVENT = 'Shopware_CronJob_Finished_Shopware_CronJob_Nuevo5MassEditCleanup';

    public function __construct(
        private readonly ImportExportFiles $files,
        private readonly RunStore $store,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'cleanup'];
    }

    public function cleanup(): int
    {
        return $this->files->cleanup($this->store->exists(...));
    }
}
