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

namespace Nuevo5\AdminApi\Cache;

use Doctrine\DBAL\Connection;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\TimestampPersistor;

/**
 * Compiled CSS and JavaScript of the themes. Every main shop gets a new time stamp: the shop then compiles the files
 * under a new name with the next page view, and browsers do not keep the old ones. The files that were in use until
 * now stay until the next time, because pages that are open or cached elsewhere still load them.
 */
final class ThemeFiles
{
    private const NAME = '/^(\d+)_[0-9a-f]{32}\.(?:css|js)(?:\.tmp)?$/D';

    public function __construct(
        private readonly Connection $connection,
        private readonly TimestampPersistor $timestamps,
        private readonly PathResolver $paths,
    ) {
    }

    public function renew(): void
    {
        $previous = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE main_id IS NULL') as $id) {
            $old = (int) $this->timestamps->getCurrentTimestamp((int) $id);
            $previous[] = $old;
            $this->timestamps->updateTimestamp((int) $id, max(time(), $old + 1));
        }
        $this->removeExcept($previous);
    }

    /**
     * Only files the theme compiler has written; the folder and other files in it stay.
     *
     * @param list<int> $timestamps
     */
    private function removeExcept(array $timestamps): void
    {
        $directory = $this->paths->getCacheDirectory();
        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $file) {
            if (preg_match(self::NAME, $file, $match) === 1 && !\in_array((int) $match[1], $timestamps, true)) {
                // Another request may have removed it already
                @unlink($directory . \DIRECTORY_SEPARATOR . $file);
            }
        }
    }
}
