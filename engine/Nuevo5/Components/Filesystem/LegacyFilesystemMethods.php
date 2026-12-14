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

use BadMethodCallException;
use League\Flysystem\StorageAttributes;
use Nuevo5\Components\BridgeDeprecation;

/**
 * Bridge for plugins: methods of the Flysystem 1 FilesystemInterface that Flysystem 3 no longer has, implemented with
 * the methods of {@see \League\Flysystem\FilesystemOperator}. Every call reports a deprecation with the identifier
 * "flysystem-<method>" (docs/handbuch/STICHPUNKTE.md, "Flysystem 3: Änderungen für Plugins").
 *
 * Differences to Flysystem 1: errors are reported with the exceptions of Flysystem 3 (all implement
 * League\Flysystem\FilesystemException) instead of returning false; update(), put() and rename() do not check whether
 * the file exists. Methods with the same name in both versions (write(), read(), delete(), listContents() ...) work
 * like in Flysystem 3.
 */
trait LegacyFilesystemMethods
{
    /**
     * @deprecated since nuevo5 (Flysystem 3), use fileSize()
     */
    public function getSize(string $path): int
    {
        self::triggerLegacy('getSize', 'fileSize');

        return $this->fileSize($path);
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use lastModified()
     */
    public function getTimestamp(string $path): int
    {
        self::triggerLegacy('getTimestamp', 'lastModified');

        return $this->lastModified($path);
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use mimeType()
     */
    public function getMimetype(string $path): string
    {
        self::triggerLegacy('getMimetype', 'mimeType');

        return $this->mimeType($path);
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use visibility()
     */
    public function getVisibility(string $path): string
    {
        self::triggerLegacy('getVisibility', 'visibility');

        return $this->visibility($path);
    }

    /**
     * Metadata of a file like Flysystem 1 (type, path, timestamp, size).
     *
     * @deprecated since nuevo5 (Flysystem 3), use fileExists(), lastModified(), fileSize(), mimeType()
     *
     * @return array{type: string, path: string, timestamp: int, size?: int}
     */
    public function getMetadata(string $path): array
    {
        self::triggerLegacy('getMetadata', 'lastModified(), fileSize() or mimeType()');

        if (!$this->fileExists($path) && $this->directoryExists($path)) {
            return ['type' => StorageAttributes::TYPE_DIRECTORY, 'path' => $path, 'timestamp' => $this->lastModified($path)];
        }

        return [
            'type' => StorageAttributes::TYPE_FILE,
            'path' => $path,
            'timestamp' => $this->lastModified($path),
            'size' => $this->fileSize($path),
        ];
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use write() (overwrites existing files)
     *
     * @param array<string, mixed> $config
     */
    public function put(string $path, string $contents, array $config = []): bool
    {
        self::triggerLegacy('put', 'write');
        $this->write($path, $contents, $config);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use writeStream() (overwrites existing files)
     *
     * @param resource             $resource
     * @param array<string, mixed> $config
     */
    public function putStream(string $path, $resource, array $config = []): bool
    {
        self::triggerLegacy('putStream', 'writeStream');
        $this->writeStream($path, $resource, $config);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use write() (overwrites existing files)
     *
     * @param array<string, mixed> $config
     */
    public function update(string $path, string $contents, array $config = []): bool
    {
        self::triggerLegacy('update', 'write');
        $this->write($path, $contents, $config);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use writeStream() (overwrites existing files)
     *
     * @param resource             $resource
     * @param array<string, mixed> $config
     */
    public function updateStream(string $path, $resource, array $config = []): bool
    {
        self::triggerLegacy('updateStream', 'writeStream');
        $this->writeStream($path, $resource, $config);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use move()
     */
    public function rename(string $path, string $newpath): bool
    {
        self::triggerLegacy('rename', 'move');
        $this->move($path, $newpath);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use createDirectory()
     *
     * @param array<string, mixed> $config
     */
    public function createDir(string $dirname, array $config = []): bool
    {
        self::triggerLegacy('createDir', 'createDirectory');
        $this->createDirectory($dirname, $config);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use deleteDirectory()
     */
    public function deleteDir(string $dirname): bool
    {
        self::triggerLegacy('deleteDir', 'deleteDirectory');
        $this->deleteDirectory($dirname);

        return true;
    }

    /**
     * @deprecated since nuevo5 (Flysystem 3), use read() and delete()
     */
    public function readAndDelete(string $path): string
    {
        self::triggerLegacy('readAndDelete', 'read() and delete');
        $contents = $this->read($path);
        $this->delete($path);

        return $contents;
    }

    /**
     * Handlers (League\Flysystem\File, League\Flysystem\Directory) do not exist in Flysystem 3.
     *
     * @deprecated since nuevo5 (Flysystem 3), use the methods of the filesystem
     *
     * @return never
     */
    public function get(string $path, mixed $handler = null)
    {
        throw new BadMethodCallException(sprintf('Flysystem 3 has no handlers; get("%s") is not available. Use the methods of the filesystem, e.g. read() or fileExists().', $path));
    }

    /**
     * Filesystem plugins do not exist in Flysystem 3.
     *
     * @deprecated since nuevo5 (Flysystem 3)
     *
     * @return never
     */
    public function addPlugin(mixed $plugin)
    {
        throw new BadMethodCallException('Flysystem 3 has no filesystem plugins; addPlugin() is not available.');
    }

    private static function triggerLegacy(string $method, string $replacement): void
    {
        BridgeDeprecation::trigger(
            'flysystem-' . strtolower($method),
            'The method %s() of Flysystem 1 does not exist in Flysystem 3; nuevo5 provides it for plugins. Use %s() of League\Flysystem\FilesystemOperator.',
            $method,
            $replacement
        );
    }
}
