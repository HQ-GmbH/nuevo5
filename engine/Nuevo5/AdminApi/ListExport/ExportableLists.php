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

namespace Nuevo5\AdminApi\ListExport;

use LogicException;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Routing\PluginRouteGuard;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use ReflectionMethod;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

/**
 * Lists of the core and of plugins that may be exported: every route with the attribute {@see ListExport}.
 */
final class ExportableLists
{
    /**
     * @var array<class-string, object>|null
     */
    private ?array $controllers = null;

    private ?RouteCollection $routes = null;

    /**
     * @param iterable<object> $services services tagged "nuevo5.admin_api.controller"; only read when a list is looked up
     */
    public function __construct(private readonly iterable $services, private readonly ?PluginRouteGuard $pluginRoutes = null)
    {
    }

    /**
     * The list with the path as in a request, without version, e.g. "/customers" or "/articles/12/variants"; null if
     * there is no such list or it may not be exported.
     */
    public function find(string $path): ?ExportableList
    {
        if (!str_starts_with($path, '/') || \strlen($path) > 255 || preg_match('#^[A-Za-z0-9/_.-]+$#D', $path) !== 1) {
            return null;
        }
        $routes = $this->routes();
        try {
            $parameters = (new UrlMatcher($routes, new RequestContext('', 'GET')))->match('/v1' . $path);
        } catch (RoutingException) {
            return null;
        }
        $class = (string) $parameters[RouteLoader::ATTR_CONTROLLER];
        $method = (string) $parameters[RouteLoader::ATTR_METHOD];
        $export = self::exportOf($class, $method);
        $controller = $this->controllers[$class] ?? null;
        if ($export === null || $controller === null) {
            return null;
        }
        $route = (string) $parameters['_route'];
        $query = $parameters[RouteLoader::ATTR_QUERY];

        return new ExportableList(
            $path,
            $route,
            $export,
            $controller,
            $method,
            (string) $parameters[RouteLoader::ATTR_ACL],
            array_filter($parameters, static fn (string $name): bool => !str_starts_with($name, '_'), ARRAY_FILTER_USE_KEY),
            \is_array($query) ? array_values(array_map('strval', $query)) : []
        );
    }

    /**
     * Names of the routes whose lists may be exported.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->routes()->all());
    }

    /**
     * Attribute of a controller method, also for the checks of the tests.
     */
    public static function exportOf(string $class, string $method): ?ListExport
    {
        $attribute = (new ReflectionMethod($class, $method))->getAttributes(ListExport::class)[0] ?? null;

        return $attribute?->newInstance();
    }

    /**
     * Routes with the attribute only, so that no other route can be called.
     */
    private function routes(): RouteCollection
    {
        if ($this->routes !== null) {
            return $this->routes;
        }
        $this->controllers = [];
        foreach ($this->services as $service) {
            $this->controllers[$service::class] = $service;
        }
        $routes = RouteLoader::load(array_values($this->controllers), $this->pluginRoutes);
        foreach ($routes->all() as $name => $route) {
            if (self::exportOf((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER), (string) $route->getDefault(RouteLoader::ATTR_METHOD)) === null) {
                $routes->remove($name);
            } elseif (!\in_array('after', RouteLoader::query($route), true)) {
                $message = \sprintf('List export of "%s": the list needs keyset pagination (query parameter "after").', $name);
                $plugin = ServiceClasses::pluginOf((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER));
                if ($plugin === null || $this->pluginRoutes === null) {
                    throw new LogicException($message);
                }
                $this->pluginRoutes->report($plugin, $message);
                $routes->remove($name);
            }
        }

        return $this->routes = $routes;
    }
}
