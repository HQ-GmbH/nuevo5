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

use APCUIterator;

/**
 * Mark in the cache directory that changes whenever the settings or the whole cache are cleared.
 *
 * APCu belongs to one group of processes: the command line reaches neither the memory of PHP-FPM nor the one of a
 * second PHP-FPM, and entries there outlive a deleted cache directory. The mark is part of the names of the entries in
 * APCu, so all of them become unknown at once, wherever they are. A deleted mark gets a new random value: deleting the
 * cache directory by hand or during an update is enough. Reading it costs one small file per request and use.
 *
 * Not for Redis: several servers can share it, each with a cache directory of its own.
 */
final class CacheMark
{
    private const FILE = 'cache-mark';

    /**
     * The mark the command line has seen last
     */
    private const FILE_CONSOLE = 'cache-mark-console';

    private const APCU_KEY = 'nuevo5_cache_mark_';

    private const FORMER_MARKS = 10;

    private function __construct()
    {
    }

    /**
     * Empty if the mark can neither be read nor created; the names then stay as they are.
     */
    public static function read(string $directory): string
    {
        if ($directory === '') {
            return '';
        }

        return self::load($directory . '/' . self::FILE) ?? self::renew($directory);
    }

    public static function renew(string $directory): string
    {
        if ($directory === '' || !CacheDirectory::ensure($directory)) {
            return '';
        }
        $file = $directory . '/' . self::FILE;
        self::write($file, bin2hex(random_bytes(8)));

        // Another process may have been faster
        return self::load($file) ?? '';
    }

    /**
     * Reads the mark for names of entries in APCu and deletes the entries of the former ones.
     */
    public static function forApcu(string $directory): string
    {
        $mark = self::read($directory);
        if ($mark === '' || !\function_exists('apcu_enabled') || !apcu_enabled()) {
            return $mark;
        }

        $key = self::APCU_KEY . md5($directory);
        $known = apcu_fetch($key);
        $known = \is_string($known) ? array_filter(explode('|', $known), self::isMark(...)) : [];
        if (($known[0] ?? '') !== $mark) {
            // Requests still running add entries of the former mark: they go with the next change
            $former = \array_slice(array_diff($known, [$mark]), 0, self::FORMER_MARKS);
            apcu_store($key, implode('|', [$mark, ...$former]));
            if ($former !== []) {
                apcu_delete(new APCUIterator('/' . implode('|', $former) . '/', APC_ITER_KEY));
            }
        }

        return $mark;
    }

    /**
     * True once after every change of the mark. The command line keeps its settings in files, and with APCu the web
     * server does not clear them.
     */
    public static function isNewForConsole(string $directory): bool
    {
        $mark = self::read($directory);
        if ($mark === '' || self::load($directory . '/' . self::FILE_CONSOLE) === $mark) {
            return false;
        }

        return self::write($directory . '/' . self::FILE_CONSOLE, $mark);
    }

    private static function load(string $file): ?string
    {
        $mark = is_file($file) ? @file_get_contents($file) : false;

        return \is_string($mark) && self::isMark($mark) ? $mark : null;
    }

    private static function isMark(string $mark): bool
    {
        return preg_match('/^[0-9a-f]{16}$/D', $mark) === 1;
    }

    /**
     * Renamed into place: nobody reads half a mark, and it does not matter which user has written the former one.
     */
    private static function write(string $file, string $mark): bool
    {
        $temporary = $file . '.' . bin2hex(random_bytes(6));
        if (@file_put_contents($temporary, $mark) === false) {
            return false;
        }
        // The command line and the web server can be different users
        @chmod($temporary, 0644);
        if (@rename($temporary, $file)) {
            return true;
        }
        @unlink($temporary);

        return false;
    }
}
