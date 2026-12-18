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

use Doctrine\Persistence\ObjectManager;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use Shopware_Components_Auth;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign-in and sign-out. Same check as the Ext JS backend (password encoder, lock after failed attempts,
 * inactive roles); the session is shared with it.
 */
final class AuthController
{
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly BackendSessionManager $sessionManager,
        private readonly UserPresenter $presenter,
    ) {
    }

    #[AdminRoute(path: '/auth/login', methods: ['POST'], name: 'auth.login', acl: AdminRoute::ACL_PUBLIC)]
    public function login(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $username = JsonBody::string($body, 'username');
        $password = JsonBody::string($body, 'password', 4096);
        $localeId = $body['localeId'] ?? null;

        $session = $this->sessionManager->start($request);

        /** @var Shopware_Components_Auth $auth */
        $auth = $this->container->get('auth');
        $result = $auth->login($username, $password);
        $identity = $auth->getIdentity();

        // One answer for unknown users, wrong passwords and locked accounts: nothing about which applies.
        if (!$result->isValid() || !$identity instanceof stdClass) {
            throw ProblemException::unauthorized('Sign-in failed. Check user name and password or try again later.');
        }

        /** @var ObjectManager $models */
        $models = $this->container->get('models');
        if (!empty($identity->roleID)) {
            $identity->role = $models->find(Role::class, $identity->roleID);
        }
        if (\is_int($localeId)) {
            $identity->locale = $models->find(Locale::class, $localeId);
        }
        if (!isset($identity->locale) && !empty($identity->localeID)) {
            $identity->locale = $models->find(Locale::class, $identity->localeID);
        }

        /** @var Shopware_Components_Acl $acl */
        $acl = $this->container->get('acl');
        $response = ResponseFactory::json($this->presenter->present(new AdminApiContext($identity, $session, $acl)));
        $this->sessionManager->addApiCookie($request, $response, $session->getId());
        $this->sessionManager->addLegacyBackendCookie($request, $response, $session->getId());

        return $response;
    }

    #[AdminRoute(path: '/auth/logout', methods: ['POST'], name: 'auth.logout', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function logout(Request $request, AdminApiContext $context): Response
    {
        if ($context->getIntegrationTokenId() !== null) {
            throw ProblemException::forbidden('An access token has no session to end; revoke the token instead.');
        }
        /** @var Shopware_Components_Auth $auth */
        $auth = $this->container->get('auth');
        $auth->clearIdentity();
        $context->getSession()?->invalidate();

        $response = ResponseFactory::noContent();
        $this->sessionManager->clearCookies($request, $response);

        return $response;
    }
}
