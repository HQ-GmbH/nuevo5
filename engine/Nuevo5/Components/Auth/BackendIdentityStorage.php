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

namespace Nuevo5\Components\Auth;

use Enlight_Components_Session_Namespace;
use stdClass;
use Zend_Auth_Storage_Session;

/**
 * Keeps the signed-in backend user in the session without its login data ({@see BackendIdentity}).
 */
final class BackendIdentityStorage extends Zend_Auth_Storage_Session
{
    public function __construct(Enlight_Components_Session_Namespace $session)
    {
        parent::__construct($session);

        // Sessions from before an update continue and lose the fields with their next request
        $identity = $this->isEmpty() ? null : $this->read();
        if ($identity instanceof stdClass && !$identity instanceof BackendIdentity) {
            parent::write(BackendIdentity::fromObject($identity));
        }
    }

    /**
     * An object of a plugin stays the same one: the plugin may add role and language after writing it.
     *
     * @param mixed $contents
     *
     * @return void
     */
    public function write($contents)
    {
        if ($contents instanceof stdClass && !$contents instanceof BackendIdentity) {
            BackendIdentity::strip($contents);
        }
        parent::write($contents);
    }
}
