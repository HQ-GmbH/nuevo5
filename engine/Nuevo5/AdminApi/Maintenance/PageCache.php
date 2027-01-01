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

namespace Nuevo5\AdminApi\Maintenance;

use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Http\ProblemException;
use RuntimeException;

/**
 * Empties caches, by default the HTTP cache, as a step of a run: a step that did not empty them must not count as done.
 */
final class PageCache
{
    /**
     * @param list<string> $names of CacheCleaner::ALL
     *
     * @throws ProblemException 409 with the code "busy": somebody else clears caches, the worker tries again
     * @throws RuntimeException the reason is in the log
     */
    public static function clear(CacheCleaner $caches, array $names = [CacheCleaner::HTTP]): void
    {
        $result = $caches->clear($names);
        if ($result === null) {
            throw new ProblemException(409, 'Conflict', 'Somebody else clears caches at the moment.', extensions: ['code' => 'busy']);
        }
        if ($result['failed'] !== []) {
            throw new RuntimeException('These caches could not be cleared: ' . implode(', ', $result['failed']));
        }
    }
}
