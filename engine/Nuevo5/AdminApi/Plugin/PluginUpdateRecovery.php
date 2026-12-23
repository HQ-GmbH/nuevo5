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


namespace Nuevo5\AdminApi\Plugin;

use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * For updates whose new files are in the plugin directory already (console): if the shop does not start with them, an
 * active plugin would stop it with the next request. Puts the former files back if they were kept, otherwise switches
 * the plugin off. Runs no code of the plugin in this process.
 */
final class PluginUpdateRecovery
{
    /**
     * The former files are back, the plugin is as active as before
     */
    public const RESTORED = 'restored';

    public const SWITCHED_OFF = 'switched_off';

    public function __construct(
        private readonly PluginRecords $records,
        private readonly PluginDirectories $directories,
        private readonly PluginRescue $rescue,
        private readonly PluginLoadCheck $loadCheck,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return self::RESTORED|self::SWITCHED_OFF|null null: the plugin is not switched on, nothing was changed
     */
    public function recover(string $name, PluginLoadException $exception): ?string
    {
        $plugin = $this->records->find($name, false);
        if ($plugin === null || !$plugin['active']) {
            return null;
        }

        // Once update() ran, the former files may no longer fit the tables
        $restored = $exception->getAction() === PluginLoadException::UPDATE && $this->restoreFormerFiles($plugin);
        if ($restored) {
            $this->records->forgetUpdate($name);
            $this->rescue->clearCaches();
        } else {
            $this->rescue->deactivate($plugin);
        }
        $this->logger->error(
            $restored ? 'An update of a plugin failed. Its former files are back.' : 'An update of a plugin failed. The plugin was switched off.',
            ['plugin' => $name, 'reason' => $exception->getReason()]
        );

        return $restored ? self::RESTORED : self::SWITCHED_OFF;
    }

    /**
     * @param array{namespace: string, source: string, name: string, version: string|null} $plugin
     */
    private function restoreFormerFiles(array $plugin): bool
    {
        $place = [$plugin['namespace'], $plugin['source'], $plugin['name']];
        $kept = $this->directories->previousVersion(...$place);
        if ($kept === null || $kept !== $plugin['version']) {
            return false;
        }
        try {
            $this->directories->withdraw(...$place);
            $this->directories->restore(...$place);
        } catch (RuntimeException $failure) {
            $this->logger->error('The former files of a plugin could not be put back.', ['plugin' => $plugin['name'], 'exception' => $failure]);

            return false;
        }

        return $this->loadCheck->check([$plugin['name']])->status !== PluginLoadResult::FAILED;
    }
}
