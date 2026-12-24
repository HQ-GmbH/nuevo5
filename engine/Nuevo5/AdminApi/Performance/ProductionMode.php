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

namespace Nuevo5\AdminApi\Performance;

use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\Components\HttpCache\CacheServers;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Plugin\Plugin;

/**
 * Production mode: the shop delivers finished pages from the HTTP cache. It is on while the plugin "HttpCache" is
 * active, as in the classic performance module, and only works if the cache is not switched off in config.php or if a
 * cache server stands in front of the shop.
 */
final class ProductionMode
{
    private const PLUGIN = 'HttpCache';

    /**
     * @param array<string, mixed> $httpCache parameter shopware.httpcache
     */
    public function __construct(
        private readonly ModelManager $models,
        private readonly InstallerService $installer,
        private readonly CacheCleaner $cleaner,
        private readonly array $httpCache,
        private readonly CacheServers $cacheServers,
    ) {
    }

    /**
     * @return array{available: bool, active: bool, serverEnabled: bool}
     */
    public function state(): array
    {
        $plugin = $this->plugin();

        return [
            'available' => $plugin !== null,
            'active' => $plugin !== null && $plugin->getActive() && $plugin->getInstalled() !== null,
            // A cache server in front of the shop takes the place of the built-in cache, which is then switched off
            'serverEnabled' => !empty($this->httpCache['enabled']) || $this->cacheServers->addresses() !== [],
        ];
    }

    /**
     * @return bool false if the plugin is missing
     */
    public function set(bool $active): bool
    {
        $plugin = $this->plugin();
        if ($plugin === null) {
            return false;
        }
        if ($this->state()['active'] === $active) {
            return true;
        }
        if ($active) {
            if ($plugin->getInstalled() === null) {
                $this->installer->installPlugin($plugin);
            }
            $this->installer->activatePlugin($plugin);
        } else {
            $this->installer->deactivatePlugin($plugin);
        }
        // The list of active plugins is cached; pages of an earlier time must not come back
        $this->cleaner->clear([CacheCleaner::CONFIG, CacheCleaner::HTTP]);

        return true;
    }

    private function plugin(): ?Plugin
    {
        return $this->models->getRepository(Plugin::class)->findOneBy(['name' => self::PLUGIN]);
    }
}
