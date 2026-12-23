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

use InvalidArgumentException;
use Nuevo5\PluginSdk\Tags;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;

/**
 * Takes the services with a tag of the SDK away from plugins whose SDK version does not fit. A class that does not fit
 * the interface any more is a fatal error as soon as PHP loads it, and Symfony loads the classes of the services while
 * it builds the container (services without a "class" attribute, autowiring and its error messages, every tagged
 * iterator and locator). One outdated plugin would stop the whole shop.
 *
 * The service stays as a synthetic one without a class: other services of the plugin may refer to it, and only its use
 * fails. The other services of the plugin work as before.
 *
 * Has to run before the passes of Symfony ({@see self::PRIORITY}). Classes that Symfony already loads while it reads
 * the services.xml are out of reach: a plugin must not register its SDK classes with <prototype> and must write the
 * tags at the service, not into <instanceof>.
 */
final class OutdatedPluginPass implements CompilerPassInterface
{
    /**
     * The first passes of Symfony have 100
     */
    public const PRIORITY = 200;

    public const MANIFEST = 'Resources/admin/extension.json';

    public function process(ContainerBuilder $container): void
    {
        $directories = $this->pluginDirectories($container);
        if ($directories === []) {
            return;
        }

        /** @var array<string, bool> $outdated by name of the plugin */
        $outdated = [];
        $withdrawn = [];
        $leftOut = [];
        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $this->className($container, $id, $definition);
            $plugin = $class === null ? null : ServiceClasses::pluginOf($class);
            if ($plugin === null || !isset($directories[$plugin]) || $this->tags($container, $definition) === []) {
                continue;
            }
            $outdated[$plugin] ??= $this->isOutdated($container, $directories[$plugin]);
            if ($outdated[$plugin]) {
                $withdrawn[$id] = true;
                $leftOut[$plugin] = ($leftOut[$plugin] ?? 0) + 1;
            }
        }
        $withdrawn = $this->withDependants($container, $withdrawn);
        if ($leftOut !== [] && $container->hasDefinition(ServiceClasses::class)) {
            // For the list of plugins, see ExtensionPresenter
            $container->getDefinition(ServiceClasses::class)->setArgument(1, $leftOut);
            $this->noteUsageProviders($container, array_keys($withdrawn), (string) array_key_first($leftOut));
        }

        foreach (array_keys($withdrawn) as $id) {
            $container->setDefinition($id, (new Definition())->setSynthetic(true)->setPublic(true));
            $container->log($this, sprintf('The service "%s" is left out, the SDK version of its plugin does not fit.', $id));
        }
    }

    /**
     * Type of record in the tag of a usage provider: <tag name="nuevo5.admin_api.usage_provider" record-type="manufacturer"/>
     *
     * @param array<mixed> $attributes
     */
    public static function recordType(array $attributes): ?string
    {
        $type = $attributes['record-type'] ?? $attributes['record_type'] ?? null;

        return \is_string($type) && $type !== '' ? $type : null;
    }

    /**
     * Nobody can ask these any more whether the plugin still needs a record, see UsageCheck.
     *
     * @param list<string> $ids
     * @param string       $plugin for services without a class of their own
     */
    private function noteUsageProviders(ContainerBuilder $container, array $ids, string $plugin): void
    {
        $providers = $types = [];
        foreach ($ids as $id) {
            $definition = $container->getDefinition($id);
            $attributes = $this->tags($container, $definition)[Tags::USAGE_PROVIDER] ?? null;
            if ($attributes !== null) {
                $class = $this->className($container, $id, $definition);
                $providers[$id] = ($class !== null ? ServiceClasses::pluginOf($class) : null) ?? $plugin;
                $types[$id] = self::recordType($attributes);
            }
        }
        if ($providers !== []) {
            $container->getDefinition(ServiceClasses::class)
                ->setArgument(2, array_filter($types))
                ->setArgument(3, $providers);
        }
    }

    /**
     * @return array<string, string> directory by name of the plugin, without the bundles of the core
     */
    private function pluginDirectories(ContainerBuilder $container): array
    {
        $bundles = $container->hasParameter('kernel.bundles_metadata') ? $container->getParameter('kernel.bundles_metadata') : [];
        $directories = [];
        foreach (\is_array($bundles) ? $bundles : [] as $bundle) {
            $plugin = ServiceClasses::pluginOf((string) $bundle['namespace']);
            if ($plugin !== null) {
                $directories[$plugin] = (string) $bundle['path'];
            }
        }

        return $directories;
    }

    /**
     * Class of a service without loading it, null if it is not known yet.
     */
    private function className(ContainerBuilder $container, string $id, Definition $definition): ?string
    {
        while ($definition->getClass() === null && $definition instanceof ChildDefinition && $container->has($definition->getParent())) {
            $id = $definition->getParent();
            $definition = $container->findDefinition($id);
        }
        $class = $definition->getClass() ?? ($definition->getFactory() === null ? $id : null);
        try {
            $class = $container->getParameterBag()->resolveValue($class);
        } catch (ParameterNotFoundException) {
            // Symfony names the parameter in a later pass
            return null;
        }

        return \is_string($class) ? ltrim($class, '\\') : null;
    }

    /**
     * Tags of the SDK a service has or, as a decorator of such a service, gets later.
     *
     * @return array<string, array<mixed>> attributes by tag
     */
    private function tags(ContainerBuilder $container, Definition $definition): array
    {
        $seen = [];
        while (true) {
            $tags = array_filter(array_combine(Tags::ALL, array_map(static fn (string $tag): ?array => $definition->getTag($tag)[0] ?? null, Tags::ALL)), '\is_array');
            if ($tags !== []) {
                return $tags;
            }
            $decorated = $definition->getDecoratedService()[0] ?? null;
            if ($decorated === null || isset($seen[$decorated]) || !$container->has($decorated)) {
                return [];
            }
            $seen[$decorated] = true;
            $definition = $container->findDefinition($decorated);
        }
    }

    /**
     * Symfony stops with an error if a service decorates a synthetic one or takes its class from a parent without one.
     * Services that do so go as well, also those of other plugins.
     *
     * @param array<string, true> $withdrawn by service id
     *
     * @return array<string, true>
     */
    private function withDependants(ContainerBuilder $container, array $withdrawn): array
    {
        if ($withdrawn === []) {
            return [];
        }
        do {
            $count = \count($withdrawn);
            foreach ($container->getDefinitions() as $id => $definition) {
                $needed = $definition instanceof ChildDefinition ? $definition->getParent() : null;
                while ($needed !== null && $container->hasAlias($needed)) {
                    $needed = (string) $container->getAlias($needed);
                }
                $decorated = $definition->getDecoratedService()[0] ?? null;
                if (isset($withdrawn[$needed ?? '']) || isset($withdrawn[$decorated ?? ''])) {
                    $withdrawn[$id] = true;
                }
            }
        } while (\count($withdrawn) > $count);

        return $withdrawn;
    }

    /**
     * Reads only the SDK version. Other mistakes in the file do not make classes unusable and are reported at runtime.
     */
    private function isOutdated(ContainerBuilder $container, string $directory): bool
    {
        $file = $directory . '/' . self::MANIFEST;
        // Builds the container again if the file changes, appears or disappears
        if (!$container->fileExists($file)) {
            return false;
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        $versions = \is_array($manifest) ? $manifest['sdk'] ?? null : null;
        $versions = array_values(array_filter(\is_array($versions) ? $versions : [$versions], '\is_string'));

        try {
            return SdkStatus::of($versions) !== SdkStatus::OK;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
