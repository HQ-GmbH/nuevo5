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
use ZipArchive;

/**
 * Packs an adapted plugin as ZIP file for the plugin manager (step M1c). Entries keep the path of the plugin below
 * the extracted archive, so a legacy plugin uploaded as Frontend/MyPlugin/… is packed the same way again.
 * Symbolic links are not packed.
 */
final class PluginArchiver
{
    /**
     * @param string $pluginDirectory directory of the plugin to pack
     * @param string $prefix          path in the archive above the plugin directory ('' or e.g. "Frontend")
     */
    public function pack(string $pluginDirectory, string $prefix, string $zipFile): void
    {
        $root = realpath($pluginDirectory);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Plugin-Verzeichnis nicht gefunden: ' . $pluginDirectory);
        }
        if ($prefix !== '' && preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)*$#', $prefix) !== 1) {
            throw new RuntimeException('Unzulässiger Pfad im Archiv: ' . $prefix);
        }
        if (file_exists($zipFile)) {
            throw new RuntimeException('Die ZIP-Datei existiert bereits: ' . $zipFile);
        }
        $base = ($prefix !== '' ? $prefix . '/' : '') . basename($root);

        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Die ZIP-Datei kann nicht angelegt werden: ' . $zipFile);
        }
        $zip->addEmptyDir($base);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $entries = [];
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || $file->isLink()) {
                continue;
            }
            $relative = str_replace(\DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), \strlen($root) + 1));
            $entries[$relative] = $file;
        }
        // Stable order, so the same plugin gives the same archive listing
        ksort($entries, \SORT_STRING);
        foreach ($entries as $relative => $file) {
            if ($file->isDir()) {
                $zip->addEmptyDir($base . '/' . $relative);
            } elseif ($file->isFile()) {
                $zip->addFile($file->getPathname(), $base . '/' . $relative);
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Die ZIP-Datei konnte nicht geschrieben werden: ' . $zipFile);
        }
    }
}
