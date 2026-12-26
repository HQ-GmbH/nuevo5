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
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shops for the maintenance runs, and work in the name of one shop: the core reads settings, categories and texts of
 * the registered shop.
 */
class MaintenanceShops
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * Active shops, the given one or all, main shops first.
     *
     * @return list<int>
     */
    public function ids(?int $shopId = null): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_core_shops WHERE active = 1' . ($shopId !== null ? ' AND id = ?' : '') . ' ORDER BY `default` DESC, main_id IS NOT NULL, position, id',
            $shopId !== null ? [$shopId] : []
        ));
    }

    /**
     * With the settings a language shop takes over from its main shop.
     */
    public function get(int $shopId): ?Shop
    {
        return $this->models->getRepository(Shop::class)->getById($shopId);
    }

    /**
     * Afterwards the shop registered before (or the default shop) is back: the worker goes on with other work, e.g.
     * mails to customers.
     *
     * @template T
     *
     * @param callable(Shop): T $work
     *
     * @return T|null null if the shop does not exist any more
     */
    public function in(int $shopId, callable $work): mixed
    {
        $shop = $this->get($shopId);
        if ($shop === null) {
            return null;
        }
        $previous = $this->container->initialized('shop') ? (int) $this->container->get('shop')->getId() : null;
        $registration = $this->container->get(ShopRegistrationServiceInterface::class);
        $registration->registerShop($shop);
        try {
            return $work($shop);
        } finally {
            $before = ($previous !== null ? $this->get($previous) : null) ?? $this->models->getRepository(Shop::class)->getActiveDefault();
            $registration->registerShop($before);
            // Texts of the backend do not depend on a shop
            $this->container->get('snippets')->resetShop();
        }
    }

    public static function homePage(Shop $shop): string
    {
        $path = trim((string) $shop->getBaseUrl() !== '' ? (string) $shop->getBaseUrl() : (string) $shop->getBasePath(), '/');

        return ($shop->getSecure() ? 'https' : 'http') . '://' . $shop->getHost() . '/' . ($path !== '' ? $path . '/' : '');
    }

    /**
     * Hosts and further hosts of all shops, without port.
     *
     * @return list<string>
     */
    public function hosts(): array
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
