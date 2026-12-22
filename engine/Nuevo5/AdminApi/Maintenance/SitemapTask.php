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

use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Bundle\SitemapBundle\Exception\AlreadyLockedException;
use Shopware\Bundle\SitemapBundle\SitemapExporterInterface;
use Shopware\Bundle\SitemapBundle\SitemapLockInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Shop;
use Throwable;

/**
 * Generates the sitemap, one shop per step.
 */
class SitemapTask implements MaintenanceTask
{
    private const SHOP = 'shop';

    public function __construct(
        private readonly MaintenanceShops $shops,
        private readonly ModelManager $models,
        private readonly SitemapExporterInterface $exporter,
        private readonly SitemapLockInterface $lock,
    ) {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::SITEMAP;
    }

    public function stages(MaintenanceJob $job): array
    {
        return array_map(static fn (int $id): MaintenanceStage => new MaintenanceStage(self::SHOP, 1, $id), $this->shops->ids($job->shopId));
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        foreach ($this->models->getRepository(Shop::class)->getActiveShopsFixed() as $shop) {
            if ((int) $shop->getId() !== $stage->shopId) {
                continue;
            }
            try {
                $this->exporter->generate($shop);
            } catch (AlreadyLockedException) {
                throw new ProblemException(409, 'Conflict', 'The sitemap of this shop is generated elsewhere at the moment.', extensions: ['code' => 'sitemap_locked']);
            } catch (Throwable $exception) {
                // The exporter keeps its own lock after an error, up to a day
                $this->lock->unLock($shop);
                throw $exception;
            }
        }

        return MaintenanceStep::complete();
    }
}
