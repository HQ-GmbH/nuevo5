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

namespace Nuevo5\AdminApi\Newsletter;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Routing\RouterInterface;
use Shopware\Models\Shop\Shop;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Work in the name of the shop and the customer group of a newsletter, which decide on addresses, texts and prices.
 * Afterwards everything is as before: the session also belongs to the user's own visit to the shop, and the background
 * worker goes on with other work.
 */
class NewsletterShop
{
    private const SESSION = ['sUserGroup', 'sUserGroupData'];

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly MaintenanceShops $shops,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(Shop, array<string, mixed>): T $work gets the shop and the row of the customer group
     *
     * @return T|null null if the shop does not exist
     */
    public function in(int $shopId, string $customerGroup, callable $work): mixed
    {
        $context = $this->container->get(ContextServiceInterface::class);
        $config = $this->container->get('config');
        $attach = $config->offsetGet('DontAttachSession');
        try {
            return $this->shops->in($shopId, function (Shop $shop) use ($customerGroup, $work, $context): mixed {
                $session = $this->container->get('session');
                $router = $this->container->get(RouterInterface::class);
                $before = [];
                foreach (self::SESSION as $key) {
                    $before[$key] = $session->offsetExists($key) ? $session->offsetGet($key) : null;
                }
                $module = $router->getContext()->getGlobalParam('module');
                $group = $this->connection->fetchAssociative('SELECT * FROM s_core_customergroups WHERE groupkey = ?', [$customerGroup]) ?: [];
                try {
                    $session->offsetSet('sUserGroup', $customerGroup);
                    $session->offsetSet('sUserGroupData', $group);
                    $router->getContext()->setGlobalParam('module', 'frontend');
                    $context->initializeShopContext();

                    return $work($shop, $group);
                } finally {
                    foreach ($before as $key => $value) {
                        if ($value === null) {
                            $session->offsetUnset($key);
                        } else {
                            $session->offsetSet($key, $value);
                        }
                    }
                    $router->getContext()->setGlobalParam('module', $module);
                }
            });
        } finally {
            $config->offsetSet('DontAttachSession', $attach);
            $context->initializeShopContext();
        }
    }
}
