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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Shopware\Components\CacheManager;
use Shopware\Components\ShopwareReleaseStruct;
use Shopware\Models\Shop\Shop;

/**
 * Shopware Config Model
 */
class Shopware_Components_Config implements ArrayAccess
{
    /**
     * @var Shop|null
     */
    protected $_shop;

    /**
     * @var Zend_Cache_Core
     */
    protected $_cache;

    /**
     * @var bool|int
     */
    protected $_cacheTime = false;

    /**
     * @var string[]
     */
    protected $_cacheTags = [CacheManager::ITEM_TAG_CONFIG];

    /**
     * @var array
     */
    protected $_data;

    /**
     * @var Connection
     */
    protected $_db;

    /**
     * @var ShopwareReleaseStruct
     */
    protected $release;

    /**
     * @var (Closure(): SettingSecrets)|null made on demand, most pages need no encrypted setting
     */
    private ?Closure $secrets = null;

    /**
     * Whether the settings come from the cache
     */
    private bool $isCached = false;

    public function __construct(array $config)
    {
        $this->release = $config['release'];

        if (isset($config['cache'])
            && $config['cache'] instanceof Zend_Cache_Core) {
            $this->_cache = $config['cache'];
        }
        if (isset($config['db'])
            && $config['db'] instanceof Connection) {
            $this->_db = $config['db'];
        }
        if (isset($config['secrets'])
            && $config['secrets'] instanceof Closure) {
            $this->secrets = $config['secrets'];
        }
        if (isset($config['shop'])) {
            $this->setShop($config['shop']);
        } else {
            $this->load();
        }
    }

    /**
     * Magic getter
     *
     * @param string $name
     *
     * @return bool
     */
    public function __isset($name)
    {
        return $this->offsetExists($name);
    }

    /**
     * Magic getter
     *
     * @param string $name
     *
     * @return mixed config value
     */
    public function __get($name)
    {
        return $this->offsetGet($name);
    }

    /**
     * Magic setter
     *
     * @param string $name
     */
    public function __set($name, $value)
    {
        $this->offsetSet($name, $value);
    }

    /**
     * Magic caller method
     *
     * @param string $name
     * @param array  $args
     */
    public function __call($name, $args = null)
    {
        return $this->get($name);
    }

    /**
     * @param Shop $shop
     *
     * @return Shopware_Components_Config
     */
    public function setShop($shop)
    {
        $this->_shop = $shop;
        $this->load();
        $this->offsetSet('host', $shop->getHost());
        $this->offsetSet('basePath', $shop->getHost() . $shop->getBasePath());
        if ($shop->getTitle() !== null) {
            $this->offsetSet('shopName', $shop->getTitle());
        }

        return $this;
    }

    /**
     * Format name method
     *
     * @param string $name
     *
     * @return string
     */
    public function formatName($name)
    {
        if (str_starts_with($name, 's') && preg_match('#^s[A-Z]#', $name)) {
            $name = substr($name, 1);
        }

        return str_replace('_', '', strtolower($name));
    }

    /**
     * Get config by namespace (form). Each config name is unique by namespace + name
     *
     * @param string $namespace
     * @param string $name
     */
    public function getByNamespace($namespace, $name, $default = null)
    {
        return $this->get($namespace . '::' . $name, $default);
    }

    /**
     * @param string     $name
     * @param mixed|null $default
     *
     * @return mixed config value
     */
    public function get($name, $default = null)
    {
        $value = $this->offsetGet($name);

        return $value !== null ? $value : $default;
    }

    /**
     * @param string|mixed $name config name
     *
     * @return mixed config value
     *
     * @deprecated - Native return and parameter type will be added with Shopware 5.8
     */
    #[ReturnTypeWillChange]
    public function offsetGet($name)
    {
        if (!isset($this->_data[$name])) {
            $baseName = $this->formatName($name);
            if (!isset($this->_data[$baseName])) {
                $this->_data[$baseName] = null;
            }
            $this->_data[$name] = &$this->_data[$baseName];
        }

        return self::isSecret($this->_data[$name]) ? $this->open($name) : $this->_data[$name];
    }

    /**
     * @param string|mixed $name config name
     *
     * @return void
     *
     * @deprecated - Native return and parameter type will be added with Shopware 5.8
     */
    #[ReturnTypeWillChange]
    public function offsetUnset($name)
    {
        $this->_data[$name] = null;
    }

    /**
     * @param string|mixed $name config name
     *
     * @return bool
     *
     * @deprecated - Native return and parameter type will be added with Shopware 5.8
     */
    #[ReturnTypeWillChange]
    public function offsetExists($name)
    {
        if (!isset($this->_data[$name])) {
            $baseName = $this->formatName($name);

            return isset($this->_data[$baseName]) && $this->offsetGet($baseName) !== null;
        }

        return $this->offsetGet($name) !== null;
    }

    /**
     * @param string|mixed $name  config name
     * @param mixed        $value config value
     *
     * @deprecated - Native return and parameter type will be added with Shopware 5.8
     * @deprecated - Will not return anything anymore with Shopware 5.8
     */
    #[ReturnTypeWillChange]
    public function offsetSet($name, $value)
    {
        $baseName = $this->formatName($name);

        return $this->_data[$baseName] = $value;
    }

    /**
     * Load data from cache or database
     */
    protected function load()
    {
        if ($this->_cache !== null) {
            $cacheId = $this->cacheId();
            // nuevo5: encrypted settings stay encrypted in the cache and here, see open()
            $data = $this->_cache->load($cacheId);
            $this->isCached = \is_array($data);
            if (!$this->isCached) {
                $data = $this->readData();
                $this->saveData($data, $cacheId);
            }
            $this->_data = $data;
        } else {
            $this->isCached = false;
            $this->_data = $this->readData();
        }
    }

    /**
     * Read data with translations from database
     *
     * @return array
     */
    protected function readData()
    {
        $builder = $this->_db->createQueryBuilder();
        $builder
            ->select(
                'e.id',
                'LOWER(REPLACE(e.name, "_", "")) as name',
                'COALESCE(currentShop.value, parentShop.value, fallbackShop.value, e.value) as value',
                'LOWER(REPLACE(forms.name, "_", "")) as form',
                'currentShop.value as currentShopval',
                'parentShop.value as parentShopval',
                'fallbackShop.value as fallbackShopval',
            )
            ->from('s_core_config_elements', 'e')
            ->leftJoin(
                'e',
                's_core_config_values',
                'currentShop',
                'currentShop.element_id = e.id AND currentShop.shop_id = :currentShopId'
            )
            ->leftJoin(
                'e',
                's_core_config_values',
                'parentShop',
                'parentShop.element_id = e.id AND parentShop.shop_id = :parentShopId'
            )
            ->leftJoin(
                'e',
                's_core_config_values',
                'fallbackShop',
                'fallbackShop.element_id = e.id AND fallbackShop.shop_id = :fallbackShopId'
            )
            ->leftJoin('e', 's_core_config_forms', 'forms', 'forms.id = e.form_id')
            // Prefer core configs over plugin, plugin config without namespace is deprecated and will be removed with 5.9
            ->orderBy('forms.plugin_id', 'DESC');

        $builder->setParameters([
            'fallbackShopId' => 1, // Shop parent id
            'parentShopId' => isset($this->_shop) && $this->_shop->getMain() !== null ? $this->_shop->getMain()->getId() : 1,
            'currentShopId' => isset($this->_shop) ? $this->_shop->getId() : null,
        ]);

        $data = $builder->executeQuery()->fetchAllAssociative();

        $result = [];
        foreach ($data as $row) {
            $value = !empty($row['value']) ? @unserialize($row['value'], ['allowed_classes' => false]) : null;
            // nuevo5: encrypted values stay encrypted here, open() decrypts them
            if (self::isSecret($value)) {
                $value = $this->secrets !== null ? ($this->secrets)()->own((int) $row['id'], $value) : null;
            }
            $result[$row['name']] = $value;
            // Take namespaces (form names) into account
            $result[$row['form'] . '::' . $row['name']] = $value;
        }

        $result['version'] = $this->release->getVersion();
        $result['revision'] = $this->release->getRevision();
        $result['versiontext'] = $this->release->getVersionText();

        return $result;
    }

    /**
     * Opens an encrypted setting when it is needed: most pages need none.
     */
    private function open(string $name): mixed
    {
        $stored = $this->_data[$name];
        $secrets = $this->secrets !== null ? ($this->secrets)() : null;
        $value = $secrets?->openOwn($stored);
        if ($value === null && $this->isCached && $this->_cache !== null) {
            // The key may have changed since the settings were cached
            $this->isCached = false;
            $data = $this->readData();
            // Names of plugins contain the name of the form, others may be written differently
            $key = isset($data[$name]) ? $name : $this->formatName($name);
            if (($data[$key] ?? null) !== $stored) {
                $this->saveData($data, $this->cacheId());
                foreach ($data as $other => $new) {
                    if (self::isSecret($this->_data[$other] ?? null)) {
                        $this->_data[$other] = $new;
                    }
                }
                $value = $secrets?->openOwn($data[$key] ?? null);
            }
        }

        return $this->_data[$name] = $value;
    }

    /**
     * Same as SecretEnvelope::isEnvelope(), without loading a class with every page.
     */
    private static function isSecret(mixed $value): bool
    {
        return \is_string($value) && str_starts_with($value, 'nuevo5-secret:');
    }

    private function cacheId(): string
    {
        return CacheManager::ITEM_TAG_CONFIG . ($this->_shop !== null ? '_' . $this->_shop->getId() : '');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveData(array $data, string $cacheId): void
    {
        $this->_cache?->save($data, $cacheId, $this->_cacheTags, $this->_cacheTime);
    }
}
