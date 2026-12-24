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
use Nuevo5\PluginSdk\Internal\IncomingWebhookGuard;
use Nuevo5\PluginSdk\Webhook\IncomingWebhook;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Throwable;

/**
 * Decides which routes of plugins are used. A route that breaks a rule is left out and named in the log, the rest of the
 * Admin API works (rules: docs/admin-api/plugins.md).
 *
 * The path starts with "/plugins/<prefix>/" and the name with "plugin.<prefix with underscores>.", with the prefix of
 * extension.json. Plugins without that file are older than this rule: their other routes stay in use, and only the check
 * command hints at them ({@see self::hints()}). Nobody gets a route of the core or the prefix of another plugin.
 */
final class PluginRouteGuard
{
    private const PATH = '#^/v[1-9][0-9]*/plugins/([a-z0-9]+(?:-[a-z0-9]+)*)/.#D';

    private const OF_PLUGINS = '#^/v[1-9][0-9]*/plugins/#';

    /**
     * @var array<string, array<string, string>> by plugin and name of the route
     */
    private array $hints = [];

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
        $mistake = $this->mistake($plugin, $name, $route, $accepted) ?? self::webhookMistake($route);
        if ($mistake !== null) {
            $this->report($plugin, \sprintf('the route "%s" (%s) is left out. %s', $name, $route->getPath(), $mistake));
        } else {
            $this->hintAtWebhook($plugin, $name, $route);
        }

        return $mistake === null;
    }

    /**
     * Without extension.json the rules for path and name are not strict.
     */
    public function isStrict(string $plugin): bool
    {
        return $this->extensions->manifest($plugin) !== null;
    }

    /**
     * Accepted routes of a plugin without extension.json that a plugin with the file could not have, and routes that
     * change something for everybody without a check of the sender. Not in the log: the plugin works.
     *
     * @return list<string>
     */
    public function hints(string $plugin): array
    {
        return array_values($this->hints[$plugin] ?? []);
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

    /**
     * Values the attribute does not allow would otherwise stop the Admin API as a whole.
     */
    private static function webhookMistake(Route $route): ?string
    {
        try {
            self::webhook($route);
        } catch (Throwable $exception) {
            return 'Its attribute IncomingWebhook is not valid: ' . $exception->getMessage();
        }

        return null;
    }

    private static function webhook(Route $route): ?IncomingWebhook
    {
        return IncomingWebhookGuard::attribute((string) $route->getDefault(RouteLoader::ATTR_CONTROLLER), (string) $route->getDefault(RouteLoader::ATTR_METHOD));
    }

    private function hintAtWebhook(string $plugin, string $name, Route $route): void
    {
        $isPublic = $route->getDefault(RouteLoader::ATTR_ACL) === AdminRoute::ACL_PUBLIC;
        $isWebhook = self::webhook($route) !== null;
        if ($isPublic && !$isWebhook && array_diff($route->getMethods(), ['GET', 'HEAD', 'OPTIONS']) !== []) {
            $this->hints[$plugin][$name . ' public'] = \sprintf('The route "%s" (%s) takes writing requests from everybody without a check of the sender. For messages of another service use the attribute IncomingWebhook.', $name, $route->getPath());
        } elseif (!$isPublic && $isWebhook) {
            $this->hints[$plugin][$name . ' public'] = \sprintf('The route "%s" (%s) has the attribute IncomingWebhook, which only works with the ACL rule "public".', $name, $route->getPath());
        }
    }

    private function mistake(string $plugin, string $name, Route $route, RouteCollection $accepted): ?string
    {
        $manifest = $this->extensions->manifest($plugin);
        $prefix = $manifest?->prefix;
        $section = preg_match(self::PATH, $route->getPath(), $parts) === 1 ? $parts[1] : null;
        $mistake = $section === null || ($prefix !== null && $section !== $prefix)
            ? \sprintf('Its path must start with "/plugins/%s/".', $prefix ?? '<prefix>')
            : self::mistakeInName($name, 'plugin.' . ExtensionManifest::underscored($section) . '.');
        if ($mistake !== null && $manifest !== null) {
            return $mistake;
        }
        $owner = $manifest === null && $section !== null ? $this->extensions->prefixOwner($section) : null;
        if ($owner !== null && $owner !== $plugin) {
            return \sprintf('"/plugins/%s/" belongs to the plugin %s.', $section, $owner);
        }
        if ($accepted->get($name) !== null) {
            return 'Its name is used twice.';
        }
        $isOfPlugins = preg_match(self::OF_PLUGINS, $route->getPath()) === 1;
        foreach ($accepted->all() as $otherName => $other) {
            if ((!$isOfPlugins || preg_match(self::OF_PLUGINS, $other->getPath()) === 1)
                && array_intersect($route->getMethods(), $other->getMethods()) !== []
                && self::covers($other, $route)
            ) {
                return \sprintf('Its requests already go to the route "%s" (%s).', $otherName, $other->getPath());
            }
        }
        if ($mistake !== null) {
            // The routes may be loaded more than once in a process
            $this->hints[$plugin][$name] = \sprintf('The route "%s" (%s) does not follow the rules for plugins. %s With an extension.json the shop would leave it out.', $name, $route->getPath(), $mistake);
        }

        return null;
    }

    private static function mistakeInName(string $name, string $start): ?string
    {
        return str_starts_with($name, $start) && $name !== $start ? null : \sprintf('Its name must start with "%s".', $start);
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
