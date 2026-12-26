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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\ORM\AbstractQuery;
use Shopware\Components\CacheManager;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Compiler;
use Shopware\Components\Theme\PathResolver;
use Shopware\Models\Shop\Shop;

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
 */
class Shopware_Controllers_Backend_Cache extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @var CacheManager
     */
    protected $cacheManager;

    /**
     * {@inheritdoc}
     */
    public function preDispatch()
    {
        parent::preDispatch();

        $this->cacheManager = $this->get(CacheManager::class);
    }

    /**
     * Cache info action
     */
    public function getInfoAction()
    {
        $data = [
            $this->cacheManager->getConfigCacheInfo(),
            $this->cacheManager->getHttpCacheInfo($this->Request()),
            $this->cacheManager->getTemplateCacheInfo(),
            $this->cacheManager->getThemeCacheInfo(),
            $this->cacheManager->getShopwareProxyCacheInfo(),
            $this->cacheManager->getDoctrineProxyCacheInfo(),
            $this->cacheManager->getOpCacheCacheInfo(),
        ];

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Clear cache action
     *
     * @throws Zend_Cache_Exception
     */
    public function clearCacheAction()
    {
        $selected = $this->Request()->getPost('cache', []);
        $cache = (\is_array($selected) ? $selected : []) + array_fill_keys(['config', 'template', 'backend', 'search', 'proxy'], '');
        // These caches lie outside the cache that is cleaned here
        $separate = array_fill_keys([CacheManager::CACHE_TAG_HTTP, CacheManager::CACHE_TAG_THEME, CacheManager::CACHE_TAG_TEMPLATE], true);
        $onlySeparate = array_diff_key(array_filter($cache, static fn (mixed $value): bool => $value === 'on'), $separate) === [] && \in_array('on', $cache, true);

        $cacheInstance = $this->container->get('cache');

        $capabilities = $cacheInstance->getBackend()->getCapabilities();

        if (empty($capabilities['tags'])) {
            if ($cache['config'] === 'on' || $cache['template'] === 'on') {
                $cacheInstance->clean();
            }
        } else {
            $tags = [];
            if ($cache['config'] === 'on' || $cache['backend'] === 'on') {
                $tags[] = CacheManager::ITEM_TAG_CONFIG;
                $tags[] = CacheManager::ITEM_TAG_PLUGIN;
            }
            if ($cache['search'] === 'on') {
                $tags[] = CacheManager::ITEM_TAG_SEARCH;
            }
            if ($cache['backend'] === 'on') {
                $tags[] = CacheManager::ITEM_TAG_CONFIG;
            }
            if ($cache['proxy'] === 'on') {
                $tags[] = CacheManager::ITEM_TAG_MODELS;
            }
            if (!empty($tags)) {
                $cacheInstance->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags);
            } elseif (!$onlySeparate) {
                $cacheInstance->clean();
            }
        }

        $cacheTags = [];

        foreach ($cache as $cacheTag => $value) {
            if ($value === 'on') {
                if ($cacheTag === 'frontend') {
                    $cacheTags[] = CacheManager::CACHE_TAG_CONFIG;
                    $cacheTags[] = CacheManager::CACHE_TAG_TEMPLATE;
                    $cacheTags[] = CacheManager::CACHE_TAG_THEME;
                    $cacheTags[] = CacheManager::CACHE_TAG_HTTP;
                } elseif ($cacheTag === 'backend') {
                    $cacheTags[] = CacheManager::CACHE_TAG_CONFIG;
                    $cacheTags[] = CacheManager::CACHE_TAG_TEMPLATE;
                } else {
                    $cacheTags[] = $cacheTag;
                }
            }
        }

        $this->cacheManager->clearByTags($cacheTags);

        $this->View()->assign([
            'success' => true,
        ]);
    }

    /**
     * Warms up the cache for a theme shop
     */
    public function themeCacheWarmUpAction()
    {
        $shopId = $this->Request()->get('shopId');

        $repository = $this->get(ModelManager::class)->getRepository(Shop::class);

        $query = $repository->getShopsWithThemes(['shop.id' => $shopId]);

        /** @var Shop|null $shop */
        $shop = $query->getResult(
            AbstractQuery::HYDRATE_OBJECT
        )[0];

        if (!$shop) {
            $this->View()->assign([
                'success' => false,
            ]);

            return;
        }

        if ($shop->getMain()) {
            $shop = $shop->getMain();
        }

        try {
            /** @var Compiler $compiler */
            $compiler = $this->container->get('theme_compiler');
            $compiler->compileJavascript('new', $shop->getTemplate(), $shop);
            $compiler->compileLess('new', $shop->getTemplate(), $shop);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);

            return;
        }

        $this->View()->assign([
            'success' => true,
        ]);
    }

    public function moveThemeFilesAction()
    {
        $repository = $this->get(ModelManager::class)->getRepository(Shop::class);
        $shops = $repository->getShopsWithThemes()->getResult();
        $compiler = $this->container->get('theme_compiler');
        $pathResolver = $this->container->get(PathResolver::class);

        $time = time();

        foreach ($shops as $shop) {
            $oldTimestamp = (int) $compiler->getThemeTimestamp($shop);
            if ($oldTimestamp === $time) {
                ++$time;
            }

            $new = $pathResolver->getCssFilePath($shop, 'new');
            if (!file_exists($new)) {
                continue;
            }

            rename(
                $pathResolver->getCssFilePath($shop, 'new'),
                $pathResolver->getCssFilePath($shop, $time)
            );

            rename(
                $pathResolver->getJsFilePath($shop, 'new'),
                $pathResolver->getJsFilePath($shop, $time)
            );

            $compiler->clearThemeCache($shop, $oldTimestamp);
            $compiler->createThemeTimestamp($shop, $time);
        }
    }

    /**
     * Clear cache action
     */
    public function clearDirectAction()
    {
        $cache = $this->Request()->getQuery('cache');
        switch ($cache) {
            case 'Config':
                $this->cacheManager->clearHttpCache();
                $this->cacheManager->clearTemplateCache();
                $this->cacheManager->clearConfigCache();
                $this->cacheManager->clearSearchCache();
                $this->cacheManager->clearProxyCache();
                break;
            default:
                break;
        }
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->setAclResourceName('performance');
        $this->addAclPermissions('read', ['getInfo']);
        $this->addAclPermissions('update', ['config']);
        $this->addAclPermissions('clear', ['clearDirect']);
        // Installing plugins, changing a theme and the first run wizard clear caches as well.
        $this->addAclPermissionAnyOf(
            [
                ['performance', 'clear'],
                ['pluginmanager', 'install'],
                ['pluginmanager', 'update'],
                ['theme', 'changeTheme'],
                ['theme', 'configureTheme'],
                ['theme', 'configureSystem'],
                ['config', 'update'],
            ],
            ['clearCache', 'themeCacheWarmUp', 'moveThemeFiles']
        );
    }
}
