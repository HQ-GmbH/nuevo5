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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Internal\OriginStack;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Role;
use Shopware_Components_Acl;
use stdClass;

/**
 * User (or access token of an integration) a run in the background works for: privileges are read again from the
 * database before each step, and the core sees this user, e.g. in the status history of an order.
 *
 * A user counts as locked if the account was deleted or deactivated or its role is disabled. The short lock after
 * wrong passwords ("lockeduntil") does not count: it does not end a session either, and otherwise anybody could stop
 * the runs of a user from the sign-in page.
 */
class RunUsers
{
    public function __construct(
        private readonly Container $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly OriginStack $origins,
    ) {
    }

    /**
     * Who creates or continues a run, for the table of the runs.
     *
     * @return array{userId: ?int, tokenId: ?int, name: string}
     */
    public static function of(AdminApiContext $context): array
    {
        $identity = $context->getIdentity();
        $tokenId = $context->getIntegrationTokenId();
        $userId = (int) ($identity->id ?? 0);
        $name = (string) ($identity->name ?? $identity->username ?? '');

        return ['userId' => $tokenId === null && $userId > 0 ? $userId : null, 'tokenId' => $tokenId, 'name' => mb_substr($name, 0, 255)];
    }

    /**
     * The user with the privileges it has now.
     *
     * @throws ProblemException 409 "user_locked" if the user or the token may no longer sign in
     */
    public function context(?int $userId, ?int $tokenId): AdminApiContext
    {
        $identity = $tokenId !== null ? $this->token($tokenId) : $this->user((int) $userId);
        $role = $identity !== null ? $this->models->find(Role::class, $identity->roleID) : null;
        if ($identity === null || !$role instanceof Role || !$role->getEnabled()) {
            throw new ProblemException(409, 'Conflict', 'The user of the run may no longer sign in.', extensions: ['code' => 'user_locked']);
        }
        $identity->role = $role;
        $identity->locale = $identity->localeID !== null ? $this->models->find(Locale::class, $identity->localeID) : null;
        // A console worker runs for an hour: read the rules again instead of using those of its start
        $this->container->reset('acl');
        $acl = $this->container->get('acl');
        \assert($acl instanceof Shopware_Components_Acl);

        return new AdminApiContext($identity, null, $acl, $tokenId);
    }

    /**
     * Runs $work with the user as signed-in backend user of the core ("auth"), then puts the previous one back.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function actAs(AdminApiContext $context, callable $work): mixed
    {
        $identity = $context->getIdentity();
        \assert($identity instanceof stdClass);
        $previous = $this->container->initialized('auth') ? $this->container->get('auth') : null;
        $this->container->set('auth', new RunAuth($identity));
        try {
            // Changes are reported to plugins as those of this user or access token
            return $this->origins->during(OriginStack::of($context), $work);
        } finally {
            if ($previous !== null) {
                $this->container->set('auth', $previous);
            } else {
                $this->container->reset('auth');
            }
        }
    }

    private function user(int $userId): ?stdClass
    {
        $row = $this->connection->fetchAssociative('SELECT id, username, name, email, roleID, localeID FROM s_core_auth WHERE id = ? AND active = 1', [$userId]);
        if ($row === false) {
            return null;
        }
        $identity = new stdClass();
        $identity->id = (int) $row['id'];
        $identity->username = (string) $row['username'];
        $identity->name = (string) $row['name'];
        $identity->email = (string) $row['email'];
        $identity->roleID = (int) $row['roleID'];
        $identity->localeID = (int) $row['localeID'];

        return $identity;
    }

    /**
     * As the Admin API builds it for a request with an access token.
     */
    private function token(int $tokenId): ?stdClass
    {
        $row = $this->connection->fetchAssociative(
            'SELECT name, role_id FROM s_nuevo5_admin_api_token WHERE id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())',
            [$tokenId]
        );
        if ($row === false) {
            return null;
        }
        $identity = new stdClass();
        $identity->id = 0;
        $identity->username = 'integration:' . $row['name'];
        $identity->name = (string) $row['name'];
        $identity->email = '';
        $identity->roleID = (int) $row['role_id'];
        $identity->localeID = null;

        return $identity;
    }
}
