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

namespace Nuevo5\PluginMigration\Migration;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Own work directories of the plugin migration below a base directory (in a shop: var/plugin-migration/). Uploaded
 * archives are only extracted there; every work directory gets a random name and is removed after use.
 */
final class Workspace
{
    private const HTACCESS = <<<'HTACCESS'
        # Deny all requests from Apache 2.4+.
        <IfModule mod_authz_core.c>
              Require all denied
        </IfModule>

        # Deny all requests from Apache 2.0-2.2.
        <IfModule !mod_authz_core.c>
            Deny from all
        </IfModule>

        HTACCESS;

    public function __construct(private readonly string $baseDirectory)
    {
    }

    public function create(): string
    {
        FileWriter::directory($this->baseDirectory, 0750);
        if (is_link($this->baseDirectory)) {
            throw new RuntimeException('The work directory must not be a symbolic link: ' . $this->baseDirectory);
        }
        // Extracted plugin code must never be reachable over HTTP (the directory is below the shop root).
        $htaccess = $this->baseDirectory . '/.htaccess';
        if (!is_file($htaccess)) {
            try {
                FileWriter::put($htaccess, self::HTACCESS);
            } catch (WriteException $exception) {
                // Half a file would not protect the directory and would never be written again
                @unlink($htaccess);
                throw $exception;
            }
        }
        $directory = $this->baseDirectory . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(8));
        FileWriter::directory($directory, 0750);

        return $directory;
    }

    /**
     * Removes a work directory recursively. Symbolic links are deleted, never followed; only directories below the
     * base directory are accepted.
     */
    public function remove(string $directory): void
    {
        $base = realpath($this->baseDirectory);
        $real = realpath($directory);
        if ($base === false || $real === false || !str_starts_with($real, $base . \DIRECTORY_SEPARATOR) || is_link($directory)) {
            throw new RuntimeException('Not a work directory: ' . $directory);
        }
        self::removeTree($real);
    }

    public static function removeTree(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }
}
