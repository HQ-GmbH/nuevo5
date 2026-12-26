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

/**
 * Writes files completely or fails: on a full disk PHP only warns and leaves a shortened file behind.
 */
final class FileWriter
{
    /**
     * @throws WriteException
     */
    public static function put(string $path, string $content): void
    {
        if (@file_put_contents($path, $content) !== \strlen($content)) {
            throw new WriteException($path);
        }
    }

    /**
     * @throws WriteException
     */
    public static function copy(string $source, string $target): void
    {
        if (!@copy($source, $target) || filesize($target) !== filesize($source)) {
            throw new WriteException($target);
        }
    }

    /**
     * @throws WriteException
     */
    public static function directory(string $path, int $mode = 0755): void
    {
        if (!@mkdir($path, $mode, true) && !is_dir($path)) {
            throw new WriteException($path);
        }
    }
}
