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

namespace Nuevo5\AdminApi\Http;

use Nuevo5\PluginMigration\Archive\ExtractionException;

/**
 * Answer for a ZIP file with code that was refused, the same for plugins, themes and the plugin migration: the client
 * has a text for every reason.
 */
final class ArchiveProblem
{
    public const CODE = 'archive_invalid';

    public static function from(ExtractionException $exception): ProblemException
    {
        return new ProblemException(422, 'Unprocessable Content', 'The ZIP file was refused, nothing was changed. "archive" names the reason.', previous: $exception, extensions: [
            'code' => self::CODE,
            'archive' => ['reason' => $exception->reason, 'entry' => $exception->entry],
        ]);
    }
}
