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

namespace Nuevo5\Components\Acl;

/**
 * Rights of a backend role including those inherited from its parent roles, to compare them with the rights of the
 * signed-in user.
 *
 * @phpstan-type RoleRight array{resource: string|null, privilege: string|null}
 */
class RoleRights
{
    /**
     * @param array<int, int|null>        $parents role => parent role
     * @param array<int, list<RoleRight>> $rights  role => own rights; resource null: all resources, privilege null: all
     *                                             privileges
     */
    public function __construct(
        private readonly array $parents,
        private readonly array $rights
    ) {
    }

    /**
     * The role and the roles it inherits from.
     *
     * @return list<int>
     */
    public function lineage(int $roleId): array
    {
        $lineage = [];
        for ($id = $roleId; $id !== null && \array_key_exists($id, $this->parents) && !\in_array($id, $lineage, true); $id = $this->parents[$id]) {
            $lineage[] = $id;
        }

        return $lineage;
    }

    public function exists(int $roleId): bool
    {
        return \array_key_exists($roleId, $this->parents);
    }

    /**
     * Whether the role has all rights, itself or by inheritance.
     */
    public function isAdministrator(int $roleId): bool
    {
        return \in_array(['resource' => null, 'privilege' => null], $this->rightsOf($roleId), true);
    }

    /**
     * Whether a user has every right of the role.
     *
     * @param callable(string, string|null): bool $isAllowed resource, privilege (null: all of the resource)
     */
    public function isCoveredBy(int $roleId, callable $isAllowed): bool
    {
        foreach ($this->rightsOf($roleId) as $right) {
            if ($right['resource'] === null || !$isAllowed($right['resource'], $right['privilege'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the role has a right, itself, by inheritance or because it has more than that.
     *
     * @param string|null $resource  null: the privilege for all resources
     * @param string|null $privilege null: all privileges of the resource
     */
    public function allows(int $roleId, ?string $resource, ?string $privilege): bool
    {
        foreach ($this->rightsOf($roleId) as $right) {
            if (($right['resource'] === null || $right['resource'] === $resource)
                && ($right['privilege'] === null || $right['privilege'] === $privilege)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the first role has every right of the second one.
     */
    public function covers(int $roleId, int $otherRoleId): bool
    {
        foreach ($this->rightsOf($otherRoleId) as $right) {
            if (!$this->allows($roleId, $right['resource'], $right['privilege'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<RoleRight>
     */
    private function rightsOf(int $roleId): array
    {
        $rights = [];
        foreach ($this->lineage($roleId) as $id) {
            array_push($rights, ...$this->rights[$id] ?? []);
        }

        return $rights;
    }
}
