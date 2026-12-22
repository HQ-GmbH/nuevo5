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

namespace Nuevo5\AdminApi\Theme;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * A change that visitors see: writes to the database and compiles the theme of the affected shops in one transaction.
 * If a theme cannot be compiled, everything is rolled back and the shop keeps the design it has.
 */
class ThemeChange
{
    /**
     * Not CacheCleaner::THEME: it would give the files just compiled a new time stamp
     */
    private const CACHES = [CacheCleaner::CONFIG, CacheCleaner::TEMPLATE, CacheCleaner::HTTP];

    private const SECONDS = 600;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ThemeWarmUp $warmUp,
        private readonly CacheCleaner $caches,
        private readonly LoggerInterface $logger,
        private readonly string $rootDirectory,
    ) {
    }

    /**
     * @param Closure(): list<int> $change saves; returns the main shops whose theme has to be compiled
     * @param bool                 $caches false: the caches stay unless a design was compiled
     *
     * @return array{compiledShopIds: list<int>, cachesCleared: bool}
     */
    public function run(Closure $change, bool $caches = true): array
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(self::SECONDS);
        }
        $this->connection->beginTransaction();
        try {
            $shopIds = $change();
            foreach ($shopIds as $shopId) {
                $this->compile($shopId);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            // The entities still have the values that were not saved
            $this->models->clear();
            throw $exception;
        }

        return ['compiledShopIds' => $shopIds, 'cachesCleared' => (!$caches && $shopIds === []) || $this->clearCaches()];
    }

    /**
     * Pages and templates made with the former design; false: the user has to clear the caches.
     */
    public function clearCaches(): bool
    {
        $result = $this->caches->clear(self::CACHES);

        return $result !== null && $result['failed'] === [];
    }

    private function compile(int $shopId): void
    {
        try {
            $this->warmUp->compile($shopId);
        } catch (ThemeWarmUpBusyException $exception) {
            throw ThemeProblem::conflict('busy', 'Another process compiles a theme. Try again in a minute.', [], $exception);
        } catch (Throwable $exception) {
            $this->logger->error('The theme of a shop could not be compiled, the change was not saved.', ['shopId' => $shopId, 'exception' => $exception]);
            throw ThemeProblem::unprocessable('compile_failed', 'The theme could not be compiled. Nothing was changed, the shop keeps its design.', [
                'reason' => ThemeProblem::reason($exception, $this->rootDirectory),
                'shopId' => $shopId,
            ], $exception);
        }
    }
}
