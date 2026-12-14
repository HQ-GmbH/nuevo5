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

use League\Flysystem\DirectoryListing;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;

/**
 * Filesystem of the core services (shopware.filesystem.public, shopware.filesystem.private, media): a Flysystem 3
 * filesystem (subclass of League\Flysystem\Filesystem) with the methods of Flysystem 1 that Flysystem 3 no longer has,
 * as bridge for plugins ({@see LegacyFilesystemMethods}). getAdapter() returns the adapter like Flysystem 1.
 */
class CompatibleFilesystem extends Filesystem
{
    use LegacyFilesystemMethods;

    private FilesystemAdapter $filesystemAdapter;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(FilesystemAdapter $adapter, array $config = [])
    {
        parent::__construct($adapter, $config);
        $this->filesystemAdapter = $adapter;
    }

    public function getAdapter(): FilesystemAdapter
    {
        return $this->filesystemAdapter;
    }

    /**
     * The result can also be counted and its entries provide the array keys of Flysystem 1, as bridge for plugins
     * ({@see LegacyDirectoryListing}).
     */
    public function listContents(string $location, bool $deep = self::LIST_SHALLOW): DirectoryListing
    {
        return new LegacyDirectoryListing(parent::listContents($location, $deep));
    }
}
