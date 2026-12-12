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

namespace Shopware\Bundle\PluginInstallerBundle\Exception;

use RuntimeException;

/**
 * Thrown when a store request is attempted although the store connection is disabled (config "store.enabled").
 *
 * Deliberately not a StoreException: the backend treats StoreExceptions as account or shop secret problems.
 */
class StoreDisabledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The connection to the store is disabled (config option "store.enabled").');
    }
}
