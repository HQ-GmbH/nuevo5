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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\SearchSettings\SearchIndexRuns;
use Nuevo5\Components\Dbal\ShopLock;

/**
 * Kinds of maintenance runs, who may start them and the lock that keeps a run and the cron job of the same work apart.
 */
final class MaintenanceKind
{
    public const SEO = 'seo';
    public const SITEMAP = 'sitemap';
    public const TOPSELLER = 'topseller';
    public const SIMILAR = 'similar-shown';
    public const ALSO_BOUGHT = 'also-bought';
    public const PAGES = 'http-warmup';
    public const THEME = 'theme-warmup';
    public const CATEGORIES = 'categories';
    public const IMAGES = 'image-files';

    /**
     * Started on the page "Setup" only ({@see \Nuevo5\AdminApi\Setup\DemoDataSetup}), so not part of ALL
     */
    public const DEMO_DATA = 'demo-data';

    public const ALL = [self::SEO, self::SITEMAP, self::TOPSELLER, self::SIMILAR, self::ALSO_BOUGHT, self::PAGES, self::THEME, self::CATEGORIES, self::IMAGES];

    /**
     * Kinds that work on all shops or on one
     */
    public const PER_SHOP = [self::SEO, self::SITEMAP, self::PAGES, self::THEME];

    /**
     * Rebuilt by {@see SearchIndexRuns}, has a lock here as well
     */
    public const SEARCH = 'search';

    /**
     * One of these is enough to start a run, as in the classic module: whoever may clear caches may fill them again.
     *
     * @return non-empty-list<array{0: string, 1: string}>
     */
    public static function rights(string $kind): array
    {
        return match ($kind) {
            self::PAGES => [['performance', 'update'], ['performance', 'clear']],
            self::THEME => [['performance', 'update'], ...CacheCleaner::RIGHTS],
            default => [['performance', 'update']],
        };
    }

    public static function lock(string $kind): string
    {
        return $kind === self::SEARCH ? SearchIndexRuns::LOCK : 'nuevo5_maintenance_' . $kind;
    }

    /**
     * For the cron jobs: does the work unless a run does the same at the moment.
     *
     * @param callable(): void $work
     *
     * @return bool false if a run is at work
     */
    public static function whileFree(Connection $connection, string $kind, callable $work): bool
    {
        if (!ShopLock::acquire($connection, self::lock($kind))) {
            return false;
        }
        try {
            $work();
        } finally {
            ShopLock::release($connection, self::lock($kind));
        }

        return true;
    }
}
