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

namespace Shopware\Recovery\Update;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * What an update from the backend leaves behind: package, migrations, texts and empty directories. It is only
 * deleted when the update is finished and the shop is open again. As long as one file of the package is not in its place
 * yet, everything stays, so that the update can go on.
 */
final class UpdateLeftovers
{
    /**
     * @param string $directory     files/update
     * @param string $filesPath     the unpacked package below it
     * @param string $assetPath     migrations and texts below it
     * @param string $metaFile      exists as long as the updater is at work
     * @param string $workDirectory var/updates, where the backend keeps the downloaded package
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $filesPath,
        private readonly string $assetPath,
        private readonly string $metaFile,
        private readonly string $workDirectory
    ) {
    }

    /**
     * @return bool false if something is still needed or could not be deleted. This never stops an update: the page for
     *              updates in the backend deletes the rest.
     */
    public function delete(): bool
    {
        try {
            return $this->deleteUnlessNeeded();
        } catch (UnexpectedValueException) {
            // A directory cannot be read: nobody knows what is in it, so it stays
            return false;
        }
    }

    /**
     * @return bool true if a file of the package is not in its place yet, or if nobody can tell
     */
    public function hasOpenFiles(): bool
    {
        clearstatcache();
        try {
            return $this->hasFiles($this->filesPath);
        } catch (UnexpectedValueException) {
            return true;
        }
    }

    private function deleteUnlessNeeded(): bool
    {
        clearstatcache();
        if (is_link($this->directory) || is_file($this->metaFile) || $this->hasOpenFiles()) {
            return false;
        }

        $isDeleted = $this->remove($this->filesPath) && $this->remove($this->assetPath);
        // The updater of the backend writes this file, it only protects what was deleted just now
        if ($isDeleted && is_dir($this->directory) && array_diff(@scandir($this->directory) ?: ['?'], ['.', '..', '.htaccess']) === []) {
            @unlink($this->directory . '/.htaccess');
            @rmdir($this->directory);
        }
        if ($isDeleted && is_file($this->workDirectory . '/unpacked.json')) {
            foreach (glob($this->workDirectory . '/*.zip') ?: [] as $package) {
                $isDeleted = @unlink($package) && $isDeleted;
            }
            $isDeleted = $isDeleted && @unlink($this->workDirectory . '/unpacked.json');
        }

        return $isDeleted;
    }

    private function hasFiles(string $path): bool
    {
        if (is_link($path) || !is_dir($path)) {
            return file_exists($path);
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
            return true;
        }

        return false;
    }

    private function remove(string $path): bool
    {
        if (is_link($path) || !is_dir($path)) {
            return !file_exists($path) && !is_link($path);
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        return @rmdir($path);
    }
}
