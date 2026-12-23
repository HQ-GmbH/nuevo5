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

namespace Nuevo5\PluginSdk\Internal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use RuntimeException;

/**
 * Brings the rights of a plugin from its acl.xml into the database.
 *
 * New rights are created before the plugin is installed or updated, old ones are removed after a successful update only:
 * a failed update must not cost the roles their rights. A resource of the core or of another plugin is never changed.
 *
 * @phpstan-import-type AclResources from AclFile
 */
final class AclSynchronizer
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Creates missing resources, privileges and dependencies. Those the plugin created itself before are taken over.
     *
     * @param AclResources $resources
     *
     * @throws RuntimeException if a resource belongs to the core or to another plugin
     */
    public function create(int $pluginId, array $resources): void
    {
        $this->connection->transactional(function () use ($pluginId, $resources): void {
            $known = $this->resources(array_keys($resources));
            foreach ($resources as $name => $resource) {
                $owner = $known[$name] ?? null;
                if ($owner !== null && !$owner['orphaned'] && $owner['pluginId'] !== $pluginId) {
                    throw new RuntimeException(\sprintf(
                        'The right "%s" from %s already belongs to %s. Nothing was changed. The plugin needs another name for it.',
                        $name,
                        AclFile::PATH,
                        $owner['plugin'] === null ? 'the shop' : \sprintf('the plugin "%s"', $owner['plugin'])
                    ));
                }
                if ($owner === null) {
                    $this->connection->insert('s_core_acl_resources', ['name' => $name, 'pluginID' => $pluginId]);
                    $id = (int) $this->connection->lastInsertId();
                } else {
                    $id = $owner['id'];
                    if ($owner['orphaned']) {
                        $this->connection->update('s_core_acl_resources', ['pluginID' => $pluginId], ['id' => $id]);
                    }
                }
                $this->createPrivileges($id, $resource['privileges']);
            }
        });
    }

    /**
     * Removes what the file no longer names, with the assignments to roles.
     *
     * @param AclResources $resources
     */
    public function prune(int $pluginId, array $resources): void
    {
        $this->connection->transactional(function () use ($pluginId, $resources): void {
            foreach ($this->ownResources($pluginId) as $id => $name) {
                if (!isset($resources[$name])) {
                    $this->removeResource($id);
                    continue;
                }
                $privileges = $this->privileges($id);
                $wanted = $resources[$name]['privileges'];
                $this->removePrivileges(array_values(array_diff_key($privileges, $wanted)));
                foreach (array_intersect_key($wanted, $privileges) as $privilege => ['requires' => $required]) {
                    $this->connection->executeStatement(
                        'DELETE r FROM s_core_acl_privilege_requirements r
                         INNER JOIN s_core_acl_privileges p ON p.id = r.required_privilege_id
                         WHERE r.privilege_id = ? AND p.resourceID = ? AND p.name <> ?',
                        [$privileges[$privilege], $id, $required ?? '']
                    );
                }
            }
        });
    }

    /**
     * Removes all rights of the plugin, with the assignments to roles.
     */
    public function remove(int $pluginId): void
    {
        $this->prune($pluginId, []);
    }

    /**
     * Resources and privileges ("resource" or "resource:privilege") that do not exist yet, and the owners of those
     * the plugin must not use.
     *
     * @param AclResources $resources
     *
     * @return array{new: list<string>, taken: array<string, string|null>} owner by resource, null: the core
     */
    public function compare(string $plugin, array $resources): array
    {
        $new = $taken = [];
        $known = $this->resources(array_keys($resources));
        foreach ($resources as $name => $resource) {
            $owner = $known[$name] ?? null;
            if ($owner !== null && !$owner['orphaned'] && $owner['plugin'] !== $plugin) {
                $taken[$name] = $owner['plugin'];
                continue;
            }
            $privileges = $owner !== null ? $this->privileges($owner['id']) : [];
            foreach (array_keys(array_diff_key($resource['privileges'], $privileges)) as $privilege) {
                $new[] = $name . ':' . $privilege;
            }
        }

        return ['new' => $new, 'taken' => $taken];
    }

    /**
     * @param array<string, array{labels: array<string, string>, requires: string|null}> $privileges
     */
    private function createPrivileges(int $resourceId, array $privileges): void
    {
        $ids = $this->privileges($resourceId);
        foreach (array_keys(array_diff_key($privileges, $ids)) as $name) {
            $this->connection->insert('s_core_acl_privileges', ['resourceID' => $resourceId, 'name' => $name]);
            $ids[$name] = (int) $this->connection->lastInsertId();
        }
        foreach ($privileges as $name => ['requires' => $required]) {
            if ($required !== null) {
                $this->connection->executeStatement(
                    'INSERT IGNORE INTO s_core_acl_privilege_requirements (privilege_id, required_privilege_id) VALUES (?, ?)',
                    [$ids[$name], $ids[$required]]
                );
            }
        }
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, array{id: int, pluginId: int|null, plugin: string|null, orphaned: bool}> by name in lower case letters
     */
    private function resources(array $names): array
    {
        $resources = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.id, r.name, r.pluginID AS plugin_id, p.name AS plugin
             FROM s_core_acl_resources r
             LEFT JOIN s_core_plugins p ON p.id = r.pluginID
             WHERE r.name IN (?)
             ORDER BY r.id DESC',
            [$names],
            [ArrayParameterType::STRING]
        ) as $row) {
            $pluginId = $row['plugin_id'] !== null ? (int) $row['plugin_id'] : null;
            $resources[strtolower((string) $row['name'])] = [
                'id' => (int) $row['id'],
                'pluginId' => $pluginId,
                'plugin' => $row['plugin'] !== null ? (string) $row['plugin'] : null,
                // Left by a plugin whose row was deleted
                'orphaned' => $pluginId !== null && $row['plugin'] === null,
            ];
        }

        return $resources;
    }

    /**
     * @return array<int, string> name in lower case letters by id
     */
    private function ownResources(int $pluginId): array
    {
        $resources = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_acl_resources WHERE pluginID = ?', [$pluginId]) as $row) {
            $resources[(int) $row['id']] = strtolower((string) $row['name']);
        }

        return $resources;
    }

    /**
     * @return array<string, int> id by name
     */
    private function privileges(int $resourceId): array
    {
        $privileges = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_acl_privileges WHERE resourceID = ?', [$resourceId]) as $row) {
            $privileges[(string) $row['name']] = (int) $row['id'];
        }

        return $privileges;
    }

    private function removeResource(int $id): void
    {
        $this->removePrivileges(array_values($this->privileges($id)));
        $this->connection->executeStatement('DELETE FROM s_core_acl_roles WHERE resourceID = ?', [$id]);
        $this->connection->delete('s_core_acl_resources', ['id' => $id]);
    }

    /**
     * @param list<int> $ids
     */
    private function removePrivileges(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        foreach ([
            'DELETE FROM s_core_acl_roles WHERE privilegeID IN (:ids)',
            'DELETE FROM s_core_acl_privilege_requirements WHERE privilege_id IN (:ids) OR required_privilege_id IN (:ids)',
            'DELETE FROM s_core_acl_privileges WHERE id IN (:ids)',
        ] as $sql) {
            $this->connection->executeStatement($sql, ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
        }
    }
}
