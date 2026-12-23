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

namespace Nuevo5\AdminApi\Routing;

use LogicException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * Collects the routes of all Admin API controllers (core and plugins) from their {@see AdminRoute} attributes.
 *
 * Works on objects and on class names, so tests and the documentation check can load the routes
 * without a container. Paths in the collection carry the version prefix, e.g. "/v1/me".
 */
final class RouteLoader
{
    public const ATTR_CONTROLLER = '_admin_api_controller';
    public const ATTR_METHOD = '_admin_api_method';
    public const ATTR_ACL = '_admin_api_acl';
    public const ATTR_QUERY = '_admin_api_query';

    /**
     * With a guard, the routes of plugins come after those of the core, and a mistake in one of them only costs the
     * plugin this route. Without it every mistake is an exception.
     *
     * @param iterable<object|class-string> $controllers
     */
    public static function load(iterable $controllers, ?PluginRouteGuard $guard = null): RouteCollection
    {
        $collection = new RouteCollection();
        $seen = [];
        $ofPlugins = [];

        foreach ($controllers as $controller) {
            $class = \is_object($controller) ? $controller::class : $controller;
            $plugin = $guard !== null ? ServiceClasses::pluginOf($class) : null;
            if ($plugin !== null) {
                $ofPlugins[$plugin][] = $class;
                continue;
            }

            foreach (self::attributes($class) as [$method, $attribute]) {
                [$name, $route] = self::route($class, $method, $attribute->newInstance());
                if ($collection->get($name) !== null) {
                    throw new LogicException(sprintf('Admin API route name "%s" is used twice (%s::%s).', $name, $class, $method));
                }
                foreach ($route->getMethods() as $httpMethod) {
                    $key = $httpMethod . ' ' . $route->getPath();
                    if (isset($seen[$key])) {
                        throw new LogicException(sprintf('Admin API route "%s" is declared twice (%s and %s).', $key, $seen[$key], $name));
                    }
                    $seen[$key] = $name;
                }
                $collection->add($name, $route);
            }
        }

        if ($guard === null) {
            return $collection;
        }

        // Routes outside of "/plugins/<prefix>/" must not take the requests of plugins that follow the rules
        uksort($ofPlugins, static fn (string $a, string $b): int => $guard->isStrict($b) <=> $guard->isStrict($a));
        foreach ($ofPlugins as $plugin => $classes) {
            foreach ($classes as $class) {
                foreach (self::attributes($class) as [$method, $attribute]) {
                    try {
                        [$name, $route] = self::route($class, $method, $attribute->newInstance());
                        if (@preg_match($route->compile()->getRegex(), '') === false) {
                            // Otherwise every request that is compared with it causes a PHP warning
                            throw new LogicException('The requirements of its path are no valid regular expression.');
                        }
                        if ($guard->accepts($plugin, $name, $route, $collection)) {
                            $collection->add($name, $route);
                        }
                    } catch (Throwable $exception) {
                        $guard->report($plugin, sprintf('the route of %s::%s() is left out. %s', $class, $method, $exception->getMessage()), $exception);
                    }
                }
            }
        }

        return $collection;
    }

    /**
     * Sorted list of all routes, for the console command and the documentation check.
     *
     * @return list<array{name: string, method: string, path: string, acl: string, query: list<string>}>
     */
    public static function describe(RouteCollection $collection): array
    {
        $list = [];
        foreach ($collection->all() as $name => $route) {
            foreach ($route->getMethods() as $method) {
                $list[] = [
                    'name' => $name,
                    'method' => $method,
                    'path' => $route->getPath(),
                    'acl' => (string) $route->getDefault(self::ATTR_ACL),
                    'query' => self::query($route),
                ];
            }
        }
        usort($list, static fn (array $a, array $b): int => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);

        return $list;
    }

    /**
     * Query parameters the route accepts (root names).
     *
     * @return list<string>
     */
    public static function query(Route $route): array
    {
        $query = $route->getDefault(self::ATTR_QUERY);

        return \is_array($query) ? array_values(array_map('strval', $query)) : [];
    }

    /**
     * @param class-string $class
     *
     * @return iterable<array{0: string, 1: ReflectionAttribute<AdminRoute>}> name of the method and attribute
     */
    private static function attributes(string $class): iterable
    {
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(AdminRoute::class) as $attribute) {
                yield [$method->getName(), $attribute];
            }
        }
    }

    /**
     * @return array{0: string, 1: Route}
     */
    private static function route(string $class, string $method, AdminRoute $definition): array
    {
        return [$definition->name, new Route(
            '/v' . $definition->version . $definition->path,
            [
                self::ATTR_CONTROLLER => $class,
                self::ATTR_METHOD => $method,
                self::ATTR_ACL => $definition->acl,
                self::ATTR_QUERY => $definition->query,
            ],
            $definition->requirements,
            [],
            '',
            [],
            array_map('strtoupper', $definition->methods)
        )];
    }
}
