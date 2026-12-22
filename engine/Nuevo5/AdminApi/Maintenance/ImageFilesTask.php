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

namespace Nuevo5\AdminApi\Maintenance;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\ImageCheck\MissingImages;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;

/**
 * Looks for the original file of every picture that belongs to an article. The result is in s_nuevo5_missing_media.
 */
class ImageFilesTask implements MaintenanceTask
{
    public const STAGE = 'images';
    public const STAGE_CLEANUP = 'cleanup';

    private const BATCH = 500;

    /**
     * Seconds per step: a storage in the network answers slowly
     */
    private const TIME = 5.0;

    private const USED = 'EXISTS (SELECT 1 FROM s_articles_img i WHERE i.media_id = m.id)';

    /**
     * @param Closure(): MediaServiceInterface $mediaService
     */
    public function __construct(private readonly Connection $connection, private readonly Closure $mediaService)
    {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::IMAGES;
    }

    public function stages(MaintenanceJob $job): array
    {
        return [
            new MaintenanceStage(self::STAGE, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media m WHERE ' . self::USED)),
            new MaintenanceStage(self::STAGE_CLEANUP, 1),
        ];
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        if ($stage->name === self::STAGE_CLEANUP) {
            // Pictures that were deleted or belong to no article any more
            $this->connection->executeStatement('DELETE FROM ' . MissingImages::TABLE . ' WHERE checked_at < ?', [$job->startedAt]);

            return MaintenanceStep::complete();
        }
        $media = $this->connection->fetchAllKeyValue('SELECT m.id, m.path FROM s_media m WHERE m.id > ? AND ' . self::USED . ' ORDER BY m.id LIMIT ' . self::BATCH, [$position]);
        $service = ($this->mediaService)();
        $end = microtime(true) + self::TIME;
        $now = date('Y-m-d H:i:s');
        $done = 0;
        foreach ($media as $id => $path) {
            if ($done > 0 && microtime(true) >= $end) {
                return new MaintenanceStep($position, $done, false);
            }
            if ((string) $path !== '' && $service->has((string) $path)) {
                $this->connection->delete(MissingImages::TABLE, ['media_id' => (int) $id]);
            } else {
                $this->connection->executeStatement('REPLACE INTO ' . MissingImages::TABLE . ' (media_id, checked_at) VALUES (?, ?)', [(int) $id, $now]);
            }
            $position = (int) $id;
            ++$done;
        }

        return new MaintenanceStep($position, $done, \count($media) < self::BATCH);
    }
}
