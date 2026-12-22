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
use Nuevo5\Components\Acl\BackendAccess;
use Nuevo5\Components\Acl\LastAdministratorException;
use Nuevo5\Components\Acl\RoleRights;

/**
 * Every change to users, roles, rights and access tokens through the Admin API goes through change().
 */
final class AccessGuard
{
    public function __construct(
        private readonly BackendAccess $access,
        private readonly PasswordConfirmation $confirmation,
    ) {
    }

    /**
     * Needs a session and the confirmed password; runs the change alone and with the rights as they are now.
     *
     * @template T
     *
     * @param callable(AccessActor): T $change
     *
     * @throws ProblemException 403 without confirmed password, 409 with code "last_admin"
     *
     * @return T
     */
    public function change(AdminApiContext $context, callable $change): mixed
    {
        $this->confirmation->require($context);
        try {
            return $this->access->change(fn (RoleRights $rights): mixed => $change($this->actorWith($context, $rights)));
        } catch (LastAdministratorException $exception) {
            throw new ProblemException(409, 'Conflict', 'At least one active user with an active administrator role must remain.', previous: $exception, extensions: ['code' => 'last_admin']);
        }
    }

    /**
     * The signed-in user or access token, to show what it may change.
     */
    public function actor(AdminApiContext $context): AccessActor
    {
        return $this->actorWith($context, $this->access->roleRights());
    }

    private function actorWith(AdminApiContext $context, RoleRights $rights): AccessActor
    {
        $userId = (int) ($context->getIdentity()->id ?? 0);
        $roleId = $context->getIntegrationTokenId() !== null ? (int) ($context->getIdentity()->roleID ?? 0) : $this->access->roleOfUser($userId);
        if ($roleId === null) {
            throw ProblemException::unauthorized('Sign in first.');
        }

        return new AccessActor($userId, $roleId, $rights);
    }
}
