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

use IteratorAggregate;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Contracts\Service\ServiceProviderInterface;
use Throwable;
use Traversable;

/**
 * Services with a tag of the SDK, those of the core first. A plugin with a mistake loses its service and is named in the
 * log, the others work.
 *
 * Takes a locator, not an iterator: an iterator does not go on after a service that cannot be created. An error in a
 * service of the core stays an error.
 *
 * @template T of object
 *
 * @implements IteratorAggregate<string, T>
 */
final class PluginServices implements IteratorAggregate
{
    /**
     * Plugins by service id
     *
     * @var array<string, string>
     */
    private array $missing = [];

    /**
     * @param ServiceProviderInterface<T> $services
     */
    public function __construct(
        private readonly ServiceProviderInterface $services,
        private readonly ServiceClasses $classes,
        private readonly ExtensionRegistry $extensions,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return Traversable<string, T> by service id
     */
    public function getIterator(): Traversable
    {
        foreach ($this->ids() as $id) {
            $service = $this->get($id);
            if ($service !== null) {
                yield $id => $service;
            }
        }
    }

    /**
     * Ids of all services, those of the core first. Creates none.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        $ids = array_map(strval(...), array_keys($this->services->getProvidedServices()));
        $isOfPlugin = fn (string $id): bool => $this->classes->plugin($id) !== null;

        return [...array_filter($ids, static fn (string $id): bool => !$isOfPlugin($id)), ...array_filter($ids, $isOfPlugin)];
    }

    /**
     * One service, null if it is left out.
     *
     * @return T|null
     */
    public function get(string $id): ?object
    {
        $plugin = $this->classes->plugin($id);
        if ($plugin === null) {
            return $this->services->get($id);
        }
        $service = $this->create($id, $plugin);
        if ($service === null) {
            $this->missing[$id] = $plugin;
        }

        return $service;
    }

    /**
     * Services left out so far.
     *
     * @return array<string, string> plugin by service id
     */
    public function missing(): array
    {
        return $this->missing;
    }

    /**
     * @return T|null
     */
    private function create(string $id, string $plugin): ?object
    {
        $problem = $this->extensions->serverProblem($plugin);
        if ($problem !== null) {
            $level = \in_array($problem->status, [SdkStatus::TOO_OLD, SdkStatus::TOO_NEW], true) ? LogLevel::WARNING : LogLevel::ERROR;
            $this->logger->log($level, \sprintf('Plugin %s: its services for the backend are left out. %s', $plugin, $problem->reason('en')), ['plugin' => $plugin]);

            return null;
        }
        try {
            return $this->services->get($id);
        } catch (Throwable $exception) {
            $this->logger->error(\sprintf('Plugin %s: the service "%s" is left out. %s', $plugin, $id, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);

            return null;
        }
    }
}
