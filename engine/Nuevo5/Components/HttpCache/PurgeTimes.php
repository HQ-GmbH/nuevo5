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

namespace Nuevo5\Components\HttpCache;

use Nuevo5\Components\Cache\CacheDirectory;

/**
 * When the pages with a cache id were removed the last time. A page whose creation started earlier can contain the
 * former values and must not be stored, neither by the built-in cache nor by a cache server in front of the shop.
 *
 * Files in the directory of the page cache, so every server of a shop only knows its own changes.
 */
class PurgeTimes
{
    /**
     * Name of the directory. Several cache ids share a file, so their number stays small.
     */
    public const DIRECTORY = 'purged';

    private readonly string $directory;

    public function __construct(string $cacheDirectory)
    {
        $this->directory = $cacheDirectory . DIRECTORY_SEPARATOR . self::DIRECTORY;
    }

    /**
     * To be called before the pages are removed
     *
     * @param string $cacheId empty for all pages
     */
    public function note(string $cacheId = ''): void
    {
        $this->locked($cacheId, true, static fn (): bool => true);
    }

    /**
     * Whether pages with one of the ids, or all pages, were removed since the given time (microtime)
     *
     * @param string $cacheIds value of the header "x-shopware-cache-id", ";a1;c3;"
     */
    public function isPurgedSince(string $cacheIds, float $time): bool
    {
        $ids = ['', ...array_filter(explode(';', $cacheIds))];
        foreach (array_unique(array_map($this->getPath(...), $ids)) as $path) {
            $noted = is_file($path) ? @file_get_contents($path) : false;
            if ($noted !== false && (float) $noted >= $time) {
                return true;
            }
        }

        return false;
    }

    /**
     * Runs the callback while no other process changes the pages with this cache id.
     *
     * @template T
     *
     * @param bool          $purge    notes the time first
     * @param callable(): T $callback
     *
     * @return T
     */
    public function locked(string $cacheId, bool $purge, callable $callback): mixed
    {
        CacheDirectory::ensure($this->directory);

        // Without a file, e.g. on a full disk, the cache works without this protection
        $file = @fopen($this->getPath($cacheId), 'cb');
        try {
            if ($file !== false) {
                flock($file, LOCK_EX);
                if ($purge) {
                    // Always the same length, readers never see a shorter number
                    fwrite($file, sprintf('%017.6F', microtime(true)));
                    fflush($file);
                }
            }

            return $callback();
        } finally {
            if ($file !== false) {
                fclose($file);
            }
        }
    }

    private function getPath(string $cacheId): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . substr(hash('sha256', $cacheId), 0, 3);
    }
}
