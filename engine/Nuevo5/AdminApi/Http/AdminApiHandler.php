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

namespace Nuevo5\AdminApi\Http;

use Enlight_Components_Session_Namespace;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\CsrfToken;
use Psr\Log\LoggerInterface;
use Shopware_Components_Acl;
use Shopware_Components_Auth;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * Entry point of the Admin API: matching, sign-in check, CSRF, ACL, controller call, error format.
 * Called by Shopware\Kernel::handle() for requests below the Admin API path, before Enlight.
 */
final class AdminApiHandler
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private ?RouteCollection $routes = null;

    /**
     * @var array<class-string, object>
     */
    private array $controllers = [];

    /**
     * @param iterable<object> $controllers services tagged "nuevo5.admin_api.controller"
     */
    public function __construct(
        iterable $controllers,
        private readonly ContainerInterface $container,
        private readonly AdminPaths $paths,
        private readonly BackendSessionManager $sessionManager,
        private readonly LoggerInterface $logger,
    ) {
        foreach ($controllers as $controller) {
            $this->controllers[$controller::class] = $controller;
        }
    }

    public function getRoutes(): RouteCollection
    {
        return $this->routes ??= RouteLoader::load(array_values($this->controllers));
    }

    public function handle(Request $request): Response
    {
        $session = null;
        try {
            $path = $this->paths->stripApiPrefix($request->getPathInfo());
            $parameters = $this->match($request, $path);
            $acl = (string) $parameters[RouteLoader::ATTR_ACL];
            $request->attributes->add($parameters);

            $unsafe = !\in_array($request->getMethod(), self::SAFE_METHODS, true);
            if ($unsafe) {
                $this->checkOrigin($request);
            }

            $identity = null;
            if ($acl !== AdminRoute::ACL_PUBLIC) {
                [$session, $identity] = $this->authenticate($request);
                if ($unsafe) {
                    CsrfToken::check($session, $request);
                }
            }

            $context = new AdminApiContext($identity, $session, $this->container->get('acl'));
            if ($acl !== AdminRoute::ACL_PUBLIC && $acl !== AdminRoute::ACL_AUTHENTICATED) {
                [$resource, $privilege] = explode(':', $acl, 2);
                if (!$context->isAllowed($resource, $privilege)) {
                    throw ProblemException::forbidden('Your role does not have the privilege for this request.');
                }
            }

            $controller = $this->controllers[$parameters[RouteLoader::ATTR_CONTROLLER]] ?? null;
            if ($controller === null) {
                throw ProblemException::notFound();
            }
            $result = $controller->{$parameters[RouteLoader::ATTR_METHOD]}($request, $context);

            $response = $result instanceof Response ? ResponseFactory::secure($result) : ResponseFactory::json((array) $result);
        } catch (ProblemException $problem) {
            $response = ResponseFactory::problem($problem);
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: unexpected error', ['exception' => $exception, 'path' => $request->getPathInfo()]);
            $response = ResponseFactory::problem(new ProblemException(500, 'Internal Server Error'));
        }

        $current = $this->container->initialized('backendsession') ? $this->container->get('backendsession') : $session;
        if ($current instanceof Enlight_Components_Session_Namespace && $current->isStarted()) {
            $current->save();
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function match(Request $request, string $path): array
    {
        $context = (new RequestContext())->fromRequest($request);
        $context->setPathInfo($path);
        $matcher = new UrlMatcher($this->getRoutes(), $context);

        try {
            return $matcher->match($path);
        } catch (ResourceNotFoundException) {
            throw ProblemException::notFound();
        } catch (MethodNotAllowedException $exception) {
            throw new ProblemException(405, 'Method Not Allowed', null, 'about:blank', ['Allow' => implode(', ', $exception->getAllowedMethods())]);
        }
    }

    /**
     * Writing requests must come from the own origin (no CORS). Requests without Origin header
     * (curl, server-to-server) are accepted; browsers always send it for these methods.
     */
    private function checkOrigin(Request $request): void
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null) {
            return;
        }
        if ($origin !== $request->getSchemeAndHttpHost()) {
            throw ProblemException::forbidden('Requests from other origins are not accepted.');
        }
    }

    /**
     * @return array{0: Enlight_Components_Session_Namespace, 1: stdClass}
     */
    private function authenticate(Request $request): array
    {
        if (!$this->sessionManager->hasSessionCookie($request)) {
            throw ProblemException::unauthorized('Sign in first.');
        }
        $session = $this->sessionManager->start($request);

        /** @var Shopware_Components_Auth $auth */
        $auth = $this->container->get('auth');
        if (!$auth->hasIdentity() || !$auth->refresh()->isValid() || !$auth->hasIdentity()) {
            throw ProblemException::unauthorized('Sign in first.');
        }

        $identity = $auth->getIdentity();
        if (!$identity instanceof stdClass) {
            throw ProblemException::unauthorized('Sign in first.');
        }

        return [$session, $identity];
    }
}
