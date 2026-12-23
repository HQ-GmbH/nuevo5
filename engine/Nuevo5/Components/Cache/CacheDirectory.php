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

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Empties a cache directory while the shop is running.
 *
 * The directory is renamed, replaced by an empty one with the same permissions and only then deleted: running requests
 * find a directory at every moment they need one and never a half deleted cache. What an interrupted call leaves behind
 * ("*.sw_bak") is deleted by the next one that comes at least ten minutes later.
 *
 * Whoever writes to a cache directory calls ensure() first, because the directory can be a new one since the start of
 * the request.
 */
final class CacheDirectory
{
    /**
     * Extension of the directories that wait for their deletion
     */
    private const OLD = '.sw_bak';

    /**
     * Extension of the empty directory that takes the place of the old one
     */
    private const REPLACEMENT = '.new.sw_bak';

    /**
     * Another process may be using a directory younger than this
     */
    private const LEFTOVER_SECONDS = 600;

    private function __construct()
    {
    }

    /**
     * Creates the directory if it is missing. Several requests may do this at the same time, also while the parent
     * directory is being replaced. False if there is no directory afterwards.
     */
    public static function ensure(string $directory, int $mode = 0777): bool
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            clearstatcache(true, $directory);
            if (is_dir($directory) || @mkdir($directory, $mode, true)) {
                return true;
            }
        }
        clearstatcache(true, $directory);

        return is_dir($directory);
    }

    /**
     * True if files can be created. A directory that was replaced during the check is no missing permission.
     */
    public static function isWritable(string $directory): bool
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            if (!self::ensure($directory)) {
                return false;
            }
            if (is_writable($directory)) {
                return true;
            }
            clearstatcache(true, $directory);
            if (is_dir($directory)) {
                return is_writable($directory);
            }
        }

        return false;
    }

    /**
     * @param list<string> $subdirectories paths below the directory that exist again right after clearing
     *
     * @throws IOException if the content could not be removed
     */
    public static function clear(string $directory, array $subdirectories = []): void
    {
        $directory = rtrim($directory, '/\\');
        clearstatcache(true);
        if ($directory === '' || !is_dir($directory)) {
            return;
        }

        // Renaming a link would replace it by a directory at another place. A mount point cannot be renamed, and one
        // within the directory would move away with it.
        $moved = is_link($directory) || self::containsMountPoint($directory) ? null : self::replace($directory, $subdirectories);
        if ($moved === null) {
            $moved = self::moveContent($directory);
            foreach ($subdirectories as $subdirectory) {
                self::createLike($directory, $directory, $subdirectory);
            }
        }

        self::delete($moved);
        self::deleteLeftovers(array_unique([\dirname($directory), $directory, ...array_map(\dirname(...), $moved)]));
    }

    /**
     * @param list<string> $subdirectories
     *
     * @return list<string>|null the renamed directories; null if the directory cannot be renamed
     */
    private static function replace(string $directory, array $subdirectories): ?array
    {
        if (!is_writable(\dirname($directory))) {
            return null;
        }

        $unique = $directory . '_' . bin2hex(random_bytes(6));
        $old = $unique . self::OLD;
        $new = $unique . self::REPLACEMENT;
        if (!@mkdir($new)) {
            return null;
        }
        self::copyPermissions($directory, $new);
        foreach ($subdirectories as $subdirectory) {
            self::createLike($directory, $new, $subdirectory);
        }

        // The age tells others that the deletion is in progress
        @touch($directory);
        $renamed = @rename($directory, $old);
        clearstatcache(true);
        if (!$renamed && is_dir($directory)) {
            self::tryToDelete($new);

            return null;
        }

        // Fails if a request has already created the directory again and written to it
        if (!@rename($new, $directory)) {
            self::ensure($directory);
            foreach ($subdirectories as $subdirectory) {
                self::createLike($old, $directory, $subdirectory);
            }
            self::tryToDelete($new);
        }

        return $renamed ? [$old] : [];
    }

    /**
     * Keeps the directory itself and moves its content into a directory within.
     *
     * @throws IOException
     *
     * @return list<string>
     */
    private static function moveContent(string $directory): array
    {
        $old = $directory . '/' . bin2hex(random_bytes(6)) . self::OLD;
        if (!@mkdir($old)) {
            throw new IOException(\sprintf('Unable to write into directory "%s"', $directory), 0, null, $directory);
        }

        $moved = [$old];
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..' || str_ends_with($name, self::OLD)) {
                continue;
            }
            $path = $directory . '/' . $name;
            $isDirectory = is_dir($path) && !is_link($path);
            if ($isDirectory && self::containsMountPoint($path)) {
                array_push($moved, ...self::moveContent($path));
            } elseif (!@rename($path, $old . '/' . $name) && $isDirectory && is_dir($path)) {
                array_push($moved, ...self::moveContent($path));
            }
        }

        return $moved;
    }

    /**
     * True if the directory is a mount point or has one below it. Only Linux tells.
     */
    private static function containsMountPoint(string $directory): bool
    {
        $directory = (realpath($directory) ?: $directory) . '/';
        foreach (@file('/proc/self/mountinfo') ?: [] as $line) {
            // Blanks and the like are written as octal numbers
            $mountPoint = stripcslashes(explode(' ', $line)[4] ?? '');
            if (str_starts_with($mountPoint . '/', $directory)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $directories
     *
     * @throws IOException
     */
    private static function delete(array $directories): void
    {
        foreach ($directories as $directory) {
            if (!self::tryToDelete($directory)) {
                throw new IOException(\sprintf('The cache is cleared, but "%s" could not be deleted. Please check the permissions of the files in it.', $directory), 0, null, $directory);
            }
        }
    }

    /**
     * Directories of interrupted calls. Nobody waits for them: a failure is not reported.
     *
     * @param array<string> $parents
     */
    private static function deleteLeftovers(array $parents): void
    {
        foreach ($parents as $parent) {
            foreach (@scandir($parent) ?: [] as $name) {
                $path = $parent . '/' . $name;
                if (!str_ends_with($name, self::OLD) || is_link($path) || !is_dir($path)) {
                    continue;
                }
                if ((int) @filemtime($path) > time() - self::LEFTOVER_SECONDS) {
                    continue;
                }
                self::tryToDelete($path);
            }
        }
    }

    /**
     * Another process may delete the same directory, and a request that started before may still write to it.
     */
    private static function tryToDelete(string $directory): bool
    {
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            // The content first: Filesystem gives what it removes another name, under which nobody would find the rest
            // of the directory after an interruption
            foreach (@scandir($directory) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                try {
                    (new Filesystem())->remove($directory . '/' . $name);
                } catch (Throwable) {
                    // The next attempt sees what is left
                }
            }
            @rmdir($directory);
            clearstatcache(true, $directory);
            if (!file_exists($directory)) {
                return true;
            }
        }

        return false;
    }

    private static function createLike(string $directory, string $new, string $subdirectory): void
    {
        $path = '';
        foreach (explode('/', trim($subdirectory, '/')) as $part) {
            $path .= '/' . $part;
            $like = is_dir($directory . $path) ? $directory . $path : $directory;
            if (!is_dir($new . $path) && @mkdir($new . $path)) {
                self::copyPermissions($like, $new . $path);
            }
        }
    }

    /**
     * The command line may run as another user than the web server.
     */
    private static function copyPermissions(string $from, string $to): void
    {
        $group = @filegroup($from);
        if ($group !== false && $group !== @filegroup($to)) {
            @chgrp($to, $group);
        }
        if (\function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $owner = @fileowner($from);
            if ($owner !== false) {
                @chown($to, $owner);
            }
        }
        // Last: changing the owner removes the setgid bit
        $permissions = @fileperms($from);
        if ($permissions !== false) {
            @chmod($to, $permissions & 07777);
        }
    }
}
