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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\AclRights;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * Decides which routes of plugins are used. A route that breaks a rule is left out and named in the log, the rest of the
 * Admin API works (rules: docs/admin-api/plugins.md).
 *
 * The path starts with "/plugins/<prefix>/" and the name with "plugin.<prefix with underscores>.". The prefix is the one
 * of extension.json; a plugin without the file owns the first one it uses.
 */
final class PluginRouteGuard
{
    private const PATH = '#^/v[1-9][0-9]*/plugins/([a-z0-9]+(?:-[a-z0-9]+)*)/.#D';

    /**
     * @var array<string, string> plugin by prefix, for plugins without a manifest
     */
    private array $used = [];

    public function __construct(
        private readonly ExtensionRegistry $extensions,
        private readonly LoggerInterface $logger,
        private readonly AclRights $rights,
    ) {
    }

    /**
     * @param RouteCollection $accepted routes of the core and routes of plugins accepted before
     */
    public function accepts(string $plugin, string $name, Route $route, RouteCollection $accepted): bool
    {
        $mistake = $this->mistake($plugin, $name, $route, $accepted);
        if ($mistake !== null) {
            $this->report($plugin, \sprintf('the route "%s" (%s) is left out. %s', $name, $route->getPath(), $mistake));
        }

        return $mistake === null;
    }

    public function report(string $plugin, string $mistake, ?Throwable $exception = null): void
    {
        $this->logger->error(\sprintf('Plugin %s: %s', $plugin, $mistake), ['plugin' => $plugin] + ($exception !== null ? ['exception' => $exception] : []));
    }

    /**
     * Hint at a route whose right does not exist: it answers everyone with 403. Asked when a route refuses someone, and
     * by the check command.
     *
     * @param bool $beforeInstallation rights in the acl.xml of the plugin count as well
     */
    public function hintAtUnknownRight(string $plugin, string $name, string $acl, bool $beforeInstallation = false): void
    {
        if ($acl === AdminRoute::ACL_PUBLIC || $acl === AdminRoute::ACL_AUTHENTICATED) {
            return;
        }
        [$resource, $privilege] = explode(':', $acl, 2);
        if (!$this->rights->exists($resource, $privilege) && !($beforeInstallation && $this->rights->isNamed($plugin, $resource, $privilege))) {
            $this->logger->warning(\sprintf('Plugin %s: the route "%s" needs the right "%s", which does not exist. Nobody can use it.', $plugin, $name, $acl), ['plugin' => $plugin]);
        }
    }

    private function mistake(string $plugin, string $name, Route $route, RouteCollection $accepted): ?string
    {
        $manifest = $this->extensions->manifest($plugin);
        $prefix = $manifest?->prefix;
        $section = preg_match(self::PATH, $route->getPath(), $parts) === 1 ? $parts[1] : null;
        if ($section === null || ($prefix !== null && $section !== $prefix)) {
            return \sprintf('Its path must start with "/plugins/%s/".', $prefix ?? '<prefix>');
        }
        if ($manifest === null) {
            $owner = $this->extensions->prefixOwner($section) ?? ($this->used[$section] ??= $this->prefixOf($plugin) === null ? $plugin : '');
            if ($owner === '') {
                unset($this->used[$section]);

                return \sprintf('The plugin already uses "/plugins/%s/". A plugin has one prefix.', $this->prefixOf($plugin));
            }
            if ($owner !== $plugin) {
                return \sprintf('"/plugins/%s/" belongs to the plugin %s.', $section, $owner);
            }
        }
        $start = 'plugin.' . ExtensionManifest::underscored($section) . '.';
        if (!str_starts_with($name, $start) || $name === $start) {
            return \sprintf('Its name must start with "%s".', $start);
        }
        if ($accepted->get($name) !== null) {
            return 'Its name is used twice.';
        }
        foreach ($accepted->all() as $otherName => $other) {
            if (preg_match('#^/v[1-9][0-9]*/plugins/#', $other->getPath()) === 1
                && array_intersect($route->getMethods(), $other->getMethods()) !== []
                && self::covers($other, $route)
            ) {
                return \sprintf('Its requests already go to the route "%s" (%s).', $otherName, $other->getPath());
            }
        }

        return null;
    }

    private function prefixOf(string $plugin): ?string
    {
        $prefix = array_search($plugin, $this->used, true);

        return $prefix === false ? null : (string) $prefix;
    }

    /**
     * True if the first route takes every request of the second one. Compared segment by segment; two placeholders with
     * different requirements do not count, their patterns cannot be compared.
     */
    private static function covers(Route $first, Route $second): bool
    {
        $firstSegments = explode('/', $first->getPath());
        $secondSegments = explode('/', $second->getPath());
        if (\count($firstSegments) !== \count($secondSegments)) {
            return false;
        }
        foreach ($firstSegments as $index => $segment) {
            $pattern = self::pattern($segment, $first);
            $other = $secondSegments[$index];
            $same = str_contains($other, '{')
                ? $pattern === '[^/]+' || $pattern === self::pattern($other, $second)
                : preg_match('{^(?:' . $pattern . ')$}D', $other) === 1;
            if (!$same) {
                return false;
            }
        }

        return true;
    }

    /**
     * Regular expression of one segment, e.g. "[0-9]+\.csv" for "{id}.csv".
     */
    private static function pattern(string $segment, Route $route): string
    {
        $parts = preg_split('/\{!?(\w+)\}/', $segment, -1, \PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $pattern = '';
        foreach ($parts as $index => $part) {
            $pattern .= $index % 2 === 0 ? preg_quote($part, '{') : ($route->getRequirement($part) ?? '[^/]+');
        }

        return $pattern;
    }
}
