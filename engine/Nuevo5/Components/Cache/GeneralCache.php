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

namespace Nuevo5\Components\Cache;

use Shopware\Components\CacheManager;
use Zend_Cache;
use Zend_Cache_Core;

/**
 * The general cache (service "cache"). Clearing the settings also renews the mark in the cache directory, so other
 * processes notice it, see CacheMark.
 */
final class GeneralCache extends Zend_Cache_Core
{
    private const MARKED_TAGS = [CacheManager::ITEM_TAG_CONFIG, CacheManager::ITEM_TAG_PLUGIN, CacheManager::ITEM_TAG_MODELS];

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(array $options, private readonly string $cacheDirectory)
    {
        parent::__construct($options);
    }

    /**
     * @param string       $mode
     * @param list<string> $tags
     *
     * @return bool
     */
    public function clean($mode = Zend_Cache::CLEANING_MODE_ALL, $tags = [])
    {
        $result = parent::clean($mode, $tags);

        $byTag = \in_array($mode, [Zend_Cache::CLEANING_MODE_MATCHING_TAG, Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG], true);
        if ($mode === Zend_Cache::CLEANING_MODE_ALL || ($byTag && array_intersect((array) $tags, self::MARKED_TAGS) !== [])) {
            CacheMark::renew($this->cacheDirectory);
        }

        return $result;
    }
}
