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

namespace Nuevo5\PluginSdk\Extension;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Files below Resources/admin of a plugin, which the web server delivers to the browser. Only reads their names, sizes
 * and times.
 */
final class ExtensionFiles
{
    public const MAX_FILES = 300;
    public const MAX_BYTES = 5 * 1024 * 1024;

    /**
     * Path of a file the browser loads. Neither ".." nor names that start with a dot
     */
    public const PATH = '#^(?:[a-z0-9_-][a-z0-9._-]*/)*[a-z0-9_-][a-z0-9._-]*$#D';

    /**
     * @param array<string, array{size: int, time: int}> $files by path relative to the directory, sorted
     */
    private function __construct(
        public readonly string $directory,
        public readonly array $files,
        public readonly ?ExtensionProblem $problem,
    ) {
    }

    public static function read(string $pluginDirectory, ExtensionManifest $manifest): self
    {
        $directory = $pluginDirectory . '/' . ExtensionManifest::DIRECTORY;
        foreach ([\dirname(ExtensionManifest::DIRECTORY), ExtensionManifest::DIRECTORY] as $part) {
            // The directory of the plugin itself may be a link
            if (is_link($pluginDirectory . '/' . $part)) {
                return new self($directory, [], self::invalid('link', $part));
            }
        }
        $files = [];
        $bytes = 0;
        try {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo) {
                    continue;
                }
                $path = substr($file->getPathname(), \strlen($directory) + 1);
                if ($file->isLink()) {
                    return new self($directory, [], self::invalid('link', $path));
                }
                if ($file->isDir()) {
                    continue;
                }
                if (!$file->isReadable()) {
                    return new self($directory, [], self::invalid('unreadable', $path));
                }
                $files[$path] = ['size' => (int) $file->getSize(), 'time' => (int) $file->getMTime()];
                $bytes += $files[$path]['size'];
                if (\count($files) > self::MAX_FILES) {
                    return new self($directory, [], self::invalid('count'));
                }
                if ($bytes > self::MAX_BYTES) {
                    return new self($directory, [], self::invalid('size'));
                }
            }
        } catch (UnexpectedValueException) {
            return new self($directory, [], self::invalid('unreadable', ExtensionManifest::DIRECTORY));
        }
        ksort($files, \SORT_STRING);

        $named = array_fill_keys($manifest->styles, '.css') + ($manifest->entry !== null ? [$manifest->entry => '.js'] : []);
        foreach ($named as $path => $extension) {
            $path = (string) $path;
            if (preg_match(self::PATH, $path) !== 1 || !str_ends_with($path, $extension)) {
                return new self($directory, $files, self::invalid('path', mb_substr(mb_scrub($path), 0, 100)));
            }
            if (!isset($files[$path])) {
                return new self($directory, $files, self::invalid('missing', $path));
            }
        }

        return new self($directory, $files, null);
    }

    /**
     * @param 'count'|'link'|'missing'|'path'|'size'|'unreadable' $reason
     */
    private static function invalid(string $reason, string $detail = ''): ExtensionProblem
    {
        return new ExtensionProblem(ExtensionProblem::INVALID_FILES, $reason, $detail);
    }
}
