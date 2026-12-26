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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\DependencyInjection\Bridge;

use Nuevo5\Components\Cache\CacheDirectory;
use Nuevo5\Components\Cache\CacheMark;
use Nuevo5\Components\Cache\GeneralCache;
use Shopware\Components\CacheManager;
use Shopware\Components\ShopwareReleaseStruct;
use Zend_Cache;
use Zend_Cache_Backend;
use Zend_Cache_Backend_Apcu;
use Zend_Cache_Backend_File;
use Zend_Cache_Core;
use Zend_Cache_Exception;
use Zend_Db_Table_Abstract;
use Zend_Locale_Data;

/**
 * Wrapper for accessing the used zend cache instance
 * + call of Zend_Locale_Data::setCache.
 */
class Cache
{
    /**
     * @param string $backend
     * @param array  $frontendOptions
     * @param array  $backendOptions
     * @param string $cacheFingerprint fingerprint of the code (kernel parameter "nuevo5.cache_fingerprint")
     * @param string $cacheDirectory   cache directory of the kernel, where the mark is (see CacheMark)
     *
     * @throws Zend_Cache_Exception
     *
     * @return Zend_Cache_Core
     */
    public function factory($backend, $frontendOptions, $backendOptions, ShopwareReleaseStruct $release, string $cacheFingerprint = '', string $cacheDirectory = '')
    {
        $backendOptions['release'] = $release;
        $frontendOptions = self::applyCacheFingerprint($frontendOptions, $cacheFingerprint);

        $backend = $this->createBackendWithDirectory($backend, $backendOptions);
        if ($backend instanceof Zend_Cache_Backend_Apcu) {
            $frontendOptions = self::applyCacheMark($frontendOptions, CacheMark::forApcu($cacheDirectory));
        }
        $cacheCore = $this->createCacheCore($frontendOptions, $cacheDirectory);

        $cacheCore->setBackend($backend);
        if (PHP_SAPI === 'cli' && $backend instanceof Zend_Cache_Backend_File && CacheMark::isNewForConsole($cacheDirectory)) {
            // Not via the core: this is no new change
            $backend->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, [CacheManager::ITEM_TAG_CONFIG, CacheManager::ITEM_TAG_PLUGIN]);
        }

        Zend_Locale_Data::setCache($cacheCore);
        Zend_Db_Table_Abstract::setDefaultMetadataCache($cacheCore);

        return $cacheCore;
    }

    /**
     * Includes the fingerprint of the code in the prefix of the cache ids. APCu of PHP-FPM and Redis outlive an
     * update; with an unchanged prefix PHP-FPM would keep reading data of the previous code state (the default
     * prefix only depends on the cache directory, i.e. the revision of the kernel).
     *
     * @param array<string, mixed> $frontendOptions
     *
     * @return array<string, mixed>
     */
    public static function applyCacheFingerprint(array $frontendOptions, string $cacheFingerprint): array
    {
        if ($cacheFingerprint === '') {
            return $frontendOptions;
        }

        // Zend_Cache_Core only accepts [a-zA-Z0-9_] in ids; md5() keeps the format of the default prefix
        $frontendOptions['cache_id_prefix'] = md5((string) ($frontendOptions['cache_id_prefix'] ?? '') . $cacheFingerprint);

        return $frontendOptions;
    }

    /**
     * The mark stays legible in the ids: CacheMark finds the entries of the former one by it.
     *
     * @param array<string, mixed> $frontendOptions
     *
     * @return array<string, mixed>
     */
    private static function applyCacheMark(array $frontendOptions, string $mark): array
    {
        if ($mark !== '') {
            $frontendOptions['cache_id_prefix'] = ($frontendOptions['cache_id_prefix'] ?? '') . '_' . $mark . '_';
        }

        return $frontendOptions;
    }

    /**
     * Creates the directories of the cache if they are missing. The cache can be cleared while the backend checks them.
     *
     * @param string               $backend
     * @param array<string, mixed> $backendOptions
     *
     * @throws Zend_Cache_Exception
     */
    private function createBackendWithDirectory($backend, $backendOptions): Zend_Cache_Backend
    {
        $directories = array_filter([
            $backendOptions['cache_dir'] ?? null,
            $backendOptions['slow_backend_options']['cache_dir'] ?? null,
        ], '\is_string');

        for ($attempt = 1;; ++$attempt) {
            foreach ($directories as $directory) {
                CacheDirectory::ensure($directory);
            }

            try {
                return $this->createBackend($backend, $backendOptions);
            } catch (Zend_Cache_Exception $exception) {
                if ($attempt === 3) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * @param string $backend
     * @param array  $backendOptions
     *
     * @return Zend_Cache_Backend
     */
    private function createBackend($backend, $backendOptions)
    {
        if (strtolower($backend) === 'auto') {
            $backend = $this->createAutomaticBackend($backendOptions);
        } else {
            if (strtolower($backend) === 'apc') {
                $backend = 'apcu';
            }

            $backend = Zend_Cache::_makeBackend($backend, $backendOptions);
        }

        return $backend;
    }

    /**
     * @param array $backendOptions
     *
     * @return Zend_Cache_Backend
     */
    private function createAutomaticBackend($backendOptions = [])
    {
        if ($this->isApcuAvailable()) {
            $backend = new Zend_Cache_Backend_Apcu($backendOptions);
        } else {
            $backend = new Zend_Cache_Backend_File($backendOptions);
        }

        return $backend;
    }

    /**
     * @return bool
     */
    private function isApcuAvailable()
    {
        if (PHP_SAPI === 'cli') {
            return false;
        }

        if (!\extension_loaded('apcu')) {
            return false;
        }

        if (!\ini_get('apc.enabled')) {
            return false;
        }

        return true;
    }

    /**
     * @param array $frontendOptions
     *
     * @return Zend_Cache_Core
     */
    private function createCacheCore($frontendOptions, string $cacheDirectory)
    {
        return new GeneralCache($frontendOptions, $cacheDirectory);
    }
}
