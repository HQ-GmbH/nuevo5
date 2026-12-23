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

use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds what services bring to a register: first everything of the core, where a mistake is an exception, then the
 * entries of plugins, where a mistake only costs this entry. So a plugin can never take the name of a core entry.
 */
final class PluginEntries
{
    /**
     * Services with a function that returns their entries; without one the service is the entry.
     *
     * @template S of object
     *
     * @param iterable<S>                         $services
     * @param (Closure(S): iterable<object>)|null $entries
     *
     * @return list<array{0: object, 1: Closure(): iterable<object>}>
     */
    public static function of(iterable $services, ?Closure $entries = null): array
    {
        $list = [];
        foreach ($services as $service) {
            $list[] = [$service, static fn (): iterable => $entries !== null ? $entries($service) : [$service]];
        }

        return $list;
    }

    /**
     * @param list<array{0: object, 1: Closure(): iterable<object>}> $sources see of()
     * @param Closure                                                $add     gets the entry and its service, throws if the entry has a mistake
     * @param (Closure(string): void)|null                           $leftOut gets the plugin of every mistake
     */
    public static function add(array $sources, Closure $add, LoggerInterface $logger, ?Closure $leftOut = null): void
    {
        $ofPlugins = [];
        foreach ($sources as [$service, $entries]) {
            $plugin = ServiceClasses::pluginOf($service::class);
            if ($plugin !== null) {
                $ofPlugins[] = [$plugin, $service, $entries];
                continue;
            }
            foreach ($entries() as $entry) {
                $add($entry, $service);
            }
        }
        foreach ($ofPlugins as [$plugin, $service, $entries]) {
            $report = static function (Throwable $exception) use ($logger, $plugin, $service, $leftOut): void {
                $logger->error(\sprintf('Plugin %s: an entry of %s is left out. %s', $plugin, $service::class, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
                if ($leftOut !== null) {
                    $leftOut($plugin);
                }
            };
            try {
                foreach ($entries() as $entry) {
                    try {
                        $add($entry, $service);
                    } catch (Throwable $exception) {
                        $report($exception);
                    }
                }
            } catch (Throwable $exception) {
                $report($exception);
            }
        }
    }
}
