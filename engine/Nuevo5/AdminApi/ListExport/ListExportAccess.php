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

namespace Nuevo5\AdminApi\ListExport;

use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Role;
use Shopware\Models\User\User;
use Shopware_Components_Acl;
use stdClass;

/**
 * The owner of an export for the background worker, which has no session: the user or access token as it is now, so
 * that an export stops when the user is deactivated, the token is revoked or the role loses the privilege.
 */
class ListExportAccess
{
    public function __construct(
        private readonly ModelManager $models,
        private readonly Shopware_Components_Acl $acl,
        private readonly IntegrationTokenRepository $tokens,
    ) {
    }

    /**
     * @param array<string, mixed> $row record of an export
     */
    public function contextOf(array $row): ?AdminApiContext
    {
        return $row['token_id'] !== null ? $this->ofToken((int) $row['token_id']) : $this->ofUser((int) $row['user_id']);
    }

    private function ofUser(int $userId): ?AdminApiContext
    {
        $user = $this->models->find(User::class, $userId);
        if (!$user instanceof User || !$user->getActive()) {
            return null;
        }
        $role = $this->role($user->getRoleId());
        if ($role === null) {
            return null;
        }
        $identity = new stdClass();
        $identity->id = $userId;
        $identity->username = $user->getUsername();
        $identity->name = $user->getName();
        $identity->email = $user->getEmail();
        $identity->locale = $this->models->find(Locale::class, $user->getLocaleId());
        $identity->roleID = $role->getId();
        $identity->role = $role;

        return new AdminApiContext($identity, null, $this->acl);
    }

    private function ofToken(int $tokenId): ?AdminApiContext
    {
        $token = $this->tokens->findUsableById($tokenId);
        $role = $token !== null ? $this->role($token['roleId']) : null;
        if ($token === null || $role === null) {
            return null;
        }
        $identity = new stdClass();
        $identity->id = 0;
        $identity->username = 'integration:' . $token['name'];
        $identity->name = $token['name'];
        $identity->email = '';
        $identity->locale = null;
        $identity->roleID = $role->getId();
        $identity->role = $role;

        return new AdminApiContext($identity, null, $this->acl, $tokenId);
    }

    private function role(int $roleId): ?Role
    {
        $role = $this->models->find(Role::class, $roleId);

        return $role instanceof Role && $role->getEnabled() ? $role : null;
    }
}
