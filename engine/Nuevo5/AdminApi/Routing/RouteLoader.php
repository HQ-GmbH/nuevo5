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
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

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
     * @param iterable<object|class-string> $controllers
     */
    public static function load(iterable $controllers): RouteCollection
    {
        $collection = new RouteCollection();
        $seen = [];

        foreach ($controllers as $controller) {
            $class = \is_object($controller) ? $controller::class : $controller;
            $reflection = new ReflectionClass($class);

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getAttributes(AdminRoute::class) as $attribute) {
                    $definition = $attribute->newInstance();
                    $path = '/v' . $definition->version . $definition->path;
                    $methods = array_map('strtoupper', $definition->methods);

                    if ($collection->get($definition->name) !== null) {
                        throw new LogicException(sprintf('Admin API route name "%s" is used twice (%s::%s).', $definition->name, $class, $method->getName()));
                    }
                    foreach ($methods as $httpMethod) {
                        $key = $httpMethod . ' ' . $path;
                        if (isset($seen[$key])) {
                            throw new LogicException(sprintf('Admin API route "%s" is declared twice (%s and %s).', $key, $seen[$key], $definition->name));
                        }
                        $seen[$key] = $definition->name;
                    }

                    $collection->add($definition->name, new Route(
                        $path,
                        [
                            self::ATTR_CONTROLLER => $class,
                            self::ATTR_METHOD => $method->getName(),
                            self::ATTR_ACL => $definition->acl,
                            self::ATTR_QUERY => $definition->query,
                        ],
                        $definition->requirements,
                        [],
                        '',
                        [],
                        $methods
                    ));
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
}
