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

use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Nuevo5\PluginSdk\Tags;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Routing\Matcher\Dumper\CompiledUrlMatcherDumper;
use Throwable;

/**
 * Prepares {@see CoreRoutes}. Runs after the optimization passes of Symfony: a controller of the core that a plugin
 * decorates or replaces has the class of the plugin by then and is left out here, its routes are read in the request.
 */
final class CoreRoutesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(CoreRoutes::class)) {
            return;
        }

        $services = [];
        foreach (array_keys($container->findTaggedServiceIds(Tags::CONTROLLER)) as $id) {
            $definition = $container->getDefinition($id);
            $class = (string) $definition->getClass();
            if (ServiceClasses::pluginOf($class) !== null || $definition->hasTag('container.decorator') || !class_exists($class)) {
                continue;
            }
            // Watches the attributes
            $container->getReflectionClass($class);
            $services[$class] = $id;
        }

        try {
            $routes = (new CompiledUrlMatcherDumper(RouteLoader::load(array_keys($services))))->getCompiledRoutes();
        } catch (Throwable) {
            // A mistake in a controller must not stop the shop: the Admin API reads the routes itself and reports it
            return;
        }

        $container->getDefinition(CoreRoutes::class)->setArguments([
            // Percent signs in patterns are no parameters
            $container->getParameterBag()->escapeValue($routes),
            $container->getParameterBag()->escapeValue($services),
        ]);
    }
}
