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

namespace Nuevo5\PluginSdk\Extension;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Internal\SdkStatus;
use Psr\Log\LoggerInterface;

/**
 * Manifests and status of the plugins, each read at most once per request.
 *
 * There are two levels. The server status ({@see self::serverStatus()}) decides whether the services of a plugin are
 * used. Mistakes in the files for the browser ({@see self::filesProblem()}) and missing rights of a user only concern
 * the backend, never the services.
 */
final class ExtensionRegistry
{
    /**
     * @var array<string, ExtensionManifest|null>
     */
    private array $manifests = [];

    /**
     * @var array<string, ExtensionProblem|null>
     */
    private array $problems = [];

    /**
     * @var array<string, int>|null
     */
    private ?array $order = null;

    public function __construct(
        private readonly PluginFolders $folders,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Null if the plugin has no manifest or the shop does not know it.
     */
    public function manifest(string $plugin): ?ExtensionManifest
    {
        if (!\array_key_exists($plugin, $this->manifests)) {
            $directory = $this->folders->find($plugin);
            $manifest = $directory !== null ? ExtensionManifest::read($directory) : null;
            if ($manifest !== null && $manifest->unknown !== []) {
                $this->logger->warning(\sprintf('Plugin %s: extension.json has unknown fields: %s.', $plugin, implode(', ', $manifest->unknown)), ['plugin' => $plugin]);
            }
            $this->manifests[$plugin] = $manifest;
        }

        return $this->manifests[$plugin];
    }

    /**
     * Active plugins with a manifest, the one installed first comes first.
     *
     * @return list<string>
     */
    public function plugins(): array
    {
        $plugins = array_values(array_filter(array_keys($this->folders->active()), fn (string $plugin): bool => $this->manifest($plugin) !== null));

        return \count($plugins) > 1 ? $this->sort($plugins) : $plugins;
    }

    /**
     * Whether the services of a plugin may be used, null if it has no manifest.
     *
     * @return SdkStatus::OK|SdkStatus::TOO_OLD|SdkStatus::TOO_NEW|ExtensionProblem::INVALID_MANIFEST|ExtensionProblem::PREFIX_TAKEN|null
     */
    public function serverStatus(string $plugin): ?string
    {
        if ($this->manifest($plugin) === null) {
            return null;
        }
        /** @var SdkStatus::TOO_OLD|SdkStatus::TOO_NEW|ExtensionProblem::INVALID_MANIFEST|ExtensionProblem::PREFIX_TAKEN|null $status */
        $status = $this->serverProblem($plugin)?->status;

        return $status ?? SdkStatus::OK;
    }

    public function serverProblem(string $plugin): ?ExtensionProblem
    {
        $manifest = $this->manifest($plugin);
        if ($manifest === null) {
            return null;
        }
        if (!\array_key_exists($plugin, $this->problems)) {
            $problem = $manifest->problem;
            $sharing = $problem === null ? $this->sharingPrefix($plugin) : [];
            if ($sharing !== []) {
                $sharing[] = $plugin;
                $first = $this->sort($sharing)[0];
                $problem = $first !== $plugin ? new ExtensionProblem(ExtensionProblem::PREFIX_TAKEN, 'prefix_taken', $first) : null;
            }
            $this->problems[$plugin] = $problem;
        }

        return $this->problems[$plugin];
    }

    /**
     * Mistakes that only keep the files for the browser from being loaded.
     */
    public function filesProblem(string $plugin, ?ExtensionFiles $files = null): ?ExtensionProblem
    {
        $manifest = $this->manifest($plugin);
        $directory = $this->folders->find($plugin);
        if ($manifest === null || $directory === null) {
            return null;
        }
        if ($this->folders->publicPath($plugin) === null) {
            return new ExtensionProblem(ExtensionProblem::NOT_PUBLIC, 'not_public');
        }

        return ($files ?? ExtensionFiles::read($directory, $manifest))->problem;
    }

    /**
     * Other active plugins that name the same prefix.
     *
     * @return list<string>
     */
    public function sharingPrefix(string $plugin): array
    {
        $prefix = $this->manifest($plugin)?->prefix;

        return $prefix === null ? [] : array_values(array_filter(
            array_keys($this->folders->active()),
            fn (string $other): bool => $other !== $plugin
                && $this->manifest($other)?->prefix === $prefix
                && $this->manifest($other)->problem?->status !== ExtensionProblem::INVALID_MANIFEST
        ));
    }

    /**
     * Active plugin that has the prefix, null if it is free.
     *
     * @param string|null $except plugin that does not count
     */
    public function prefixOwner(string $prefix, ?string $except = null): ?string
    {
        foreach ($this->plugins() as $plugin) {
            if ($plugin !== $except && $this->manifest($plugin)?->prefix === $prefix && $this->manifest($plugin)->problem?->status !== ExtensionProblem::INVALID_MANIFEST) {
                return $plugin;
            }
        }

        return null;
    }

    /**
     * The plugin installed first has the smallest id. Plugins without a row (trial start) come last.
     *
     * @param list<string> $plugins
     *
     * @return ($plugins is non-empty-list<string> ? non-empty-list<string> : list<string>)
     */
    private function sort(array $plugins): array
    {
        if ($this->order === null) {
            $this->order = [];
            $rows = $this->connection->fetchAllAssociative(
                "SELECT id, name FROM s_core_plugins WHERE name IN (?) AND namespace IN ('ShopwarePlugins', 'ProjectPlugins')",
                [array_keys($this->folders->active())],
                [ArrayParameterType::STRING]
            );
            foreach ($rows as $row) {
                $this->order[(string) $row['name']] = (int) $row['id'];
            }
        }
        $order = $this->order;
        usort($plugins, static fn (string $a, string $b): int => [$order[$a] ?? \PHP_INT_MAX, $a] <=> [$order[$b] ?? \PHP_INT_MAX, $b]);

        return $plugins;
    }
}
