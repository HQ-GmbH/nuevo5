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

use Doctrine\Persistence\ObjectManager;
use Enlight_Components_Session_Namespace;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Audit\ChangeLog;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\CoreRoutes;
use Nuevo5\AdminApi\Routing\PluginRouteGuard;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\CsrfToken;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\PluginSdk\Internal\IncomingWebhookGuard;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSaveSubscriber;
use Shopware\Models\User\Role;
use Shopware_Components_Auth;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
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
     * All controllers by class, null as long as they are not needed
     *
     * @var array<class-string, object>|null
     */
    private ?array $controllers = null;

    /**
     * @param iterable<object> $services services tagged "nuevo5.admin_api.controller"
     */
    public function __construct(
        private readonly iterable $services,
        private readonly ContainerInterface $container,
        private readonly AdminPaths $paths,
        private readonly BackendSessionManager $sessionManager,
        private readonly LoggerInterface $logger,
        private readonly ?ChangeLog $changeLog = null,
        private readonly ?ORMBacklogSaveSubscriber $searchIndexBacklog = null,
        private readonly ?PluginRouteGuard $pluginRoutes = null,
        private readonly ?CoreRoutes $coreRoutes = null,
    ) {
    }

    /**
     * All routes of the core and of plugins. Creates all controllers.
     */
    public function getRoutes(): RouteCollection
    {
        return $this->routes ??= RouteLoader::load(array_values($this->controllers()), $this->pluginRoutes);
    }

    public function handle(Request $request): Response
    {
        $session = null;
        try {
            // They provide the sign-in. In a shop the kernel has loaded them before
            $this->container->get('plugins');
            $path = $this->paths->stripApiPrefix($request->getPathInfo());
            $parameters = $this->match($request, $path);
            $acl = (string) $parameters[RouteLoader::ATTR_ACL];
            $request->attributes->add($parameters);

            $unsafe = !\in_array($request->getMethod(), self::SAFE_METHODS, true);
            if ($unsafe) {
                $this->checkOrigin($request);
            }

            $identity = null;
            $tokenId = null;
            // Another service signs its messages, a header "Authorization" of its own means nothing here
            $webhook = $acl === AdminRoute::ACL_PUBLIC
                ? IncomingWebhookGuard::attribute((string) $parameters[RouteLoader::ATTR_CONTROLLER], (string) $parameters[RouteLoader::ATTR_METHOD])
                : null;
            $bearer = $webhook === null ? self::bearerToken($request) : null;
            if ($bearer !== null) {
                // Integrations (C1d): access token instead of session; no cookie, so no CSRF check
                [$identity, $tokenId] = $this->authenticateToken($bearer);
            } elseif ($acl !== AdminRoute::ACL_PUBLIC) {
                [$session, $identity] = $this->authenticate($request);
                if ($unsafe) {
                    CsrfToken::check($session, $request);
                }
            }

            $context = new AdminApiContext($identity, $session, $this->container->get('acl'), $tokenId);
            $this->container->get(OriginStack::class)->caller($context);
            if ($acl !== AdminRoute::ACL_PUBLIC && $acl !== AdminRoute::ACL_AUTHENTICATED) {
                [$resource, $privilege] = explode(':', $acl, 2);
                if (!$context->isAllowed($resource, $privilege)) {
                    $plugin = ServiceClasses::pluginOf((string) $parameters[RouteLoader::ATTR_CONTROLLER]);
                    if ($plugin !== null) {
                        $this->pluginRoutes?->hintAtUnknownRight($plugin, (string) $parameters['_route'], $acl);
                    }
                    throw ProblemException::forbidden('Your role does not have the privilege for this request.');
                }
            }

            $response = $webhook === null
                ? $this->call($parameters, $path, $request, $context)
                : $this->container->get(IncomingWebhookGuard::class)->handle(
                    $webhook,
                    $request,
                    (string) ServiceClasses::pluginOf((string) $parameters[RouteLoader::ATTR_CONTROLLER]),
                    (string) $parameters['_route'],
                    fn (): Response => $this->call($parameters, $path, $request, $context)
                );
        } catch (ProblemException $problem) {
            $response = ResponseFactory::problem($problem);
        } catch (BadRequestException $exception) {
            $response = ResponseFactory::problem(self::invalidParameter($exception));
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: unexpected error', ['exception' => $exception, 'path' => $request->getPathInfo()]);
            $response = ResponseFactory::problem(new ProblemException(500, 'Internal Server Error'));
        }

        $this->saveSearchIndexBacklog($request);

        $current = $this->container->initialized('backendsession') ? $this->container->get('backendsession') : $session;
        if ($current instanceof Enlight_Components_Session_Namespace && $current->isStarted()) {
            $current->save();
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $parameters of the route
     */
    private function call(array $parameters, string $path, Request $request, AdminApiContext $context): Response
    {
        self::checkQuery($request, $parameters[RouteLoader::ATTR_QUERY] ?? []);

        $controller = $this->controller((string) $parameters[RouteLoader::ATTR_CONTROLLER]);
        if ($controller === null) {
            throw ProblemException::notFound();
        }
        $result = $controller->{$parameters[RouteLoader::ATTR_METHOD]}($request, $context);

        $response = $result instanceof Response ? ResponseFactory::secure($result) : ResponseFactory::json((array) $result);
        if ($this->changeLog !== null && !\in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            $this->changeLog->record((string) $parameters['_route'], $path, $request, $response, $context);
        }

        return $response;
    }

    /**
     * Only the controller of the request, if its service is known. A listener may have replaced it by an extended one.
     */
    private function controller(string $class): ?object
    {
        $id = $this->controllers === null && $this->services instanceof PluginServices ? $this->coreRoutes?->serviceId($class) : null;
        $controller = $id !== null ? $this->services->get($id) : null;

        return $controller instanceof $class ? $controller : $this->controllers()[$class] ?? null;
    }

    /**
     * @return array<class-string, object>
     */
    private function controllers(): array
    {
        if ($this->controllers === null) {
            $this->controllers = [];
            foreach ($this->services as $controller) {
                $this->controllers[$controller::class] = $controller;
            }
        }

        return $this->controllers;
    }

    /**
     * Changed models are noted for the search index at the end of the dispatch loop, which the Admin API does not run.
     * Also after an error: a request can have saved some of its changes before.
     */
    private function saveSearchIndexBacklog(Request $request): void
    {
        if ($this->searchIndexBacklog === null || \in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return;
        }
        try {
            $this->searchIndexBacklog->onTerminate();
        } catch (Throwable $exception) {
            $this->logger->error('Admin API: search index backlog not written', ['exception' => $exception]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function match(Request $request, string $path): array
    {
        $context = (new RequestContext())->fromRequest($request);
        $context->setPathInfo($path);
        $parameters = $this->coreRoutes?->match($path, $context);
        if ($parameters !== null) {
            return $parameters;
        }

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
     * Rejects query parameters the route does not declare (AdminRoute "query"), compared by their root name:
     * "filter[active]=1" counts as "filter". Checked after sign-in and ACL, so that only callers who may use the
     * route learn its parameters. Values that are not valid UTF-8 fit neither the database nor the JSON answer.
     *
     * @param mixed $allowed list of names from the route
     */
    private static function checkQuery(Request $request, mixed $allowed): void
    {
        $allowed = \is_array($allowed) ? array_values(array_map('strval', $allowed)) : [];
        $unknown = [];
        foreach (array_keys($request->query->all()) as $name) {
            $name = (string) $name;
            if (!\in_array($name, $allowed, true)) {
                $unknown[] = $name;
            }
        }
        if ($unknown === []) {
            $invalid = array_keys(array_filter($request->query->all(), static fn (mixed $value): bool => !mb_check_encoding([$value], 'UTF-8')));
            if ($invalid !== []) {
                throw ProblemException::invalidFields(array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'invalid'], $invalid));
            }

            return;
        }

        // Names come from the client: valid UTF-8 for the JSON answer, and short
        $unknown = array_map(
            static fn (string $name): string => mb_substr(mb_scrub($name, 'UTF-8'), 0, 64, 'UTF-8'),
            \array_slice($unknown, 0, 20)
        );

        throw ProblemException::unknownQueryParameters($unknown, $allowed);
    }

    /**
     * A controller reads a parameter as text and the request has a list ("limit[]=5"), or a value that does not fit the
     * type it asks for. Symfony names the parameter only in its message.
     */
    private static function invalidParameter(BadRequestException $exception): ProblemException
    {
        return preg_match('/^Input value "([^"]{1,64})"/', $exception->getMessage(), $match) === 1
            ? ProblemException::invalidFields([['field' => $match[1], 'code' => 'type']])
            : new ProblemException(400, 'Bad Request', null, 'about:blank', [], $exception);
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
     * Token from "Authorization: Bearer <token>", null without such a header.
     */
    private static function bearerToken(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (stripos($header, 'Bearer ') !== 0) {
            return null;
        }

        return trim(substr($header, 7));
    }

    /**
     * @return array{0: stdClass, 1: int}
     */
    private function authenticateToken(string $token): array
    {
        $rejected = new ProblemException(401, 'Unauthorized', 'The access token is unknown, expired or revoked.', 'about:blank', [
            'WWW-Authenticate' => 'Bearer error="invalid_token"',
        ]);

        /** @var IntegrationTokenRepository $tokens */
        $tokens = $this->container->get(IntegrationTokenRepository::class);
        $entry = $tokens->findUsable($token);
        if ($entry === null) {
            throw $rejected;
        }

        /** @var ObjectManager $models */
        $models = $this->container->get('models');
        $role = $models->find(Role::class, $entry['roleId']);
        if (!$role instanceof Role || !$role->getEnabled()) {
            throw $rejected;
        }

        $identity = new stdClass();
        $identity->id = 0;
        $identity->username = 'integration:' . $entry['name'];
        $identity->name = $entry['name'];
        $identity->email = '';
        $identity->locale = null;
        $identity->roleID = $role->getId();
        $identity->role = $role;

        return [$identity, $entry['id']];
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
        if (!$auth->hasIdentity() || !$auth->refresh()->isValid()) {
            throw ProblemException::unauthorized('Sign in first.');
        }

        $identity = $auth->getIdentity();
        if (!$identity instanceof stdClass) {
            throw ProblemException::unauthorized('Sign in first.');
        }

        return [$session, $identity];
    }
}
