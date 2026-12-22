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

namespace Nuevo5\Components\Plugin\LoadCheck;

use PDO;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Kernel;

/**
 * Kernel of a trial start: the shop with its configuration and database, but with other plugins switched on and with
 * all generated files in a directory of its own. Container, proxies and caches of the shop stay untouched.
 */
final class CheckKernel extends Kernel
{
    /**
     * @param array<string, string> $pluginDirectories
     * @param list<string>          $active
     * @param list<string>          $inactive
     * @param array<string, string> $files             see CheckPluginInitializer
     */
    public function __construct(
        string $environment,
        private readonly string $directory,
        private readonly array $pluginDirectories,
        private readonly array $active,
        private readonly array $inactive,
        private readonly array $files,
    ) {
        parent::__construct($environment, false);
    }

    public function getCacheDir(): string
    {
        return $this->directory . '/cache';
    }

    protected function initializeConfig(): void
    {
        parent::initializeConfig();

        // config.php can name directories and servers of its own, which the running shop uses
        $cache = $this->getCacheDir();
        $this->config = array_replace_recursive($this->config, [
            'plugin_directories' => $this->pluginDirectories,
            'cache' => ['backend' => 'file', 'backendOptions' => ['cache_dir' => $cache . '/general']],
            'hook' => ['proxyDir' => $cache . '/proxies'],
            'model' => ['attributeDir' => $cache . '/doctrine/attributes', 'proxyDir' => $cache . '/doctrine/proxies', 'cacheProvider' => 'Array'],
            'template' => ['cacheDir' => $cache . '/templates', 'compileDir' => $cache . '/templates'],
            'httpcache' => ['cache_dir' => $cache . '/html'],
        ]);
    }

    protected function createPluginInitializer(PDO $connection, array $pluginDirectories): PluginInitializer
    {
        return new CheckPluginInitializer($connection, $pluginDirectories, $this->active, $this->inactive, $this->files);
    }
}
