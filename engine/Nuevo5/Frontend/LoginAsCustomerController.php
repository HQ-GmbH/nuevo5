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

namespace Nuevo5\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Session_Namespace;
use Enlight_Controller_Action;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerException;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use Shopware\Components\CSRFTokenValidator;
use Shopware\Models\Shop\DetachedShop;
use Shopware_Components_Modules;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop side of "Log in as customer" (step C3a8): redeems the one-time link of the Admin API
 * (POST /admin-api/v1/customers/{id}/login-as) and signs the browser in as the customer, in the shop the link
 * was issued for. Address: {shop URL}/loginascustomer?customerId={id}&token={token}.
 *
 * Replaces Shopware_Controllers_Backend_Customer::performOrderAction()/performOrderRedirectAction() of the Ext JS
 * backend for the new backend. As there: the session starts anew, is marked as "Admin" (no HTTP cache, no
 * statistics) and the browser is sent to the start page of the shop. Unlike there, the password hash of the
 * customer is not used: the session is set up like sAdmin::loginUser() does after a successful login, with the event
 * "Shopware_Modules_Admin_Login_Successful" for plugins.
 */
class LoginAsCustomerController extends Enlight_Controller_Action
{
    private LoginAsCustomerService $service;

    public function __construct(LoginAsCustomerService $service)
    {
        $this->service = $service;
    }

    public function preDispatch(): void
    {
        $this->Front()->Plugins()->ViewRenderer()->setNoRender(true);
    }

    public function indexAction(): void
    {
        $response = $this->Response();
        $response->headers->set('Cache-Control', 'no-store, private');
        // The token is part of the address: it must not reach other sites or search engines
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        $request = $this->Request();
        $token = $request->getQuery('token');
        $customerId = $request->getQuery('customerId');
        /** @var DetachedShop $shop */
        $shop = $this->get('shop');
        $shopId = (int) $shop->getId();

        try {
            $grant = $this->service->redeem(
                \is_string($token) ? $token : '',
                \is_string($customerId) && ctype_digit($customerId) ? (int) $customerId : 0,
                $shopId
            );
            if (!$this->service->isAllowed($grant['userId'])) {
                throw new LoginAsCustomerException(LoginAsCustomerException::NOT_ALLOWED, $grant);
            }
            $customer = $this->service->findCustomer($grant['customerId']);
            // Same conditions as the login of the shop with sAdmin::sLogin(true) in the Ext JS backend
            if ($customer === null || !$customer['active'] || $customer['locked']) {
                throw new LoginAsCustomerException(LoginAsCustomerException::CUSTOMER_UNAVAILABLE, $grant);
            }
        } catch (LoginAsCustomerException $exception) {
            $grant = $exception->getGrant();
            $this->service->log('rejected (' . $exception->getReason() . ')', $grant['userId'] ?? null, $grant['customerId'] ?? null, $shopId, $request);
            $response->setStatusCode(Response::HTTP_FORBIDDEN);
            $response->headers->set('Content-Type', 'text/plain; charset=utf-8');
            $response->setContent("Der Anmeldelink ist ungültig oder abgelaufen. Bitte im Backend neu öffnen.\n"
                . "The sign-in link is invalid or has expired. Please open it again from the backend.\n");

            return;
        }

        $this->signIn($customer);
        $this->service->log('signed in', $grant['userId'], $grant['customerId'], $shopId, $request);

        // Start page of the shop (base URL of the shop or language shop), as in the Ext JS backend
        $this->redirect(rtrim((string) $request->getBaseUrl(), '/') . '/');
    }

    /**
     * @param array{id: int, number: string, email: string, active: bool, locked: bool, languageShopId: int, passwordChangeDate: string} $customer
     */
    private function signIn(array $customer): void
    {
        /** @var Enlight_Components_Session_Namespace $session */
        $session = $this->get('session');
        // A new session: nothing of an earlier visitor (other customer, basket) is carried over
        $session->clear();
        $session->migrate(true);
        $sessionId = $session->getId();
        $session->offsetSet('sessionId', $sessionId);
        $this->container->reset('sessionid');
        $this->container->set('sessionid', $sessionId);
        $session->set('Admin', true);

        $this->get(Connection::class)->executeStatement(
            'UPDATE s_user SET lastlogin = NOW(), sessionID = ? WHERE id = ?',
            [$sessionId, $customer['id']]
        );
        $session->offsetSet('sUserMail', $customer['email']);
        $session->offsetSet('sUserPasswordChangeDate', $customer['passwordChangeDate']);
        $session->offsetSet('sUserId', $customer['id']);

        /** @var Shopware_Components_Modules $modules */
        $modules = $this->get('modules');
        $admin = $modules->Admin();
        $user = $this->get(Connection::class)->fetchAssociative(
            'SELECT id, customergroup, password, encoder, password_change_date FROM s_user WHERE id = ?',
            [$customer['id']]
        ) ?: [];
        // As in sAdmin::loginUser(): "password" is the stored hash there
        $this->get('events')->notify(
            'Shopware_Modules_Admin_Login_Successful',
            ['subject' => $admin, 'email' => $customer['email'], 'password' => $user['password'] ?? '', 'user' => $user]
        );
        $admin->sCheckUser();
        $session->offsetSet('sNotesQuantity', $modules->Basket()->sCountNotes());

        $this->get(CSRFTokenValidator::class)->clearExistingCookie();
    }
}
