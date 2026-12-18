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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;

/**
 * "Log in as customer" (step C3a8, docs/BACKEND-ARCHITEKTUR.md), "Perform order" in the Ext JS backend: issues a
 * one-time link into the shop of the customer ({@see LoginAsCustomerService}). The new backend opens it in a new tab.
 *
 * Privilege customer/perform_order, as the button of the Ext JS backend. Only for signed-in backend users with a
 * session (and therefore with CSRF token), not for integrations with an access token.
 */
final class CustomerLoginController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly LoginAsCustomerService $service,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * Shop like the Ext JS backend: the language shop of the customer (s_user.language), which must be active.
     * 409 with code "inactive" or "locked" if the shop would refuse the login, "shop_inactive" without active shop.
     *
     * @return array{url: string, expiresIn: int, shop: array{id: int, name: string}}
     */
    #[AdminRoute(path: '/customers/{id}/login-as', methods: ['POST'], name: 'customers.login_as', acl: 'customer:perform_order', requirements: self::ID)]
    public function loginAs(Request $request, AdminApiContext $context): array
    {
        $identity = $context->getIdentity();
        $userId = (int) ($identity->id ?? 0);
        if ($context->getIntegrationTokenId() !== null || $context->getSession() === null || $userId < 1) {
            throw ProblemException::forbidden('Only signed-in backend users can log in as a customer.');
        }

        $customerId = (int) $request->attributes->get('id');
        $customer = $this->service->findCustomer($customerId);
        if ($customer === null) {
            throw ProblemException::notFound('Unknown customer.');
        }
        if (!$customer['active']) {
            throw self::conflict('The customer account is inactive.', 'inactive');
        }
        if ($customer['locked']) {
            throw self::conflict('The customer account is locked after failed logins.', 'locked');
        }

        /** @var ShopRepository $shops */
        $shops = $this->models->getRepository(Shop::class);
        $shop = $shops->getActiveById($customer['languageShopId']);
        if ($shop === null) {
            throw self::conflict('The shop of the customer is inactive.', 'shop_inactive');
        }

        $token = $this->service->issue($userId, $customerId, (int) $shop->getId());
        $this->service->log('link issued', $userId, $customerId, (int) $shop->getId(), $request);

        return [
            'url' => self::shopUrl($shop, $request) . '/loginascustomer?' . http_build_query(['customerId' => $customerId, 'token' => $token]),
            'expiresIn' => LoginAsCustomerService::TTL,
            'shop' => ['id' => (int) $shop->getId(), 'name' => (string) $shop->getName()],
        ];
    }

    /**
     * Base URL of the shop or language shop without trailing slash; the host of the request if the shop has none
     * (as Shopware_Controllers_Backend_Customer::performOrderAction()).
     */
    private static function shopUrl(Shop $shop, Request $request): string
    {
        $host = (string) $shop->getHost();
        $origin = $host !== ''
            ? ($shop->getSecure() ? 'https://' : 'http://') . $host
            : $request->getSchemeAndHttpHost();

        return $origin . rtrim((string) $shop->getBaseUrl(), '/');
    }

    private static function conflict(string $detail, string $code): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code]);
    }
}
