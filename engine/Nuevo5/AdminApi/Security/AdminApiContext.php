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

namespace Nuevo5\AdminApi\Security;

use Enlight_Components_Session_Namespace;
use Nuevo5\PluginSdk\PluginApi;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use stdClass;

/**
 * Who calls the Admin API: the signed-in backend user, with role, session and CSRF token, or an integration
 * with an access token (role of the token, no session). For public routes without a session, getIdentity() is null.
 */
#[PluginApi(constructor: false)]
final class AdminApiContext
{
    public function __construct(
        private readonly ?stdClass $identity,
        private readonly ?Enlight_Components_Session_Namespace $session,
        private readonly Shopware_Components_Acl $acl,
        private readonly ?int $integrationTokenId = null,
    ) {
    }

    /**
     * Id of the access token of an integration (C1d), null for a signed-in backend user with session.
     */
    public function getIntegrationTokenId(): ?int
    {
        return $this->integrationTokenId;
    }

    public function isAuthenticated(): bool
    {
        return $this->identity !== null;
    }

    public function getIdentity(): ?stdClass
    {
        return $this->identity;
    }

    public function getSession(): ?Enlight_Components_Session_Namespace
    {
        return $this->session;
    }

    public function getRole(): ?Role
    {
        $role = $this->identity->role ?? null;

        return $role instanceof Role ? $role : null;
    }

    /**
     * Same semantics as the ACL of the Ext JS backend, with one difference: a resource that does
     * not exist is not allowed, not even for a global administrator.
     */
    public function isAllowed(string $resource, string $privilege): bool
    {
        $role = $this->getRole();
        if ($role === null || !$this->acl->hasRole($role)) {
            return false;
        }
        if (!$this->acl->has($resource)) {
            return false;
        }

        return $this->acl->isAllowed($role, $resource, $privilege);
    }

    /**
     * For display only (menu): like the Ext JS backend, a resource without ACL entry is visible.
     */
    public function isVisible(string $resource, string $privilege): bool
    {
        $role = $this->getRole();
        if ($role === null || !$this->acl->hasRole($role)) {
            return false;
        }
        if (!$this->acl->has($resource)) {
            return true;
        }

        return $this->acl->isAllowed($role, $resource, $privilege);
    }
}
