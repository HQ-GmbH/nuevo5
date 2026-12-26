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

use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\CompiledUrlMatcher;
use Symfony\Component\Routing\RequestContext;

/**
 * Routes of the core, prepared by {@see CoreRoutesPass} when the container is built. So a request neither reads the
 * attributes of all controllers nor creates controllers it does not call. Changed controllers are noticed: the container
 * is built again when one of these classes changes.
 *
 * Only a shortcut: what is not found here is looked up with all controllers ({@see RouteLoader}), those of plugins included.
 */
final class CoreRoutes
{
    /**
     * @param array<int, mixed>                  $routes   of CompiledUrlMatcherDumper, empty if they could not be prepared
     * @param array<class-string|string, string> $services service id by class of the controller
     */
    public function __construct(
        private readonly array $routes = [],
        private readonly array $services = [],
    ) {
    }

    /**
     * Parameters of the route, null if the core has none for this path and method.
     *
     * @return array<string, mixed>|null
     */
    public function match(string $path, RequestContext $context): ?array
    {
        if ($this->routes === []) {
            return null;
        }
        try {
            return (new CompiledUrlMatcher($this->routes, $context))->match($path);
        } catch (ResourceNotFoundException|MethodNotAllowedException) {
            return null;
        }
    }

    /**
     * Service of a controller, null if the class is not known.
     */
    public function serviceId(string $class): ?string
    {
        return $this->services[$class] ?? null;
    }
}
