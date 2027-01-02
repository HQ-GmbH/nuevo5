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

namespace Nuevo5\PluginSdk\Internal;

use Nuevo5\PluginSdk\Tags;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects the classes of all services of plugins with a tag of the SDK for {@see ServiceClasses}. The type hints of a
 * service locator do not name them reliably.
 *
 * Runs after the optimization passes of Symfony: decorators have the tags of the decorated service by then, and class
 * names are resolved. If nothing uses ServiceClasses, the service is removed from the container afterwards.
 */
final class PluginServiceClassPass implements CompilerPassInterface
{
    /**
     * Tags of the core that are not part of the SDK, but can be used by plugins as well
     */
    private const INTERNAL = ['nuevo5.system_check_provider', 'nuevo5.admin_api.usage_provider_source'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ServiceClasses::class)) {
            return;
        }

        $classes = [];
        $recordTypes = [];
        foreach ([...Tags::ALL, ...self::INTERNAL] as $tag) {
            foreach (array_keys($container->findTaggedServiceIds($tag)) as $id) {
                $definition = $container->getDefinition($id);
                $class = (string) $definition->getClass();
                if (ServiceClasses::pluginOf($class) === null) {
                    // The class can be an interface of the SDK if a factory of the plugin creates the service
                    $class = self::factoryClass($container, $definition) ?? $class;
                }
                if (ServiceClasses::pluginOf($class) === null) {
                    continue;
                }
                $classes[$id] = $class;
                $recordType = $tag === Tags::USAGE_PROVIDER ? OutdatedPluginPass::recordType($definition->getTag($tag)[0]) : null;
                // A locator keeps the id of the decorated service and returns the decorator
                $decorated = $definition->getTag('container.decorator')[0]['id'] ?? null;
                if (\is_string($decorated)) {
                    $classes[$decorated] = $class;
                }
                if ($recordType !== null) {
                    $recordTypes[\is_string($decorated) ? $decorated : $id] = $recordType;
                }
            }
        }
        ksort($classes);

        $definition = $container->getDefinition(ServiceClasses::class);
        $definition->setArgument(0, $classes);
        if ($recordTypes !== []) {
            // Those of the services taken away before (OutdatedPluginPass) are there already
            $definition->setArgument(2, (array) $definition->getArgument(2) + $recordTypes);
        }
    }

    private static function factoryClass(ContainerBuilder $container, Definition $definition): ?string
    {
        $factory = $definition->getFactory();
        $source = \is_array($factory) ? $factory[0] : null;
        if ($source instanceof Reference && $container->has((string) $source)) {
            $source = $container->findDefinition((string) $source);
        }
        $class = $source instanceof Definition ? $source->getClass() : $source;

        return \is_string($class) && $class !== '' ? $class : null;
    }
}
