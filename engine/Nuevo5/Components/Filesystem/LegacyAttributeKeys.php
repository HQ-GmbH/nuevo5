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

use Nuevo5\Components\BridgeDeprecation;
use ReturnTypeWillChange;

/**
 * Bridge for plugins: keys of the arrays that listContents() of Flysystem 1 returned ("basename", "dirname",
 * "filename", "extension", "timestamp", "size", "mimetype"), read from the attributes of Flysystem 3. The keys
 * "path" and "type" work in Flysystem 3 itself. Reading an old key reports the deprecation "flysystem-listcontents-keys".
 *
 * @internal used by {@see LegacyFileAttributes} and {@see LegacyDirectoryAttributes}
 */
trait LegacyAttributeKeys
{
    public function offsetExists($offset): bool
    {
        if (\is_string($offset) && \in_array($offset, LegacyDirectoryListing::LEGACY_KEYS, true)) {
            return $this->legacyValue($offset) !== null;
        }

        return parent::offsetExists($offset);
    }

    #[ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        if (\is_string($offset) && \in_array($offset, LegacyDirectoryListing::LEGACY_KEYS, true)) {
            BridgeDeprecation::trigger(
                'flysystem-listcontents-keys',
                'The key "%s" of the entries of listContents() exists only in Flysystem 1; nuevo5 provides it for plugins. Use the methods of League\Flysystem\StorageAttributes, e.g. basename($item->path()), $item->lastModified() or $item->fileSize().',
                $offset
            );

            return $this->legacyValue($offset);
        }

        return parent::offsetGet($offset);
    }

    private function legacyValue(string $key): string|int|null
    {
        $path = $this->path();
        $dirname = \dirname($path);

        return match ($key) {
            'basename' => basename($path),
            'dirname' => $dirname === '.' ? '' : $dirname,
            'filename' => pathinfo($path, PATHINFO_FILENAME),
            'extension' => $this->isFile() && pathinfo($path, PATHINFO_EXTENSION) !== '' ? pathinfo($path, PATHINFO_EXTENSION) : null,
            'timestamp' => $this->lastModified(),
            'size' => $this instanceof LegacyFileAttributes ? $this->fileSize() : null,
            'mimetype' => $this instanceof LegacyFileAttributes ? $this->mimeType() : null,
            default => null,
        };
    }
}
