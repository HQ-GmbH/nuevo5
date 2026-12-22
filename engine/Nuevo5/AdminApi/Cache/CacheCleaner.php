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

namespace Nuevo5\AdminApi\Cache;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware\Components\CacheManager;
use Throwable;
use Zend_Cache;
use Zend_Cache_Backend_ExtendedInterface;
use Zend_Cache_Core;

/**
 * Clears caches of the shop, for the caches page and for every module that needs it after a change (plugins, themes,
 * text modules). The running request and signed-in users are not affected: sessions are in the database, and generated
 * classes and OPcache are cleared last, when everything else is loaded and done.
 *
 * One failed cache does not stop the others. Only pages of single records changed: use ContentRefresh instead.
 */
final class CacheCleaner
{
    public const CONFIG = 'config';
    public const SEARCH = 'search';
    public const ROUTER = 'router';
    public const TEMPLATE = 'template';
    public const THEME = 'theme';
    public const HTTP = 'http';
    public const PROXY = 'proxy';

    /**
     * All caches in the order they are cleared: sources first, then the pages made of them, generated classes last
     */
    public const ALL = [self::CONFIG, self::SEARCH, self::ROUTER, self::TEMPLATE, self::THEME, self::HTTP, self::PROXY];

    /**
     * "Clear shop cache" of the classic menu
     */
    public const SHOP = [self::CONFIG, self::SEARCH, self::TEMPLATE, self::HTTP, self::PROXY];

    /**
     * Any of these is enough, as in Shopware_Controllers_Backend_Cache: installing plugins, changing a theme and saving
     * settings clear caches as well
     */
    public const RIGHTS = [
        ['performance', 'clear'],
        ['pluginmanager', 'install'],
        ['pluginmanager', 'update'],
        ['theme', 'changeTheme'],
        ['theme', 'configureTheme'],
        ['theme', 'configureSystem'],
        ['config', 'update'],
    ];

    private const LOCK = 'admin_api_clear_caches';

    private const LOCK_SECONDS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly CacheManager $cacheManager,
        private readonly Zend_Cache_Core $cache,
        private readonly ThemeFiles $themeFiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $caches names of ALL; default: what the shop needs after a change of its content
     *
     * @return array{cleared: list<string>, failed: list<string>}|null null: another request is clearing caches
     */
    public function clear(array $caches = self::SHOP): ?array
    {
        if ($caches === [] || array_diff($caches, self::ALL) !== []) {
            throw new InvalidArgumentException('Name at least one cache of CacheCleaner::ALL.');
        }
        // The pages in the HTTP cache name the old files of the theme
        if (\in_array(self::THEME, $caches, true)) {
            $caches[] = self::HTTP;
        }
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            return null;
        }

        $result = ['cleared' => [], 'failed' => []];
        try {
            foreach (array_values(array_intersect(self::ALL, $caches)) as $name) {
                $result[$this->attempt($name) ? 'cleared' : 'failed'][] = $name;
            }
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }

        return $result;
    }

    private function attempt(string $name): bool
    {
        try {
            $this->clearOne($name);
        } catch (Throwable $exception) {
            // Without the message: it can contain paths of the server
            $this->logger->error('Clearing a cache failed.', [
                'cache' => $name,
                'exception' => $exception::class,
                'at' => basename($exception->getFile()) . ':' . $exception->getLine(),
            ]);

            return false;
        }

        return true;
    }

    private function clearOne(string $name): void
    {
        switch ($name) {
            case self::CONFIG:
                $this->cacheManager->clearConfigCache();
                break;
            case self::SEARCH:
                $this->cacheManager->clearSearchCache();
                // The time of the last index run is part of the cached settings
                $this->clearTags([CacheManager::ITEM_TAG_SEARCH, CacheManager::ITEM_TAG_CONFIG]);
                break;
            case self::ROUTER:
                $this->cacheManager->clearRewriteCache();
                $this->clearTags([CacheManager::ITEM_TAG_CONFIG]);
                break;
            case self::TEMPLATE:
                $this->cacheManager->clearTemplateCache();
                break;
            case self::THEME:
                $this->themeFiles->renew();
                break;
            case self::HTTP:
                $this->cacheManager->clearHttpCache();
                break;
            case self::PROXY:
                $this->clearTags([CacheManager::ITEM_TAG_MODELS]);
                $this->cacheManager->clearProxyCache();
                $this->cacheManager->clearOpCache();
                break;
        }
    }

    /**
     * Storages without tags (APCu) can only be cleared completely.
     *
     * @param non-empty-list<string> $tags
     */
    private function clearTags(array $tags): void
    {
        $backend = $this->cache->getBackend();
        if (!$backend instanceof Zend_Cache_Backend_ExtendedInterface || empty($backend->getCapabilities()['tags'])) {
            $this->cache->clean();

            return;
        }
        $this->cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags);
    }
}
