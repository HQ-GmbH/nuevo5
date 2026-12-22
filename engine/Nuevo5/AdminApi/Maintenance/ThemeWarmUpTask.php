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

use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use Nuevo5\AdminApi\Theme\ThemeWarmUpBusyException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compiles the themes, one shop per step. A theme with an error does not hold up the others.
 */
class ThemeWarmUpTask implements MaintenanceTask, MaintenanceCleanup
{
    private const THEME = 'theme';
    private const REFRESH = 'refresh';

    public function __construct(
        private readonly ThemeWarmUp $themes,
        private readonly CacheCleaner $caches,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::THEME;
    }

    public function stages(MaintenanceJob $job): array
    {
        $shops = array_values(array_filter($this->themes->shops(), static fn (int $id): bool => $job->shopId === null || $id === $job->shopId));
        if ($shops === []) {
            return [];
        }

        // The pages in the HTTP cache name the old files
        return [
            ...array_map(static fn (int $id): MaintenanceStage => new MaintenanceStage(self::THEME, 1, $id), $shops),
            new MaintenanceStage(self::REFRESH, 1),
        ];
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        if ($stage->name === self::REFRESH) {
            PageCache::clear($this->caches);

            return MaintenanceStep::complete();
        }
        $shopId = (int) $stage->shopId;
        try {
            $this->themes->compile($shopId);
        } catch (ThemeWarmUpBusyException) {
            throw new ProblemException(409, 'Conflict', 'Another process compiles a theme.', extensions: ['code' => 'busy']);
        } catch (Throwable $exception) {
            $this->logger->error('Compiling the theme of a shop failed.', ['shop' => $shopId, 'exception' => $exception]);

            return new MaintenanceStep(0, 1, true, failed: 1, failedShops: [$shopId]);
        }

        return MaintenanceStep::complete();
    }

    public function cleanUp(): void
    {
        $this->caches->clear([CacheCleaner::HTTP]);
    }
}
