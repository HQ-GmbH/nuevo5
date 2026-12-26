<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Plugin;

use Closure;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Shopware\Components\CacheManager;
use Shopware\Components\Plugin\Configuration\CachedReader;
use Shopware\Models\Shop\Shop;
use Zend_Cache_Core as Cache;

/**
 * @deprecated since 5.7 and removed in 5.9. Use `Shopware\Components\Plugin\Configuration\CachedReader` instead
 */
class CachedConfigReader implements ConfigReader
{
    /**
     * @var ConfigReader
     */
    private $reader;

    /**
     * @var Cache
     */
    private $cache;

    /**
     * @var (Closure(): SettingSecrets)|null
     */
    private ?Closure $secrets;

    /**
     * @param (Closure(): SettingSecrets)|null $secrets only needed for encrypted settings, therefore made on demand
     */
    public function __construct(ConfigReader $reader, Cache $cache, ?Closure $secrets = null)
    {
        $this->secrets = $secrets;
        $this->reader = $reader;
        $this->cache = $cache;
    }

    /**
     * {@inheritdoc}
     */
    public function getByPluginName($pluginName, ?Shop $shop = null)
    {
        if ($shop) {
            $cacheKey = $pluginName . $shop->getId();
        } else {
            $cacheKey = $pluginName;
        }

        if ($this->cache->test($cacheKey)) {
            $config = $this->cache->load($cacheKey, true);

            // nuevo5: the cache can be cleared after the check, and the key of encrypted settings can change
            if (\is_array($config) && $this->secrets !== null && CachedReader::hasSecrets($config)) {
                $config = ($this->secrets)()->openFromCache($pluginName, $config);
            }
            if (\is_array($config)) {
                return $config;
            }
        }

        $secrets = $this->secrets !== null ? ($this->secrets)() : null;
        $failures = $secrets?->failures();
        $config = $this->reader->getByPluginName($pluginName, $shop);
        if ($secrets?->failures() !== $failures) {
            return $config;
        }

        $this->cache->save($secrets?->sealForCache($pluginName, $config) ?? $config, $cacheKey, [CacheManager::ITEM_TAG_CONFIG, CacheManager::ITEM_TAG_PLUGIN_CONFIG . strtolower($pluginName)], 86400);

        return $config;
    }
}
