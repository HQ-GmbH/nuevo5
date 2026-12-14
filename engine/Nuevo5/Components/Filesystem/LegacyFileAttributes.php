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

use League\Flysystem\FileAttributes;

/**
 * File in the result of listContents() of the filesystems of the core, with the array keys of Flysystem 1 as bridge
 * for plugins ({@see LegacyAttributeKeys}).
 */
class LegacyFileAttributes extends FileAttributes
{
    use LegacyAttributeKeys;

    public static function fromAttributes(FileAttributes $attributes): self
    {
        return new self(
            $attributes->path(),
            $attributes->fileSize(),
            $attributes->visibility(),
            $attributes->lastModified(),
            $attributes->mimeType(),
            $attributes->extraMetadata()
        );
    }
}
