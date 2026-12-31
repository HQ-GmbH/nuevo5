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

namespace Shopware\Recovery\Update;

use Shopware\Components\Migrations\Manager;

/**
 * An older package on the database of a newer version: the updater would find nothing to migrate and still replace files
 * and texts, and the shop would no longer start.
 */
class DowngradeCheck
{
    public const MESSAGE = 'The database of this shop belongs to a newer version of nuevo5 than this package (step %1$s, the package ends at %2$s). A way back to an older version is only possible with your backup: restore the files and the database completely.';

    public function __construct(private readonly Manager $migrations, private readonly string $migrationDirectory)
    {
    }

    /**
     * @param string $template translated text with the placeholders %1$s (last migration of the database) and %2$s
     *                         (last migration of the package)
     *
     * @return string|null null if the package may be installed
     */
    public function getError(string $template = self::MESSAGE): ?string
    {
        $newest = 0;
        foreach (glob($this->migrationDirectory . '/*.php') ?: [] as $file) {
            if (preg_match('/^(\d+)-.+\.php$/D', basename($file), $match)) {
                $newest = max($newest, (int) $match[1]);
            }
        }
        if ($newest === 0) {
            return null;
        }

        $current = (int) $this->migrations->getCurrentVersion();

        return $current > $newest ? sprintf($template, $current, $newest) : null;
    }
}
