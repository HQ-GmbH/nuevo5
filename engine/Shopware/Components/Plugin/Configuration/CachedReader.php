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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Plugin\Configuration;

use Closure;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Shopware\Components\CacheManager;
use Shopware\Components\Plugin\Configuration\Layers\ConfigurationLayerInterface;
use Zend_Cache_Core;
use Zend_Cache_Exception;

class CachedReader implements ReaderInterface
{
    /**
     * @var ConfigurationLayerInterface
     */
    private $layer;

    /**
     * @var Zend_Cache_Core
     */
    private $cache;

    /**
     * @var (Closure(): SettingSecrets)|null
     */
    private ?Closure $secrets;

    /**
     * @param (Closure(): SettingSecrets)|null $secrets only needed for encrypted settings, therefore made on demand
     */
    public function __construct(ConfigurationLayerInterface $lastLayer, Zend_Cache_Core $cache, ?Closure $secrets = null)
    {
        $this->secrets = $secrets;
        $this->layer = $lastLayer;
        $this->cache = $cache;
    }

    public function getByPluginName(string $pluginName, ?int $shopId = null): array
    {
        $cacheKey = $this->buildCacheKey($pluginName, $shopId);

        if ($this->cache->test($cacheKey) !== false) {
            $cacheResult = $this->cache->load($cacheKey, true);

            if (\is_array($cacheResult) && $this->secrets !== null && self::hasSecrets($cacheResult)) {
                // nuevo5: encrypted settings stay encrypted in the cache; null: the key has changed since
                $cacheResult = ($this->secrets)()->openFromCache($pluginName, $cacheResult);
            }
            if (\is_array($cacheResult)) {
                return $cacheResult;
            }
        }

        $secrets = $this->secrets !== null ? ($this->secrets)() : null;
        $failures = $secrets?->failures();
        $readValues = $this->layer->readValues($pluginName, $shopId);
        if ($secrets?->failures() !== $failures) {
            return $readValues;
        }

        try {
            $this->cache->save(
                $secrets?->sealForCache($pluginName, $readValues) ?? $readValues,
                $cacheKey,
                [CacheManager::ITEM_TAG_CONFIG, CacheManager::ITEM_TAG_PLUGIN_CONFIG . strtolower($pluginName)],
                86400
            );
        } catch (Zend_Cache_Exception $e) {
            // progress normally
        }

        return $readValues;
    }

    /**
     * nuevo5: whether there are encrypted settings (SecretEnvelope::PREFIX), without loading the classes for them.
     *
     * @internal
     *
     * @param array<array-key, mixed> $settings
     */
    public static function hasSecrets(array $settings): bool
    {
        foreach ($settings as $value) {
            if (\is_string($value) && str_starts_with($value, 'nuevo5-secret:')) {
                return true;
            }
        }

        return false;
    }

    public function buildCacheKey(string $pluginName, ?int $shopId = null): string
    {
        return $shopId ? $shopId . $pluginName : $pluginName;
    }
}
