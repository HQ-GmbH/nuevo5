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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AccessActor;
use Nuevo5\AdminApi\Security\AccessGuard;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Acl\BackendAccess;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\User\Role;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Roles of the backend (s_core_auth_roles, docs/backend/users-roles.md). Their rights: {@see RolePrivilegeController}.
 *
 * A role can only be changed by someone who has all of its rights. Only administrators give or take away "all rights".
 */
final class RoleController
{
    /**
     * Role of the installation; the updater and the command line expect it.
     */
    public const PROTECTED_ROLE = 'local_admins';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_DESCRIPTION = 5000;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AccessGuard $guard,
        private readonly BackendAccess $access,
        private readonly UsageCheck $usages,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/roles', methods: ['GET'], name: 'roles.list', acl: 'usermanager:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['items' => $this->load(null, $this->guard->actor($context))];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/roles/{id}', methods: ['GET'], name: 'roles.detail', acl: 'usermanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->one((int) $request->attributes->get('id'), $this->guard->actor($context));
    }

    /**
     * Creates a role without rights, or with a copy of the rights of another role ("copyFrom").
     */
    #[AdminRoute(path: '/roles', methods: ['POST'], name: 'roles.create', acl: 'usermanager:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $role = $this->guard->change($context, function (AccessActor $actor) use ($body): array {
            $input = $this->check($body, null);
            $copyFrom = $body['copyFrom'] ?? null;
            if ($copyFrom !== null) {
                if (!\is_int($copyFrom) || !$actor->rights->exists($copyFrom)) {
                    throw ProblemException::invalidFields([['field' => 'copyFrom', 'code' => 'unknown']]);
                }
                $actor->assertCovers($copyFrom);
                if ($actor->rights->isAdministrator($copyFrom)) {
                    throw ProblemException::invalidFields([['field' => 'copyFrom', 'code' => 'administrator']]);
                }
            }
            $admin = $input['admin'] ?? false;
            if ($admin) {
                $actor->assertAdministrator();
            }

            $role = new Role();
            $role->setSource('custom');
            $this->save($role, $input + ['description' => '', 'enabled' => true, 'admin' => false]);
            $id = (int) $role->getId();
            $this->setAdministrator($id, $admin);
            if ($copyFrom !== null) {
                // Inherited rights are copied as own ones, the new role has no parent
                foreach ($actor->rights->lineage($copyFrom) as $source) {
                    $this->connection->executeStatement(
                        'INSERT INTO s_core_acl_roles (roleID, resourceID, privilegeID)
                         SELECT DISTINCT ?, s.resourceID, s.privilegeID FROM s_core_acl_roles s
                         WHERE s.roleID = ? AND NOT EXISTS (
                             SELECT 1 FROM s_core_acl_roles t WHERE t.roleID = ? AND t.resourceID <=> s.resourceID AND t.privilegeID <=> s.privilegeID)',
                        [$id, $source, $id]
                    );
                }
            }

            return $this->one($id, $actor);
        });

        return ResponseFactory::json($role, 201);
    }

    /**
     * Changes the fields sent. A new name, state or "all rights" ends the sessions of all users of the role.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/roles/{id}', methods: ['PUT'], name: 'roles.update', acl: 'usermanager:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);

        return $this->guard->change($context, function (AccessActor $actor) use ($id, $body): array {
            $role = $this->manageable($id, $actor);
            $current = $this->one($id, $actor);
            $body = ChangeGuard::check((string) $current['changed'], $body, 'The role was changed in the meantime.');
            $input = $this->check($body, $id);

            $changes = array_filter(
                array_intersect_key($input, ['name' => 1, 'enabled' => 1, 'admin' => 1]),
                static fn (mixed $value, string $field): bool => $value !== $current[$field],
                \ARRAY_FILTER_USE_BOTH
            );
            if ($changes !== [] && $current['protected']) {
                throw self::conflict('protected_role', 'Name, state and rights of this role cannot be changed.');
            }
            if (isset($changes['admin'])) {
                $actor->assertAdministrator();
            }
            if ($id === $actor->roleId && ($input['enabled'] ?? true) === false) {
                throw self::conflict('own_role', 'You cannot deactivate your own role.');
            }
            $this->save($role, $input);
            if (isset($changes['admin'])) {
                $this->setAdministrator($id, (bool) $changes['admin']);
            }
            if ($changes !== []) {
                $this->access->endSessionsOfRole($id);
            }

            // The rights as they are after the change
            return ['signedOut' => $changes !== [] && $actor->roleId === $id]
                + $this->one($id, new AccessActor($actor->userId, $actor->roleId, $this->access->roleRights()));
        });
    }

    /**
     * Deletes a role that no user, access token or other role uses (409 "in_use").
     */
    #[AdminRoute(path: '/roles/{id}', methods: ['DELETE'], name: 'roles.delete', acl: 'usermanager:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->guard->change($context, function (AccessActor $actor) use ($id, $context): void {
            $role = $this->manageable($id, $actor);
            if ($role->getName() === self::PROTECTED_ROLE) {
                throw self::conflict('protected_role', 'This role cannot be deleted.');
            }
            $this->usages->assertDeletable('role', $id, false, $context);
            $this->models->remove($role);
            $this->models->flush();
            $this->connection->executeStatement('DELETE FROM s_core_acl_roles WHERE roleID = ?', [$id]);
        });

        return ResponseFactory::noContent();
    }

    private function manageable(int $id, AccessActor $actor): Role
    {
        $role = $this->models->find(Role::class, $id);
        if (!$role instanceof Role || !$actor->rights->exists($id)) {
            throw ProblemException::notFound('Unknown role.');
        }
        $this->models->refresh($role);
        $actor->assertCovers($id);

        return $role;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{name?: string, description?: string, enabled?: bool, admin?: bool}
     */
    private function check(array $body, ?int $id): array
    {
        $input = [];
        $errors = [];
        if (\array_key_exists('name', $body) || $id === null) {
            $name = \is_string($body['name'] ?? '') ? trim($body['name'] ?? '') : null;
            $code = match (true) {
                $name === null => 'type',
                $name === '' => 'required',
                mb_strlen($name) > 255 => 'length',
                preg_match('/[\x00-\x1F\x7F]/', $name) === 1 => 'invalid',
                $this->connection->fetchOne('SELECT id FROM s_core_auth_roles WHERE name = ? AND id <> ?', [$name, $id ?? 0]) !== false => 'taken',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => 'name', 'code' => $code];
            } else {
                $input['name'] = (string) $name;
            }
        }
        if (\array_key_exists('description', $body)) {
            if (!\is_string($body['description'])) {
                $errors[] = ['field' => 'description', 'code' => 'type'];
            } elseif (mb_strlen($body['description']) > self::MAX_DESCRIPTION) {
                $errors[] = ['field' => 'description', 'code' => 'length'];
            } else {
                $input['description'] = trim($body['description']);
            }
        }
        foreach (['enabled', 'admin'] as $field) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }
            if (!\is_bool($body[$field])) {
                $errors[] = ['field' => $field, 'code' => 'type'];
            } else {
                $input[$field] = $body[$field];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $input;
    }

    /**
     * @param array{name?: string, description?: string, enabled?: bool, admin?: bool} $input
     */
    private function save(Role $role, array $input): void
    {
        foreach (['enabled', 'admin'] as $field) {
            if (isset($input[$field])) {
                $input[$field] = (int) $input[$field];
            }
        }
        $role->fromArray($input);
        $this->models->persist($role);
        try {
            $this->models->flush();
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
        }
    }

    /**
     * "All rights" is a rule without resource and privilege; the unique key of the table does not cover it (NULL).
     */
    private function setAdministrator(int $id, bool $administrator): void
    {
        $this->connection->executeStatement('DELETE FROM s_core_acl_roles WHERE roleID = ? AND resourceID IS NULL AND privilegeID IS NULL', [$id]);
        if ($administrator) {
            $this->connection->insert('s_core_acl_roles', ['roleID' => $id, 'resourceID' => null, 'privilegeID' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $id, AccessActor $actor): array
    {
        return $this->load($id, $actor)[0] ?? throw ProblemException::notFound('Unknown role.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function load(?int $id, AccessActor $actor): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.id, r.name, r.description, r.source, r.enabled, r.admin, r.parentID, p.name AS parent,
                    (SELECT COUNT(*) FROM s_core_auth u WHERE u.roleID = r.id) AS users,
                    (SELECT COUNT(*) FROM s_nuevo5_admin_api_token t WHERE t.role_id = r.id AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > NOW())) AS tokens
             FROM s_core_auth_roles r
             LEFT JOIN s_core_auth_roles p ON p.id = r.parentID'
            . ($id !== null ? ' WHERE r.id = ?' : '') . ' ORDER BY r.name, r.id',
            $id !== null ? [$id] : []
        );

        return array_map(static function (array $row) use ($actor): array {
            $roleId = (int) $row['id'];
            $stored = [
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'enabled' => (int) $row['enabled'] === 1,
                'admin' => (int) $row['admin'] === 1,
            ];

            return ['id' => $roleId] + $stored + [
                // With rights inherited from the parent role
                'administrator' => $actor->rights->isAdministrator($roleId),
                'source' => (string) $row['source'],
                'parent' => $row['parentID'] !== null && $row['parent'] !== null ? ['id' => (int) $row['parentID'], 'name' => (string) $row['parent']] : null,
                'users' => (int) $row['users'],
                'tokens' => (int) $row['tokens'],
                'protected' => $row['name'] === self::PROTECTED_ROLE,
                'editable' => $actor->covers($roleId),
                'own' => $roleId === $actor->roleId,
                'changed' => ChangeGuard::fingerprint($stored),
            ];
        }, $rows);
    }

    private static function conflict(string $code, string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code]);
    }
}
