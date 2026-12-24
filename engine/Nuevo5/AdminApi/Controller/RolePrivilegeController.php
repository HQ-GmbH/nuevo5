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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\PluginConfig\PluginConfigService;
use Nuevo5\AdminApi\Security\AccessActor;
use Nuevo5\AdminApi\Security\AccessGuard;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Internal\AclRights;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Shopware\Models\User\Privilege;
use Shopware\Models\User\Resource;
use Shopware\Models\User\Role;
use Shopware\Models\User\Rule;
use Symfony\Component\HttpFoundation\Request;

/**
 * Rights of a role: single privileges and whole areas (rule without privilege, which also covers privileges added
 * later). Rules this page does not know, e.g. a privilege for all areas, are kept.
 *
 * @phpstan-type Catalog array<int, array{name: string, plugin: string|null, pluginName: string|null, privileges: array<int, string>}>
 */
final class RolePrivilegeController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AccessGuard $guard,
        private readonly AclRights $rights,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/roles/{id}/privileges', methods: ['GET'], name: 'roles.privileges', acl: 'usermanager:read', requirements: self::ID)]
    public function privileges(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Sets the rights of the role. Privileges that a chosen one needs are added and reported in "added". Takes effect
     * with the next request of the users, their sessions stay.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/roles/{id}/privileges', methods: ['PUT'], name: 'roles.save_privileges', acl: 'usermanager:update', requirements: self::ID)]
    public function save(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $added = $this->guard->change($context, function (AccessActor $actor) use ($id, $body): array {
            if (!$actor->rights->exists($id)) {
                throw ProblemException::notFound('Unknown role.');
            }
            $actor->assertCovers($id);
            if ($actor->rights->isAdministrator($id)) {
                throw new ProblemException(409, 'Conflict', 'The role has all rights.', extensions: ['code' => 'administrator_role']);
            }
            $stored = $this->rules($id);
            $body = ChangeGuard::check(self::fingerprint($stored), $body, 'The rights of the role were changed in the meantime.');

            $catalog = $this->catalog();
            $resourceOf = [];
            foreach ($catalog as $resourceId => $resource) {
                $resourceOf += array_fill_keys(array_keys($resource['privileges']), $resourceId);
            }
            $resources = self::ids($body, 'resources', array_keys($catalog));
            $chosen = self::ids($body, 'privileges', array_keys($resourceOf));
            $privileges = $this->withRequirements($chosen, $resources, $catalog, $resourceOf, $actor, $id);

            $this->assertGrantable($actor, $catalog, $resourceOf, array_diff($resources, $stored['resources']), array_diff($privileges, $stored['privileges']));
            $this->store($id, $stored, $resources, $privileges, $resourceOf);

            return array_values(array_diff($privileges, $chosen));
        });

        return ['added' => $added] + $this->load($id, $context);
    }

    /**
     * Adds the privileges that the chosen ones need, also over several steps, unless the role has them already as part
     * of a whole area or from its parent role.
     *
     * @param list<int>       $chosen
     * @param list<int>       $resources
     * @param Catalog         $catalog
     * @param array<int, int> $resourceOf
     *
     * @return list<int>
     */
    private function withRequirements(array $chosen, array $resources, array $catalog, array $resourceOf, AccessActor $actor, int $roleId): array
    {
        $requirements = $this->requirements();
        $parent = $actor->rights->lineage($roleId)[1] ?? null;
        $privileges = array_fill_keys($chosen, true);
        $open = $chosen;
        foreach ($resources as $resourceId) {
            array_push($open, ...array_keys($catalog[$resourceId]['privileges']));
        }
        $seen = [];
        while ($open !== []) {
            $privilegeId = array_pop($open);
            if (isset($seen[$privilegeId])) {
                continue;
            }
            $seen[$privilegeId] = true;
            foreach ($requirements[$privilegeId] ?? [] as $required) {
                if (!isset($resourceOf[$required])) {
                    continue;
                }
                $open[] = $required;
                $resource = $catalog[$resourceOf[$required]];
                if (\in_array($resourceOf[$required], $resources, true)
                    || ($parent !== null && $actor->rights->allows($parent, $resource['name'], $resource['privileges'][$required]))) {
                    continue;
                }
                $privileges[$required] = true;
            }
        }

        return array_keys($privileges);
    }

    /**
     * Nobody gives a role a right without having it. Rights the role has already may stay.
     *
     * @param Catalog         $catalog
     * @param array<int, int> $resourceOf
     * @param array<int, int> $resources
     * @param array<int, int> $privileges
     */
    private function assertGrantable(AccessActor $actor, array $catalog, array $resourceOf, array $resources, array $privileges): void
    {
        $missing = [];
        foreach ($resources as $resourceId) {
            if (!$actor->rights->allows($actor->roleId, $catalog[$resourceId]['name'], null)) {
                $missing[] = $catalog[$resourceId]['name'];
            }
        }
        foreach ($privileges as $privilegeId) {
            $resource = $catalog[$resourceOf[$privilegeId]];
            if (!$actor->rights->allows($actor->roleId, $resource['name'], $resource['privileges'][$privilegeId])) {
                $missing[] = $resource['name'] . ':' . $resource['privileges'][$privilegeId];
            }
        }
        if ($missing !== []) {
            throw new ProblemException(403, 'Forbidden', 'You can only give rights that you have yourself.', extensions: ['code' => 'privilege_exceeds', 'privileges' => $missing]);
        }
    }

    /**
     * @param array{resources: list<int>, privileges: list<int>, other: int} $stored
     * @param list<int>                                                      $resources
     * @param list<int>                                                      $privileges
     * @param array<int, int>                                                $resourceOf
     */
    private function store(int $roleId, array $stored, array $resources, array $privileges, array $resourceOf): void
    {
        foreach (array_diff($stored['resources'], $resources) as $resourceId) {
            $this->connection->executeStatement('DELETE FROM s_core_acl_roles WHERE roleID = ? AND resourceID = ? AND privilegeID IS NULL', [$roleId, $resourceId]);
        }
        foreach (array_diff($stored['privileges'], $privileges) as $privilegeId) {
            $this->connection->executeStatement('DELETE FROM s_core_acl_roles WHERE roleID = ? AND resourceID IS NOT NULL AND privilegeID = ?', [$roleId, $privilegeId]);
        }

        $role = $this->models->find(Role::class, $roleId) ?? throw ProblemException::notFound('Unknown role.');
        $new = array_map(static fn (int $resourceId): array => [$resourceId, null], array_values(array_diff($resources, $stored['resources'])));
        foreach (array_diff($privileges, $stored['privileges']) as $privilegeId) {
            $new[] = [$resourceOf[$privilegeId], $privilegeId];
        }
        foreach ($new as [$resourceId, $privilegeId]) {
            $rule = new Rule();
            $rule->setRole($role);
            $rule->setRoleId($roleId);
            $rule->setResource($this->models->find(Resource::class, $resourceId));
            $rule->setResourceId($resourceId);
            $rule->setPrivilege($privilegeId !== null ? $this->models->find(Privilege::class, $privilegeId) : null);
            $rule->setPrivilegeId($privilegeId);
            $this->models->persist($rule);
        }
        $this->models->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $actor = $this->guard->actor($context);
        if (!$actor->rights->exists($id)) {
            throw ProblemException::notFound('Unknown role.');
        }
        $stored = $this->rules($id);
        $requirements = $this->requirements();
        $parent = $actor->rights->lineage($id)[1] ?? null;
        $inherited = static fn (string $resource, ?string $privilege): bool => $parent !== null && $actor->rights->allows($parent, $resource, $privilege);

        $locale = $context->getIdentity()->locale ?? null;
        $language = $locale instanceof Locale ? $locale->getLocale() : 'en_GB';
        $labels = [];

        $resources = [];
        foreach ($this->catalog($language) as $resourceId => $resource) {
            $plugin = $resource['pluginName'];
            $texts = $plugin !== null ? ($labels[$plugin] ??= $this->rights->labels($plugin, $language))[$resource['name']] ?? null : null;
            $privileges = [];
            foreach ($resource['privileges'] as $privilegeId => $name) {
                $privileges[] = [
                    'id' => $privilegeId,
                    'name' => $name,
                    'label' => $texts['privileges'][$name] ?? null,
                    'requires' => $requirements[$privilegeId] ?? [],
                    'granted' => \in_array($privilegeId, $stored['privileges'], true),
                    'inherited' => $inherited($resource['name'], $name),
                    'grantable' => $actor->rights->allows($actor->roleId, $resource['name'], $name),
                ];
            }
            $resources[] = [
                'id' => $resourceId,
                'name' => $resource['name'],
                // Text from the acl.xml of the plugin
                'label' => $texts['label'] ?? null,
                'plugin' => $resource['plugin'],
                'granted' => \in_array($resourceId, $stored['resources'], true),
                'inherited' => $inherited($resource['name'], null),
                'grantable' => $actor->rights->allows($actor->roleId, $resource['name'], null),
                'privileges' => $privileges,
            ];
        }

        return [
            'roleId' => $id,
            'administrator' => $actor->rights->isAdministrator($id),
            'editable' => $actor->covers($id) && !$actor->rights->isAdministrator($id),
            'changed' => self::fingerprint($stored),
            'otherRules' => $stored['other'],
            'resources' => $resources,
        ];
    }

    /**
     * Own rules of the role: whole areas, single privileges and the number of other rules (without area).
     *
     * @return array{resources: list<int>, privileges: list<int>, other: int}
     */
    private function rules(int $roleId): array
    {
        $rules = ['resources' => [], 'privileges' => [], 'other' => 0];
        foreach ($this->connection->fetchAllAssociative('SELECT DISTINCT resourceID, privilegeID FROM s_core_acl_roles WHERE roleID = ? ORDER BY resourceID, privilegeID', [$roleId]) as $row) {
            if ($row['resourceID'] !== null && $row['privilegeID'] === null) {
                $rules['resources'][] = (int) $row['resourceID'];
            } elseif ($row['resourceID'] !== null) {
                $rules['privileges'][] = (int) $row['privilegeID'];
            } elseif ($row['privilegeID'] !== null) {
                ++$rules['other'];
            }
        }

        return $rules;
    }

    /**
     * @return Catalog
     */
    private function catalog(string $language = 'de'): array
    {
        $catalog = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.id, r.name, pl.label AS plugin_label, pl.translations AS plugin_translations, pl.name AS plugin_name, p.id AS privilege_id, p.name AS privilege
             FROM s_core_acl_resources r
             LEFT JOIN s_core_plugins pl ON pl.id = r.pluginID
             LEFT JOIN s_core_acl_privileges p ON p.resourceID = r.id
             ORDER BY r.name, r.id, p.id'
        ) as $row) {
            $id = (int) $row['id'];
            if (!isset($catalog[$id])) {
                $plugin = $row['plugin_name'] !== null ? (string) $row['plugin_name'] : null;
                $label = $plugin !== null ? PluginConfigService::pluginLabel((string) $row['plugin_label'], $row['plugin_translations'], $language) : '';
                $catalog[$id] = ['name' => (string) $row['name'], 'plugin' => $label !== '' ? $label : $plugin, 'pluginName' => $plugin, 'privileges' => []];
            }
            if ($row['privilege_id'] !== null) {
                $catalog[$id]['privileges'][(int) $row['privilege_id']] = (string) $row['privilege'];
            }
        }

        return $catalog;
    }

    /**
     * @return array<int, list<int>> privilege => privileges it needs
     */
    private function requirements(): array
    {
        $requirements = [];
        foreach ($this->connection->fetchAllAssociative('SELECT privilege_id, required_privilege_id FROM s_core_acl_privilege_requirements ORDER BY required_privilege_id') as $row) {
            $requirements[(int) $row['privilege_id']][] = (int) $row['required_privilege_id'];
        }

        return $requirements;
    }

    /**
     * @param array{resources: list<int>, privileges: list<int>, other: int} $rules
     */
    private static function fingerprint(array $rules): string
    {
        sort($rules['resources']);
        sort($rules['privileges']);

        return ChangeGuard::fingerprint($rules);
    }

    /**
     * @param array<string, mixed> $body
     * @param list<int>            $known
     *
     * @return list<int>
     */
    private static function ids(array $body, string $field, array $known): array
    {
        $ids = $body[$field] ?? null;
        if (!\is_array($ids) || !array_is_list($ids) || array_filter($ids, static fn (mixed $id): bool => !\is_int($id)) !== []) {
            throw ProblemException::badRequest(sprintf('"%s" must be a list of ids.', $field));
        }
        if (array_diff($ids, $known) !== []) {
            throw ProblemException::invalidFields([['field' => $field, 'code' => 'unknown']]);
        }

        return array_values(array_unique($ids));
    }
}
