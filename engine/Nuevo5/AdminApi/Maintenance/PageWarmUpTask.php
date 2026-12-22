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
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Shopware\Components\HttpCache\UrlProviderFactoryInterface;
use Shopware\Components\Routing\Context;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;

/**
 * Calls the pages of the shops once, so that they are in the HTTP cache before the first visitor comes. The addresses
 * come from the providers of the core and of plugins ("shopware_cache_warmer.url_provider").
 *
 * Options: "kinds" (names of the providers), "clearFirst" (empties the HTTP cache before), "concurrency".
 */
class PageWarmUpTask implements MaintenanceTask
{
    /**
     * Pages called at the same time
     */
    public const CONCURRENCY = 2;
    public const MAX_CONCURRENCY = 10;

    private const CLEAR = 'clear';
    private const CHECK = 'check';

    public function __construct(
        private readonly Connection $connection,
        private readonly MaintenanceShops $shops,
        private readonly UrlProviderFactoryInterface $providers,
        private readonly Shopware_Components_Config $config,
        private readonly Enlight_Event_EventManager $events,
        private readonly CacheCleaner $caches,
        private readonly PageRequests $requests,
    ) {
    }

    /**
     * Names of all kinds of pages, also those of plugins.
     *
     * @return list<string>
     */
    public function kinds(): array
    {
        $names = [];
        foreach ($this->providers->getAllProviders() as $provider) {
            $names[] = (string) $provider->getName();
        }

        return $names;
    }

    /**
     * Number of pages per kind of all active shops or of one.
     *
     * @param list<string> $kinds
     *
     * @return array<string, int>
     */
    public function counts(?int $shopId, array $kinds): array
    {
        $sum = array_fill_keys($kinds, 0);
        foreach ($this->shops->ids($shopId) as $id) {
            foreach ($this->countsOf($id, $kinds) as $kind => $count) {
                $sum[$kind] += $count;
            }
        }

        return $sum;
    }

    public function supports(string $kind): bool
    {
        return $kind === MaintenanceKind::PAGES;
    }

    public function stages(MaintenanceJob $job): array
    {
        $kinds = array_values(array_intersect($this->kinds(), \is_array($job->options['kinds'] ?? null) ? $job->options['kinds'] : []));
        $shopIds = $this->shops->ids($job->shopId);
        // First whether the server reaches the shops: the cache is not emptied for nothing
        $stages = array_map(static fn (int $id): MaintenanceStage => new MaintenanceStage(self::CHECK, 1, $id), $shopIds);
        if ($stages !== [] && ($job->options['clearFirst'] ?? false) === true) {
            $stages[] = new MaintenanceStage(self::CLEAR, 1);
        }
        foreach ($shopIds as $shopId) {
            foreach ($this->countsOf($shopId, $kinds) as $kind => $count) {
                if ($count > 0) {
                    $stages[] = new MaintenanceStage($kind, $count, $shopId);
                }
            }
        }

        return $stages;
    }

    public function work(MaintenanceJob $job, MaintenanceStage $stage, int $position): MaintenanceStep
    {
        if ($stage->name === self::CLEAR) {
            $this->caches->clear([CacheCleaner::HTTP]);

            return MaintenanceStep::complete();
        }
        $shop = $this->shops->get((int) $stage->shopId);
        if ($shop === null || ($stage->name !== self::CHECK && !\in_array($stage->name, $this->kinds(), true))) {
            // Shop deleted or plugin switched off in the meantime
            return MaintenanceStep::complete($stage->total);
        }
        $languageShopId = $this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND main_id IS NOT NULL', [$stage->shopId]) !== false ? $stage->shopId : null;
        if ($stage->name === self::CHECK) {
            $this->requests->check(self::homePage($shop), $this->hosts(), $languageShopId);

            return MaintenanceStep::complete();
        }

        $concurrency = max(1, min(self::MAX_CONCURRENCY, (int) ($job->options['concurrency'] ?? self::CONCURRENCY)));
        $limit = $concurrency * 5;
        $urls = array_values(array_filter(
            $this->providers->getProvider($stage->name)->getUrls(Context::createFromShop($shop, $this->config), $limit, $position),
            static fn (mixed $url): bool => \is_string($url) && $url !== ''
        ));
        $failed = $this->requests->warmUp($urls, $this->hosts(), $languageShopId, $concurrency);
        $next = $position + $limit;

        return new MaintenanceStep($next, min($limit, max(0, $stage->total - $position)), $next >= $stage->total, $failed);
    }

    /**
     * @param list<string> $kinds
     *
     * @return array<string, int>
     */
    private function countsOf(int $shopId, array $kinds): array
    {
        $shop = $this->shops->get($shopId);
        if ($shop === null) {
            return [];
        }
        $context = Context::createFromShop($shop, $this->config);
        $counts = [];
        foreach ($this->providers->getAllProviders() as $provider) {
            $name = (string) $provider->getName();
            $counts[$name] = \in_array($name, $kinds, true) ? (int) $provider->getCount($context) : 0;
        }
        $counts['all'] = array_sum($counts);
        $counts = $this->events->filter('Shopware_Controllers_Performance_filterCounts', $counts);

        return array_map(static fn (mixed $count): int => max(0, (int) $count), array_intersect_key(\is_array($counts) ? $counts : [], array_flip($kinds)));
    }

    private static function homePage(Shop $shop): string
    {
        $path = trim((string) $shop->getBaseUrl() !== '' ? (string) $shop->getBaseUrl() : (string) $shop->getBasePath(), '/');

        return ($shop->getSecure() ? 'https' : 'http') . '://' . $shop->getHost() . '/' . ($path !== '' ? $path . '/' : '');
    }

    /**
     * Hosts and further hosts of all shops, without port.
     *
     * @return list<string>
     */
    private function hosts(): array
    {
        $hosts = [];
        foreach ($this->connection->fetchAllAssociative('SELECT host, hosts FROM s_core_shops') as $row) {
            foreach ([(string) $row['host'], ...explode("\n", (string) $row['hosts'])] as $host) {
                $host = strtolower((string) preg_replace('/:\d+$/', '', trim($host)));
                if ($host !== '') {
                    $hosts[$host] = true;
                }
            }
        }

        return array_map('strval', array_keys($hosts));
    }
}
