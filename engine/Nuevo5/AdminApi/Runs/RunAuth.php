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

namespace Nuevo5\AdminApi\Runs;

use Shopware_Components_Auth;
use stdClass;
use Zend_Auth_Storage_NonPersistent;

/**
 * The service "auth" while a run in the background works for a user: holds the identity only in memory, without
 * session, sign-in or adapters ({@see RunUsers::actAs()}).
 */
final class RunAuth extends Shopware_Components_Auth
{
    public function __construct(stdClass $identity)
    {
        parent::__construct();
        $storage = new Zend_Auth_Storage_NonPersistent();
        $storage->write($identity);
        $this->setStorage($storage);
    }
}
