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

namespace Nuevo5\AdminApi\Dashboard;

use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\PluginNames;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * All tiles and tasks. A plugin with a mistake loses its entry and is named in the log; the start page still works.
 */
class DashboardRegistry
{
    public const NAME = '/^[a-z][a-z0-9-]{0,63}$/D';

    /**
     * @var array<string, DashboardTile>|null
     */
    private ?array $tiles = null;

    /**
     * @var array<string, DashboardTask>|null
     */
    private ?array $tasks = null;

    /**
     * @param iterable<DashboardTile> $tileServices
     * @param iterable<DashboardTask> $taskServices
     */
    public function __construct(
        private readonly iterable $tileServices,
        private readonly iterable $taskServices,
        private readonly LoggerInterface $logger,
        private readonly ?ExtensionRegistry $extensions = null,
    ) {
    }

    /**
     * @return array<string, DashboardTile> by name
     */
    public function tiles(): array
    {
        return $this->tiles ??= $this->collect($this->tileServices);
    }

    /**
     * @return array<string, DashboardTask> by name, in the order of the tile
     */
    public function tasks(): array
    {
        if ($this->tasks === null) {
            $tasks = $this->collect($this->taskServices);
            uasort($tasks, static fn (DashboardTask $a, DashboardTask $b): int => $a->position() <=> $b->position());
            $this->tasks = $tasks;
        }

        return $this->tasks;
    }

    /**
     * Plugin an extension comes from (first part of its class name), null for nuevo5.
     */
    public static function plugin(object $extension): ?string
    {
        return ServiceClasses::pluginOf($extension::class);
    }

    /**
     * @template T of DashboardTile|DashboardTask
     *
     * @param iterable<T> $services
     *
     * @return array<string, T>
     */
    private function collect(iterable $services): array
    {
        $found = [];
        foreach ($services as $service) {
            try {
                $name = $service->name();
                if (preg_match(self::NAME, $name) !== 1) {
                    throw new LogicException('The name must be lower case letters, digits and hyphens.');
                }
                if ($this->extensions !== null) {
                    PluginNames::assertOwn($this->extensions, $service, $name);
                }
                if (isset($found[$name])) {
                    // The entries of nuevo5 are not replaced by a plugin, whatever the order of the services
                    if (self::plugin($found[$name]) === null || self::plugin($service) !== null) {
                        throw new LogicException(sprintf('The name "%s" belongs to %s.', $name, $found[$name]::class));
                    }
                }
                RegisteredRights::validate($service::class, $service->rights(), false);
                $found[$name] = $service;
            } catch (Throwable $exception) {
                $this->logger->error('Start page: ' . $service::class . ' is left out. ' . $exception->getMessage(), ['plugin' => ServiceClasses::pluginOf($service::class), 'exception' => $exception]);
            }
        }

        return $found;
    }
}
