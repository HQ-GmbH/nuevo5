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

namespace Nuevo5\Components\Filesystem;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * Puts a complete directory in the place of another one, so that a request never sees half of it: the new files are
 * first written next to it and then renamed. If that fails, the old directory is back in its place.
 *
 * The names of the temporary directories start with a dot, so that the shop does not load them as plugins.
 */
final class DirectorySwap
{
    private readonly Filesystem $filesystem;

    /**
     * @param string $base directory for the temporary ones, on the same file system as the targets
     */
    public function __construct(private readonly string $base)
    {
        $this->filesystem = new Filesystem();
    }

    /**
     * Copies the new files next to their place, without following links. Files keep their permissions, as far as the umask
     * allows; those of an archive get the usual ones before, see makeReadable().
     *
     * @return string the temporary directory for swap() or discard()
     */
    public function prepare(string $source): string
    {
        $temporary = rtrim($this->base, '/') . '/.nuevo5-new-' . bin2hex(random_bytes(6));
        try {
            $this->filesystem->mirror($source, $temporary);
        } catch (Throwable $exception) {
            self::discard($temporary);
            throw $exception;
        }

        return $temporary;
    }

    /**
     * Gives extracted files the usual permissions of new ones. SafeZipExtractor writes them only for the owner, but the
     * web server may run as another user and needs images and scripts.
     */
    public static function makeReadable(string $directory): void
    {
        $umask = umask();
        chmod($directory, 0777 & ~$umask);
        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            if (!$file->isLink()) {
                chmod($file->getPathname(), ($file->isDir() ? 0777 : 0666) & ~$umask);
            }
        }
    }

    /**
     * Adds the files and links of the old directory that the new one does not have.
     */
    public function keepOthers(string $path, string $temporary): void
    {
        if (!is_dir($path)) {
            return;
        }
        /** @var iterable<SplFileInfo> $files */
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            $target = $temporary . substr($file->getPathname(), \strlen($path));
            // What is a file in one of them and a directory in the other is taken from the new one
            if (file_exists($target) || is_link($target) || is_link(\dirname($target)) || !is_dir(\dirname($target))) {
                continue;
            }
            if ($file->isLink()) {
                $this->filesystem->symlink((string) $file->getLinkTarget(), $target);
            } elseif ($file->isDir()) {
                $this->filesystem->mkdir($target);
            } else {
                $this->filesystem->copy($file->getPathname(), $target);
            }
        }
    }

    public function swap(string $temporary, string $path): void
    {
        $this->filesystem->mkdir(\dirname($path));
        $old = is_dir($path) ? $this->moveAway($path) : null;
        try {
            $this->filesystem->rename($temporary, $path);
        } catch (Throwable $exception) {
            if ($old !== null) {
                $this->filesystem->rename($old, $path);
            }
            throw $exception;
        }
        if ($old !== null) {
            self::discard($old);
        }
    }

    /**
     * Removes a directory: out of the way in one step, then file by file.
     */
    public function remove(string $path): void
    {
        self::discard($this->moveAway($path));
    }

    /**
     * Deletes a temporary directory. What cannot be deleted stays; its name keeps it from being loaded.
     */
    public static function discard(?string $directory): void
    {
        if ($directory === null || !is_dir($directory) || is_link($directory)) {
            return;
        }
        try {
            (new Filesystem())->remove($directory);
        } catch (Throwable) {
        }
    }

    private function moveAway(string $path): string
    {
        $old = rtrim($this->base, '/') . '/.nuevo5-old-' . bin2hex(random_bytes(6));
        $this->filesystem->rename($path, $old);

        return $old;
    }
}
