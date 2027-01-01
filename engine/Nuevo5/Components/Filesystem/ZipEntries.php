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

use Nuevo5\PluginMigration\Archive\ExtractionException;
use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/**
 * ZIP file with one plugin, as the store of the classic backend delivers it. Checks and limits are those of every other
 * upload ({@see SafeZipExtractor}).
 */
final class ZipEntries
{
    /**
     * Directory all files of the archive are in, e.g. "MyPlugin" or "Frontend/MyPlugin".
     *
     * @param int $depth number of its parts
     *
     * @throws ExtractionException|RuntimeException if the archive is not safe or has files outside of one directory
     */
    public static function directory(string $zipFile, int $depth): string
    {
        $names = (new SafeZipExtractor())->fileNames($zipFile);
        $directory = implode('/', \array_slice(explode('/', $names[0] ?? ''), 0, $depth));
        foreach ($names as $name) {
            if (!str_starts_with($name, $directory . '/')) {
                throw new RuntimeException(sprintf('The ZIP file contains the entry "%s" outside of the directory "%s".', $name, $directory));
            }
        }

        return $names !== [] ? $directory : throw new RuntimeException('The plugin zip is empty');
    }

    /**
     * Extracts this directory to the same place below $root. An existing directory is replaced as a whole, and only
     * after everything was extracted; after an error it is unchanged.
     *
     * @param bool $keepOthers keep files of the existing directory that are not in the archive
     *
     * @throws ExtractionException|RuntimeException
     */
    public static function install(string $zipFile, string $directory, string $root, bool $keepOthers = false): void
    {
        $path = rtrim($root, '/') . '/' . $directory;
        if (is_link($path)) {
            throw new RuntimeException(sprintf('"%s" is a symbolic link and is not replaced.', $path));
        }
        $extracted = sys_get_temp_dir() . '/nuevo5-plugin-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $swap = new DirectorySwap($root);
        $temporary = null;
        try {
            (new SafeZipExtractor())->extract($zipFile, $extracted);
            DirectorySwap::makeReadable($extracted . '/' . $directory);
            $temporary = $swap->prepare($extracted . '/' . $directory);
            if ($keepOthers) {
                $swap->keepOthers($path, $temporary);
            }
            $swap->swap($temporary, $path);
        } catch (Throwable $exception) {
            DirectorySwap::discard($temporary);
            throw $exception;
        } finally {
            $filesystem->remove($extracted);
        }
    }
}
