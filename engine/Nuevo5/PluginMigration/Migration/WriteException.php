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

use RuntimeException;

/**
 * A file or directory could not be written: no space left or missing permissions.
 */
final class WriteException extends RuntimeException
{
    public function __construct(string $path)
    {
        parent::__construct('Kann nicht vollständig geschrieben werden (Speicherplatz und Schreibrechte prüfen): ' . $path);
    }
}
