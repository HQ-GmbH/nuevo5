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

use Closure;
use FilesystemIterator;
use Nuevo5\PluginMigration\Fix\FilePatch;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Writes an adapted plugin: copies the plugin directory into a new directory and replaces the patched files there.
 * The original stays unchanged; symbolic links are not copied.
 */
final class PluginWriter
{
    /**
     * @param list<FilePatch>             $patches
     * @param string                      $directory the plugin root or a directory above it (as given to the scanner)
     * @param (Closure(float): void)|null $progress  called for every file; how many there are is not known, so always 0
     *
     * @return string the plugin directory in the target (target/<plugin name>)
     */
    public function write(string $directory, string $target, array $patches, ?Closure $progress = null): string
    {
        $pluginRoot = PluginInfoReader::findRoot($directory);
        if (file_exists($target) || is_link($target)) {
            throw new RuntimeException('Das Ausgabeverzeichnis existiert bereits: ' . $target);
        }
        $realRoot = realpath($pluginRoot);
        if ($realRoot === false) {
            throw new RuntimeException('Plugin-Verzeichnis nicht gefunden: ' . $pluginRoot);
        }
        $ancestor = \dirname($target);
        while (!file_exists($ancestor) && \dirname($ancestor) !== $ancestor) {
            $ancestor = \dirname($ancestor);
        }
        $parent = realpath($ancestor);
        if ($parent !== false && str_starts_with($parent . \DIRECTORY_SEPARATOR, $realRoot . \DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('Das Ausgabeverzeichnis darf nicht im Plugin-Verzeichnis liegen.');
        }
        FileWriter::directory($target);
        try {
            return $this->copy($realRoot, $target, $patches, $progress);
        } catch (Throwable $exception) {
            // Half a plugin must not be taken for the adapted copy
            Workspace::removeTree($target);
            throw $exception;
        }
    }

    /**
     * @param list<FilePatch>             $patches
     * @param (Closure(float): void)|null $progress
     */
    private function copy(string $realRoot, string $target, array $patches, ?Closure $progress): string
    {
        $destination = $target . '/' . PluginInfoReader::pluginName($realRoot);
        FileWriter::directory($destination);

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($realRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            $progress?->__invoke(0.0);
            if (!$file instanceof SplFileInfo || $file->isLink()) {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen($realRoot) + 1);
            if ($file->isDir()) {
                FileWriter::directory($destination . '/' . $relative);
            } elseif ($file->isFile()) {
                FileWriter::copy($file->getPathname(), $destination . '/' . $relative);
            }
        }
        foreach ($patches as $patch) {
            $path = $destination . '/' . $patch->file;
            if (!is_file($path) || is_link($path)) {
                throw new RuntimeException('Datei fehlt in der Kopie: ' . $patch->file);
            }
            FileWriter::put($path, $patch->after);
        }

        return $destination;
    }
}
