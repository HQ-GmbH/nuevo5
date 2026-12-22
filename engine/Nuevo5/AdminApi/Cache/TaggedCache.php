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

use Zend_Cache;
use Zend_Cache_Backend_ExtendedInterface;
use Zend_Cache_Core;

/**
 * Removes entries of the cache "cache" by their tags. APCu, the default storage as soon as the extension is active,
 * knows no tags: cleaning by tags does nothing there, and the shop would keep using old settings for up to an hour.
 * Such a storage can only be cleared completely, as CacheManager::clearConfigCache() does.
 */
final class TaggedCache
{
    /**
     * @param non-empty-list<string> $tags
     */
    public static function clean(Zend_Cache_Core $cache, array $tags): void
    {
        $backend = $cache->getBackend();
        if (!$backend instanceof Zend_Cache_Backend_ExtendedInterface || empty($backend->getCapabilities()['tags'])) {
            $cache->clean();

            return;
        }
        $cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, $tags);
    }
}
