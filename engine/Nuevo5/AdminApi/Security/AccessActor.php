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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Acl\RoleRights;

/**
 * The signed-in user while users, roles or rights are changed: nobody gives or manages more rights than the own ones.
 */
final class AccessActor
{
    public function __construct(
        public readonly int $userId,
        public readonly int $roleId,
        public readonly RoleRights $rights,
    ) {
    }

    public function isAdministrator(): bool
    {
        return $this->rights->isAdministrator($this->roleId);
    }

    /**
     * Whether the actor has all rights of the role. Needed to change the role or its users and to assign it.
     */
    public function covers(int $roleId): bool
    {
        return $this->rights->covers($this->roleId, $roleId);
    }

    /**
     * @throws ProblemException 403, code "role_exceeds"
     */
    public function assertCovers(int $roleId): void
    {
        if (!$this->covers($roleId)) {
            throw new ProblemException(403, 'Forbidden', 'The role has rights that you do not have yourself.', extensions: ['code' => 'role_exceeds']);
        }
    }

    /**
     * @throws ProblemException 403, code "administrators_only"
     */
    public function assertAdministrator(): void
    {
        if (!$this->isAdministrator()) {
            throw new ProblemException(403, 'Forbidden', 'Only administrators may do this.', extensions: ['code' => 'administrators_only']);
        }
    }
}
