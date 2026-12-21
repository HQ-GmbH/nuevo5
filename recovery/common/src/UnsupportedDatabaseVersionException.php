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

namespace Shopware\Recovery\Common;

use RuntimeException;

class UnsupportedDatabaseVersionException extends RuntimeException
{
    private const MESSAGE = 'Your database server (%1$s) is too old. nuevo5 requires at least MySQL %2$s or MariaDB %3$s. Please update the database server or contact your hosting provider.';

    public function __construct(
        private readonly string $server,
        private readonly string $minimumMySQL,
        private readonly string $minimumMariaDB
    ) {
        parent::__construct($this->format(self::MESSAGE));
    }

    /**
     * @param string $template translated text with the placeholders %1$s (server and version), %2$s (minimum MySQL
     *                         version) and %3$s (minimum MariaDB version)
     */
    public function format(string $template): string
    {
        return sprintf($template, $this->server, $this->minimumMySQL, $this->minimumMariaDB);
    }
}
