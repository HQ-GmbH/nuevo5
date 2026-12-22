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

namespace Nuevo5\PluginMigration\Archive;

use ZipArchive;

/**
 * Extracts an uploaded ZIP file with a plugin or theme into a new, empty directory without trusting the archive:
 *  - entry names: no absolute paths, drive letters, backslashes, ".." segments, control characters or duplicates
 *    (protection against "Zip Slip"),
 *  - no symbolic links (Unix mode in the external attributes) and no encrypted entries,
 *  - limits for the number of entries, the size of a file and the total size; sizes are counted while extracting,
 *    not taken from the archive directory (protection against ZIP bombs),
 *  - files are written with fixed permissions, nothing is executed.
 */
final class SafeZipExtractor
{
    public const DEFAULT_MAX_ENTRIES = 20000;
    public const DEFAULT_MAX_FILE_BYTES = 67108864;
    public const DEFAULT_MAX_TOTAL_BYTES = 268435456;

    private const CHUNK = 65536;
    private const UNIX_FILE_TYPE_MASK = 0170000;
    private const UNIX_SYMLINK = 0120000;
    private const OPSYS_UNIX = 3;

    public function __construct(
        private readonly int $maxEntries = self::DEFAULT_MAX_ENTRIES,
        private readonly int $maxFileBytes = self::DEFAULT_MAX_FILE_BYTES,
        private readonly int $maxTotalBytes = self::DEFAULT_MAX_TOTAL_BYTES,
    ) {
    }

    /**
     * @param string $target directory that must not exist yet; its parent must exist
     *
     * @throws ExtractionException
     *
     * @return int number of extracted files
     */
    public function extract(string $zipFile, string $target): int
    {
        if (file_exists($target) || is_link($target)) {
            throw new ExtractionException('Das Zielverzeichnis existiert bereits.');
        }

        $zip = self::open($zipFile);
        try {
            $entries = $this->validate($zip);
            if (!mkdir($target, 0750) && !is_dir($target)) {
                throw new ExtractionException('Das Zielverzeichnis kann nicht angelegt werden.');
            }

            return $this->write($zip, $entries, $target);
        } finally {
            $zip->close();
        }
    }

    /**
     * The same checks without writing anything: the names of the files of a safe archive, for checks of its structure
     * before it is extracted.
     *
     * @throws ExtractionException
     *
     * @return list<string>
     */
    public function fileNames(string $zipFile): array
    {
        $zip = self::open($zipFile);
        try {
            return array_column(array_filter($this->validate($zip), static fn (array $entry): bool => !$entry['directory']), 'name');
        } finally {
            $zip->close();
        }
    }

    /**
     * Normalised relative path of an entry, or null if the name is not safe. Directory entries keep the trailing "/".
     */
    public static function safeName(string $name): ?string
    {
        if ($name === '' || \strlen($name) > 4096 || preg_match('/[\x00-\x1F\x7F\\\\]/', $name) || str_starts_with($name, '/')) {
            return null;
        }
        if (preg_match('/^[A-Za-z]:/', $name)) {
            return null;
        }
        $directory = str_ends_with($name, '/');
        $parts = explode('/', $directory ? substr($name, 0, -1) : $name);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return null;
            }
        }

        return implode('/', $parts) . ($directory ? '/' : '');
    }

    private static function open(string $zipFile): ZipArchive
    {
        if (!is_file($zipFile) || is_link($zipFile)) {
            throw new ExtractionException('Die ZIP-Datei wurde nicht gefunden.');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
            throw new ExtractionException('Die Datei ist keine lesbare ZIP-Datei.');
        }

        return $zip;
    }

    /**
     * @return list<array{index: int, name: string, directory: bool}>
     */
    private function validate(ZipArchive $zip): array
    {
        if ($zip->numFiles > $this->maxEntries) {
            throw new ExtractionException(sprintf('Die ZIP-Datei enthält mehr als %d Einträge.', $this->maxEntries));
        }
        $entries = [];
        $seen = [];
        $declaredTotal = 0;
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $stat = $zip->statIndex($index, ZipArchive::FL_UNCHANGED);
            if ($stat === false) {
                throw new ExtractionException('Ein Eintrag der ZIP-Datei ist nicht lesbar.');
            }
            $rawName = (string) $stat['name'];
            if (str_starts_with($rawName, '__MACOSX/')) {
                continue;
            }
            $name = self::safeName($rawName);
            if ($name === null) {
                throw new ExtractionException(sprintf('Unzulässiger Pfad in der ZIP-Datei: %s', self::printable($rawName)));
            }
            $key = strtolower(rtrim($name, '/'));
            if (isset($seen[$key])) {
                throw new ExtractionException(sprintf('Doppelter Eintrag in der ZIP-Datei: %s', self::printable($rawName)));
            }
            $seen[$key] = true;
            if (($stat['encryption_method'] ?? ZipArchive::EM_NONE) !== ZipArchive::EM_NONE) {
                throw new ExtractionException(sprintf('Verschlüsselter Eintrag in der ZIP-Datei: %s', self::printable($rawName)));
            }
            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($index, $opsys, $attributes, ZipArchive::FL_UNCHANGED) && $opsys === self::OPSYS_UNIX
                && (($attributes >> 16) & self::UNIX_FILE_TYPE_MASK) === self::UNIX_SYMLINK) {
                throw new ExtractionException(sprintf('Symbolische Verknüpfung in der ZIP-Datei: %s', self::printable($rawName)));
            }
            $directory = str_ends_with($name, '/');
            if (!$directory) {
                $size = (int) $stat['size'];
                if ($size > $this->maxFileBytes) {
                    throw new ExtractionException(sprintf('Datei zu groß: %s', self::printable($rawName)));
                }
                $declaredTotal += $size;
                if ($declaredTotal > $this->maxTotalBytes) {
                    throw new ExtractionException('Der Inhalt der ZIP-Datei ist zu groß.');
                }
            }
            $entries[] = ['index' => $index, 'name' => $name, 'directory' => $directory];
        }
        // A file and a directory with the same path prefix ("a" and "a/b") would collide on disk.
        $fileNames = [];
        foreach ($entries as $entry) {
            if (!$entry['directory']) {
                $fileNames[strtolower($entry['name'])] = true;
            }
        }
        foreach ($entries as $entry) {
            $parts = explode('/', rtrim($entry['name'], '/'));
            array_pop($parts);
            $prefix = '';
            foreach ($parts as $part) {
                $prefix .= ($prefix === '' ? '' : '/') . $part;
                if (isset($fileNames[strtolower($prefix)])) {
                    throw new ExtractionException(sprintf('Datei und Verzeichnis mit gleichem Namen: %s', self::printable($prefix)));
                }
            }
        }

        return $entries;
    }

    /**
     * @param list<array{index: int, name: string, directory: bool}> $entries
     */
    private function write(ZipArchive $zip, array $entries, string $target): int
    {
        $total = 0;
        $files = 0;
        foreach ($entries as $entry) {
            $path = $target . '/' . rtrim($entry['name'], '/');
            if ($entry['directory']) {
                $this->createDirectory($target, $path);
                continue;
            }
            $this->createDirectory($target, \dirname($path));
            $stream = $zip->getStreamIndex($entry['index']);
            if ($stream === false) {
                throw new ExtractionException(sprintf('Ein Eintrag der ZIP-Datei ist nicht lesbar: %s', self::printable($entry['name'])));
            }
            $handle = @fopen($path, 'xb');
            if ($handle === false) {
                fclose($stream);
                throw new ExtractionException(sprintf('Datei kann nicht geschrieben werden: %s', self::printable($entry['name'])));
            }
            $written = 0;
            try {
                while (!feof($stream)) {
                    $chunk = fread($stream, self::CHUNK);
                    if ($chunk === false) {
                        throw new ExtractionException(sprintf('Ein Eintrag der ZIP-Datei ist nicht lesbar: %s', self::printable($entry['name'])));
                    }
                    $written += \strlen($chunk);
                    $total += \strlen($chunk);
                    if ($written > $this->maxFileBytes) {
                        throw new ExtractionException(sprintf('Datei zu groß: %s', self::printable($entry['name'])));
                    }
                    if ($total > $this->maxTotalBytes) {
                        throw new ExtractionException('Der Inhalt der ZIP-Datei ist zu groß.');
                    }
                    fwrite($handle, $chunk);
                }
            } finally {
                fclose($handle);
                fclose($stream);
            }
            chmod($path, 0640);
            ++$files;
        }

        return $files;
    }

    private function createDirectory(string $target, string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            return;
        }
        $relative = substr($path, \strlen($target) + 1);
        $current = $target;
        foreach (explode('/', $relative) as $part) {
            $current .= '/' . $part;
            if (is_link($current) || (file_exists($current) && !is_dir($current))) {
                throw new ExtractionException(sprintf('Unzulässiger Pfad in der ZIP-Datei: %s', self::printable($relative)));
            }
            if (!is_dir($current) && !mkdir($current, 0750) && !is_dir($current)) {
                throw new ExtractionException(sprintf('Verzeichnis kann nicht angelegt werden: %s', self::printable($relative)));
            }
        }
    }

    private static function printable(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/', '?', $name) ?? '';

        return mb_strlen($clean) > 200 ? mb_substr($clean, 0, 197) . '...' : $clean;
    }
}
