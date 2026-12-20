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

namespace Nuevo5\AdminApi\ImportExport;

use RuntimeException;

/**
 * A file of the import or export that cannot be read or written; the code says why (for clients and the console).
 *
 * Codes: "format" (unknown or damaged file), "encoding" (text not in the chosen character set), "empty" (no header),
 * "rows" (more rows than allowed), "columns" (more than {@see TableReader::MAX_COLUMNS} columns), "size" (file or
 * unpacked content too large), "header" (empty or duplicate column names), "write".
 */
final class TableException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly ?int $limit = null)
    {
        parent::__construct($message);
    }
}
