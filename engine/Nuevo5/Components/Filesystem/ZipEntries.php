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

use Nuevo5\PluginMigration\Archive\SafeZipExtractor;
use RuntimeException;
use ZipArchive;

/**
 * Checks the entries of an uploaded ZIP file before it is extracted: relative paths below the target directory only,
 * no symbolic links.
 */
class ZipEntries
{
    private const UNIX_FILE_TYPE_MASK = 0170000;

    private const UNIX_SYMLINK = 0120000;

    /**
     * Names of all entries.
     *
     * @throws RuntimeException if an entry does not have a plain relative path
     *
     * @return list<string>
     */
    public static function names(ZipArchive $zip): array
    {
        $names = [];
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $name = $zip->getNameIndex($index);
            if (!\is_string($name) || SafeZipExtractor::safeName($name) === null || self::isSymbolicLink($zip, $index)) {
                throw new RuntimeException('The ZIP file contains an invalid path.');
            }
            $names[] = $name;
        }

        return $names;
    }

    /**
     * Checks that all entries are in the directory (e.g. "MyPlugin" or "Frontend/MyPlugin"). Entries for its parent
     * directories are allowed.
     *
     * @throws RuntimeException
     */
    public static function assertDirectory(ZipArchive $zip, string $directory): void
    {
        foreach (self::names($zip) as $name) {
            if (!str_starts_with($name, $directory . '/') && !(str_ends_with($name, '/') && str_starts_with($directory . '/', $name))) {
                throw new RuntimeException(sprintf('The ZIP file contains the entry "%s" outside of the directory "%s".', $name, $directory));
            }
        }
    }

    private static function isSymbolicLink(ZipArchive $zip, int $index): bool
    {
        $system = 0;
        $attributes = 0;

        return $zip->getExternalAttributesIndex($index, $system, $attributes)
            && $system === ZipArchive::OPSYS_UNIX
            && (($attributes >> 16) & self::UNIX_FILE_TYPE_MASK) === self::UNIX_SYMLINK;
    }
}
