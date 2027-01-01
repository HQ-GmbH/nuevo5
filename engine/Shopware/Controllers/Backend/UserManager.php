<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Doctrine\ORM\AbstractQuery;
use Nuevo5\Components\Acl\AclRemover;
use Nuevo5\Components\Acl\ActionRules;
use Nuevo5\Components\Acl\BackendAccess;
use Nuevo5\Components\Acl\EntityAccess;
use Nuevo5\Components\Acl\LastAdministratorException;
use Nuevo5\Components\Acl\RoleRights;
use Nuevo5\Components\Config\SecretSetting;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Password\Manager;
use Shopware\Models\User\Privilege;
use Shopware\Models\User\Repository;
use Shopware\Models\User\Resource;
use Shopware\Models\User\Role;
use Shopware\Models\User\Rule;
use Shopware\Models\User\User;

class Shopware_Controllers_Backend_UserManager extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * Fields of a user that can be saved with updateUser
     */
    private const USER_FIELDS = [
        'username',
        'password',
        'encoder',
        'localeId',
        'roleId',
        'name',
        'email',
        'active',
        'apiKey',
        'lockedUntil',
        'extendedEditor',
        'disabledCache',
        'attribute',
    ];

    /**
     * Fields of a role that can be saved with updateRole
     */
    private const ROLE_FIELDS = ['name', 'description', 'source', 'enabled', 'admin', 'parentId'];

    /**
     * @var Repository
     */
    protected $userRepository;

    /**
     * @var ModelManager
     */
    private $modelManager;

    /**
     * @var Manager
     */
    private $manager;

    /**
     * @var Shopware_Components_Snippet_Manager
     */
    private $snippetManager;

    public function __construct(
        ModelManager $modelManager,
        Manager $manager,
        Shopware_Components_Snippet_Manager $snippetManager
    ) {
        $this->modelManager = $modelManager;
        $this->manager = $manager;
        $this->snippetManager = $snippetManager;
    }

    /**
     * Some actions from this controller must be password verified before being able to execute them,
     * this means that the administrator password must be entered again into a dialog box in order to execute
     * the requested action.
     *
     * @see Shopware_Controllers_Backend_Login::validatePasswordAction()
     */
    public function preDispatch()
    {
        parent::preDispatch();

        $calledAction = $this->Request()->getActionName();

        if (Shopware()->Plugins()->Backend()->Auth()->shouldAuth()
            && $this->isPasswordConfirmProtectedAction($calledAction)
            && !$this->container->get('backendsession')->offsetGet('passwordVerified')
        ) {
            $this->forward('passwordConfirmationRequired');
        }
    }

    /**
     * Displays a JSON string indicating failure for password confirmation
     */
    public function passwordConfirmationRequiredAction()
    {
        $this->Front()->Plugins()->Json()->setRenderer();

        $this->View()->assign([
            'success' => false,
            'data' => [],
        ]);
    }

    /**
     * If the requested action is meant to be password verified, unset the session flag in order
     * for it not to persist in other requests. In this way, the password verification process will be triggered
     * again.
     *
     * @see Shopware_Controllers_Backend_Login::validatePasswordAction()
     */
    public function postDispatch()
    {
        parent::postDispatch();

        $calledAction = $this->Request()->getActionName();
        $backendSession = $this->container->get('backendsession');

        if (
            Shopware()->Plugins()->Backend()->Auth()->shouldAuth()
            && $this->isPasswordConfirmProtectedAction($calledAction)
            && $backendSession->offsetGet('passwordVerified')
        ) {
            $backendSession->offsetUnset('passwordVerified');
        }
    }

    /**
     * Get data for the user identified by request["id"]
     *
     * @throws Enlight_Exception
     */
    public function getUserDetailsAction()
    {
        $params = $this->Request()->getParams();
        $id = $params['id'];
        if (empty($id)) {
            throw new Enlight_Exception('Empty id given');
        }
        $data = $this->getUserRepository()
            ->getUserDetailQuery($id)
            ->getOneOrNullResult(AbstractQuery::HYDRATE_ARRAY);

        $apiKey = $data['apiKey'] ?? null;
        $data = EntityAccess::removeSecretFields(User::class, $data ?? []);
        if (($this->_isAllowed('create') || $this->_isAllowed('update')) && $this->hasRightsOfRole((int) ($data['roleId'] ?? 0))) {
            // The form only needs to know whether there is a key
            $data['apiKey'] = SecretSetting::mask($apiKey);
        }

        $this->View()->assign(['success' => true, 'data' => $data, 'total' => 1]);
    }

    /**
     * Get a list of all backend users
     * Returns a JSON string from all registered backend users
     */
    public function getUsersAction()
    {
        $params = $this->Request()->getParams();
        $limit = (empty($params['limit'])) ? 20 : (int) $params['limit'];
        $offset = (empty($params['start'])) ? 0 : (int) $params['start'];
        $filter = (empty($params['search'])) ? null : $params['search'];

        if (!empty($filter)) {
            $offset = 0;
        }

        $query = $this->getUserRepository()
            ->getUsersQuery($filter, $limit, $offset);

        // Returns the total count of the query
        $totalResult = $this->modelManager->getQueryCount($query);

        // Returns the customer data
        $customers = $query->getArrayResult();

        $this->View()->assign([
            'success' => true,
            'data' => $customers,
            'total' => $totalResult,
        ]);
    }

    /**
     * Delete role from database
     * Identified by request parameter id
     *
     * @throws Exception
     */
    public function deleteRoleAction()
    {
        $this->changeAccess(function (): void {
            $this->deleteRole();
        });
    }

    /**
     * Update / create role
     * All params will be get from request object
     */
    public function updateRoleAction()
    {
        $this->changeAccess(function (): void {
            $this->updateRole();
        });
    }

    /**
     * Get all roles available in database
     * Strip roles that have parentID set - cause
     * this roles are assigned to particular users
     *
     * Sample json return value
     *                <code>
     *                {"success":true,"data":[{"id":1,"parentId":null,"name":"Administrators","description":"Default group that gains access to all shop functions","source":"build-in","enabled":1,"admin":1},{"id":2,"parentId":null,"name":"Test-Group1A","description":"Group that has restricted access ","source":"test","enabled":0,"admin":0},{"id":3,"parentId":null,"name":"Test-Group2","description":"Group that has restricted access ","source":"test","enabled":0,"admin":0},{"id":4,"parentId":3,"name":"Test-Group3","description":"Group that has restricted access ","source":"test","enabled":1,"admin":0}],"total":4}
     *                </code>
     */
    public function getRolesAction()
    {
        $limit = (int) $this->Request()->getParam('limit', 20);
        $offset = (int) $this->Request()->getParam('start', 0);
        $id = $this->Request()->getParam('id', null);

        if ($id !== null) {
            $queryBuilder = $this->getUserRepository()->getRolesQueryBuilder();
            $query = $queryBuilder
                ->setFirstResult(0)
                ->setMaxResults(1)
                ->andWhere('roles.id = :role_id')
                ->setParameter('role_id', (int) $id)
                ->getQuery();
            $count = 1;
        } else {
            $query = $this->getUserRepository()
                ->getRolesQuery($offset, $limit);
            $count = $this->get('models')->getQueryCount($query);
        }

        $roles = $query->getArrayResult();

        // Strip roles with parent id set
        foreach ($roles as &$role) {
            if ($role['parentID'] != null) {
                unset($role);
            }
        }
        $this->View()->assign([
            'success' => true,
            'data' => $roles,
            'total' => $count,
        ]);
    }

    /**
     * Updates a backend user based on the passed
     * values.
     *
     * Note that this method needs the following
     * fields: id, username, name, email, password and admin
     */
    public function updateUserAction()
    {
        $this->changeAccess(function (): void {
            $this->updateUser();
        });
    }

    /**
     * Unlocks a backend user
     */
    public function unlockUserAction()
    {
        $userId = (int) $this->Request()->getParam('userId');
        $user = $this->getUserRepository()->find($userId);
        if ($user instanceof User) {
            $this->denyUnlessHasRightsOfRole((int) $user->getRoleId());
        }

        try {
            $connection = $this->container->get(Connection::class);
            $connection->executeQuery('UPDATE s_core_auth SET lockedUntil = NOW(), failedLogins = 0 WHERE id = ?', [$userId]);
        } catch (Exception $e) {
            $this->View()->assign('success', false);

            return;
        }

        $this->View()->assign('success', true);
    }

    /**
     * Deletes a backend user from the database
     *
     * @throws Exception
     */
    public function deleteUserAction()
    {
        $this->changeAccess(function (): void {
            $this->deleteUser();
        });
    }

    /**
     * Event listener method which is used from the rules store to load first time the
     * resource and on node expand the privileges of the passed resource id.
     */
    public function getResourcesAction()
    {
        $search = $this->Request()->getParam('search');

        $resources = $this->getUserRepository()
            ->getResourcesQuery($search)
            ->getResult();

        $data = [];
        $role = $this->Request()->getParam('role');
        $resourceAdmins = [];

        /** @var Role|int $role */
        if ($role !== null && is_numeric($role)) {
            $role = $this->modelManager->find(Role::class, $role);

            $repository = $this->modelManager->getRepository(Rule::class);
            $adminRole = $repository->findOneBy([
                'roleId' => $role->getId(),
                'resourceId' => null,
                'privilegeId' => null,
            ]);

            $resourceAdmins = $this->getResourceAdminRules($role->getId());

            // The admin property is temporary used to flag the passed role as admin role
            if ($adminRole instanceof Rule && $adminRole->getRoleId()) {
                $role->setAdmin(1);
            } else {
                $role->setAdmin(0);
            }
        }

        foreach ($resources as $resource) {
            $data[] = $this->getResourceNode($resource, $role, $resourceAdmins);
        }

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'count' => \count($data),
        ]);
    }

    /**
     * Event listener method of the user manager backend module.
     * Will be fired when the user clicks the delete action column on a resource node of the rules tree panel.
     */
    public function deleteResourceAction()
    {
        $id = $this->Request()->getParam('id', null);
        /** @var Enlight_Components_Snippet_Namespace $namespace */
        $namespace = $this->snippetManager->getNamespace('backend/user_manager');

        if (empty($id)) {
            $this->View()->assign([
                'success' => false,
                'data' => $this->Request()->getParams(),
                'message' => $namespace->get('no_resource_passed', 'No valid resource id passed'),
            ]);

            return;
        }

        $resource = $this->modelManager->find(Resource::class, (int) $id);
        if ($resource instanceof Resource) {
            // Deleting a resource changes the access of all roles to its module.
            $this->denyUnlessAnyAllowed([[$resource->getName(), null]]);
            (new AclRemover($this->modelManager))->removeResource($resource);
        }

        $this->View()->assign([
            'success' => true,
            'data' => $this->Request()->getParams(),
        ]);
    }

    /**
     * Event listener method of the user manager backend module.
     * Will be fired when the user clicks the delete action column on a privilege node of the rules tree panel.
     */
    public function deletePrivilegeAction()
    {
        $id = $this->Request()->getParam('id', null);
        /** @var Enlight_Components_Snippet_Namespace $namespace */
        $namespace = $this->snippetManager->getNamespace('backend/user_manager');

        if (empty($id)) {
            $this->View()->assign([
                'success' => false,
                'data' => $this->Request()->getParams(),
                'message' => $namespace->get('no_privilege_passed', 'No valid privilege id passed'),
            ]);

            return;
        }

        $privilege = $this->modelManager->find(Privilege::class, (int) $id);
        if ($privilege instanceof Privilege) {
            // As for resources: without the right itself, the user cannot take it away from all roles
            $resource = $this->modelManager->find(Resource::class, (int) $privilege->getResourceId());
            if ($resource instanceof Resource) {
                $this->denyUnlessAnyAllowed([[$resource->getName(), $privilege->getName()]]);
            }
            (new AclRemover($this->modelManager))->removePrivileges([$privilege]);
        }

        $this->View()->assign([
            'success' => true,
            'data' => $this->Request()->getParams(),
        ]);
    }

    /**
     * Event listener method of the user manager backend module, which is fired
     * when the role detail store is loading.
     */
    public function getRolesDetailsAction()
    {
        $roles = $this->getUserRepository()
            ->getRoleDetailQuery()
            ->getArrayResult();

        foreach ($roles as &$role) {
            $role['privileges'] = [];
            foreach ($role['rules'] as $rule) {
                if (isset($rule['privilege'])) {
                    $role['privileges'][] = $rule['privilege'];
                }
            }
            unset($role['rules']);
        }
        unset($role);

        $this->View()->assign([
            'success' => true,
            'data' => $roles,
        ]);
    }

    /**
     * Event listener method of the user manager backend module, which is fired
     * when the user wants to create a new resource.
     */
    public function saveResourceAction()
    {
        $resource = new Resource();
        $data = $this->Request()->getParams();
        $resource->fromArray($data);
        if ($this->modelManager->getRepository(Resource::class)->findOneBy(['name' => $resource->getName()]) !== null) {
            $this->refuse('resource/alreadyExistingMessage', 'A resource with this name is already existing');

            return;
        }

        $this->modelManager->persist($resource);
        $this->modelManager->flush();

        $data = $this->modelManager->toArray($resource);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Event listener method of the user manager backend module, which is fired
     * when the user wants to create a new resource.
     */
    public function savePrivilegeAction()
    {
        $privilege = new Privilege();
        $data = $this->Request()->getParams();
        $privilege->fromArray($data);
        if ($this->modelManager->getRepository(Privilege::class)->findOneBy(['resourceId' => $privilege->getResourceId(), 'name' => $privilege->getName()]) !== null) {
            $this->refuse('privilege/alreadyExistingMessage', 'A privilege with this name already exists.');

            return;
        }

        $this->modelManager->persist($privilege);
        $this->modelManager->flush();

        $data = $this->modelManager->toArray($privilege);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Event listener method of the user manager backend module, which is fired
     * when the user changes the checkboxes of the rules tree and wants to assign the selected
     * privileges to the selected role.
     */
    public function updateRolePrivilegesAction()
    {
        $this->changeAccess(function (): void {
            $this->updateRolePrivileges();
        });
    }

    /**
     * Registers the different acl permission for the different controller actions.
     */
    protected function initAcl()
    {
        $this->addAclPermission('getUserDetails', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getUsers', 'read', 'Insufficient Permissions');
        $this->addAclPermission('deleteRole', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('getRoles', 'read', 'Insufficient Permissions');
        // creating or changing a user, see updateUserAction() for the exact right
        $this->addAclPermissionAnyOf([['usermanager', 'create'], ['usermanager', 'update']], ['updateUser', 'updateRole']);
        $this->addAclPermission('deleteUser', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('getResources', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getResourceNode', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getPrivilegeNode', 'read', 'Insufficient Permissions');
        $this->addAclPermission('deleteResource', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('getRolesDetails', 'read', 'Insufficient Permissions');
        $this->addAclPermission('saveResource', 'update', 'Insufficient Permissions');
        $this->addAclPermission('savePrivilege', 'update', 'Insufficient Permissions');
        $this->addAclPermission('updateRolePrivileges', 'update', 'Insufficient Permissions');
        $this->addAclPermissions('read', ['passwordConfirmationRequired']);
        $this->addAclPermissions('update', ['unlockUser']);
        $this->addAclPermissions('delete', ['deletePrivilege']);
    }

    /**
     * Runs a change to users, roles or rights alone, and refuses it if no active administrator would remain.
     *
     * @param callable(): void $change
     */
    private function changeAccess(callable $change): void
    {
        try {
            $this->get(BackendAccess::class)->change($change);
        } catch (LastAdministratorException $exception) {
            $this->View()->clearAssign();
            $this->View()->assign([
                'success' => false,
                'message' => $this->snippetManager->getNamespace('backend/user_manager')->get('last_administrator', $exception->getMessage()),
            ]);
        }
    }

    /**
     * Answers with a translated reason, which the user manager shows.
     */
    private function refuse(string $snippet, string $default, string ...$arguments): void
    {
        $text = (string) $this->snippetManager->getNamespace('backend/user_manager/view/main')->get($snippet, $default);
        $this->View()->assign(['success' => false, 'message' => $arguments !== [] ? sprintf($text, ...$arguments) : $text]);
    }

    /**
     * @see deleteRoleAction()
     */
    private function deleteRole(): void
    {
        $rolesRepository = $this->modelManager->getRepository(Role::class);
        $roleId = $this->Request()->getParam('id');

        if ($this->get('dbal_connection')->fetchOne('SELECT COUNT(id) > 0 FROM s_core_auth WHERE roleID = :roleID', ['roleID' => $roleId])) {
            $this->refuse('roles_list/hasUsers', 'Backend users still have this role. Give them another role first.');

            return;
        }
        $heirs = $this->get('dbal_connection')->fetchFirstColumn('SELECT name FROM s_core_auth_roles WHERE parentID = :roleID ORDER BY name', ['roleID' => $roleId]);
        if ($heirs !== []) {
            $this->refuse('roles_list/hasInheritingRoles', 'Other roles inherit rights from this role: %s. Give them another parent role first.', implode(', ', $heirs));

            return;
        }

        $this->denyUnlessMayManageRole((int) $roleId);
        $entity = $rolesRepository->find($roleId);
        if (!$entity instanceof Role || $entity->getName() === 'local_admins') {
            throw new Exception('This role cannot be deleted');
        }
        $this->modelManager->refresh($entity);
        $this->modelManager->remove($entity);
        // Performs all of the collected actions.
        $this->modelManager->flush();

        $this->View()->assign([
            'success' => true,
            'data' => $this->Request()->getParams(),
        ]);
    }

    /**
     * @see updateRoleAction()
     */
    private function updateRole(): void
    {
        $id = $this->Request()->getParam('id', null);
        $rolesRepository = $this->modelManager->getRepository(Role::class);
        $this->denyUnlessMaySave($id, 'usermanager');

        if (!empty($id)) {
            $this->denyUnlessMayManageRole((int) $id);
            /** @var Role $role */
            $role = $rolesRepository->find((int) $id);
            $this->modelManager->refresh($role);
        } else {
            $role = new Role();
        }
        $params = $this->Request()->getParams();

        if ($params['enabled'] === 'on' || $params['enabled'] === true || $params['enabled'] === 1) {
            $params['enabled'] = true;
        } else {
            $params['enabled'] = false;
        }

        if ($params['admin'] === 'on' || $params['admin'] === true || $params['admin'] === 1) {
            $params['admin'] = true;
        } else {
            $params['admin'] = false;
        }

        if ($params['admin'] && !$this->isAdministrator()) {
            throw new Enlight_Controller_Exception('Only administrators can grant all rights', 401);
        }

        $data = array_intersect_key($params, array_flip(self::ROLE_FIELDS));
        if (\array_key_exists('parentId', $data)) {
            $data['parentId'] = (int) $data['parentId'] ?: null;
            if ($data['parentId'] !== null && $data['parentId'] !== (int) $role->getParentId()) {
                $this->denyUnlessHasRightsOfRole($data['parentId']);
                $roles = $this->loadRoleRights();
                if (!$roles->exists($data['parentId']) || \in_array((int) $role->getId(), $roles->lineage($data['parentId']), true)) {
                    $this->View()->assign(['success' => false, 'message' => 'Invalid parent role']);

                    return;
                }
            }
        }
        $before = [$role->getName(), (int) $role->getEnabled(), (int) $role->getAdmin()];
        $role->fromArray($data);

        $this->modelManager->persist($role);
        $this->modelManager->flush();

        // Check if admin flag is set or unset
        if ($params['admin'] == true) {
            Shopware()->Db()->query('
                INSERT IGNORE INTO s_core_acl_roles (roleID,resourceID,privilegeID) VALUES (?,?,?)
                ', [$role->getId(), null, null]);
        } else {
            $query = $this->getUserRepository()->getAdminRuleDeleteQuery($role->getId());
            $query->execute();
        }

        if (!empty($id) && $before !== [$role->getName(), (int) $role->getEnabled(), (int) $role->getAdmin()]) {
            $this->get(BackendAccess::class)->endSessionsOfRole((int) $role->getId());
        }

        $this->View()->assign([
            'success' => true,
            'data' => $this->modelManager->toArray($role),
        ]);
    }

    /**
     * @see updateUserAction()
     */
    private function updateUser(): void
    {
        $id = $this->Request()->getParam('id');
        $isNewUser = false;
        $this->denyUnlessMaySave($id, 'usermanager');

        if (!empty($id)) {
            $user = $this->getUserRepository()->find((int) $id);
            if (!$user instanceof User) {
                $this->View()->assign(['success' => false, 'message' => sprintf('User with ID "%s" not found', $id)]);

                return;
            }
            $this->modelManager->refresh($user);
            $this->denyUnlessHasRightsOfRole((int) $user->getRoleId());
        } else {
            $user = new User();
            $isNewUser = true;
        }

        $params = $this->Request()->getParams();
        if (!empty($params['password'])) {
            $params['encoder'] = $this->manager->getDefaultPasswordEncoderName();
            $params['password'] = $this->manager->encodePassword($params['password'], $params['encoder']);
        } else {
            unset($params['password'], $params['encoder']);
        }

        $data = array_intersect_key($params, array_flip(self::USER_FIELDS));
        if (($data['apiKey'] ?? null) === SecretSetting::MASK) {
            unset($data['apiKey']);
        }
        if (isset($data['roleId'])) {
            $data['roleId'] = (int) $data['roleId'];
            $this->denyUnlessHasRightsOfRole($data['roleId']);
            if (!$this->loadRoleRights()->exists($data['roleId'])) {
                $this->View()->assign(['success' => false, 'message' => sprintf('Role with ID "%d" not found', $data['roleId'])]);

                return;
            }
        }

        $before = [$user->getUsername(), $user->getPassword(), (int) $user->getActive(), (int) $user->getRoleId()];
        $user->fromArray($data);

        $this->modelManager->persist($user);
        $this->modelManager->flush();

        if (!$isNewUser && $before !== [$user->getUsername(), $user->getPassword(), (int) $user->getActive(), (int) $user->getRoleId()]) {
            $this->get(BackendAccess::class)->endSessions([(int) $user->getId()]);
        }

        if ($isNewUser) {
            $sql = 'INSERT INTO `s_core_widget_views` (`widget_id`, `auth_id`) VALUES ((SELECT id FROM `s_core_widgets` WHERE `name` = :widgetName LIMIT 1), :userId);';
            Shopware()->Db()->executeQuery(
                $sql,
                [
                    'widgetName' => 'swag-shopware-news-widget',
                    'userId' => $user->getId(),
                ]
            );
        }

        $data = EntityAccess::removeSecretFields(User::class, $this->modelManager->toArray($user));
        $data['apiKey'] = SecretSetting::mask($user->getApiKey());

        $this->View()->assign([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * @see deleteUserAction()
     */
    private function deleteUser(): void
    {
        // Get posted user
        $userID = (int) $this->Request()->getParam('id');
        $getCurrentIdentity = $this->get('auth')->getIdentity();

        // Backend users shall not delete their current login
        if ($userID === (int) $getCurrentIdentity->id) {
            throw new Exception('You can not delete your current account');
        }

        $entity = $this->getUserRepository()->find($userID);
        if (!$entity instanceof User) {
            $this->View()->assign([
                'success' => false,
                'data' => $this->Request()->getParams(),
                'message' => sprintf('User with ID "%s" not found', $userID),
            ]);

            return;
        }

        $this->modelManager->refresh($entity);
        $this->denyUnlessHasRightsOfRole((int) $entity->getRoleId());

        $this->modelManager->remove($entity);

        // Performs all of the collected actions.
        $this->modelManager->flush();
        // nuevo5: personal settings (s_core_auth_config) end with the account, the ID may be assigned again
        $this->get(Connection::class)->executeStatement('DELETE FROM s_core_auth_config WHERE user_id = ?', [$userID]);

        $this->View()->assign([
            'success' => true,
            'data' => $this->Request()->getParams(),
        ]);
    }

    /**
     * @see updateRolePrivilegesAction()
     */
    private function updateRolePrivileges(): void
    {
        /** @var Enlight_Components_Snippet_Namespace $namespace */
        $namespace = $this->snippetManager->getNamespace('backend/user_manager');

        $id = $this->Request()->getParam('id');
        if (empty($id)) {
            $this->View()->assign([
                'success' => false,
                'data' => $this->Request()->getParams(),
                'message' => $namespace->get('no_role_passed', 'No valid role id passed'),
            ]);

            return;
        }

        // Check if role exist
        /** @var Role|null $role */
        $role = $this->modelManager->find(Role::class, $id);

        if ($role === null) {
            $this->View()->assign([
                'success' => false,
                'data' => $this->Request()->getParams(),
                'message' => $namespace->get('no_role_passed', 'No valid role id passed'),
            ]);

            return;
        }
        $this->denyUnlessMayManageRole((int) $role->getId());

        // Get new role rules
        $newRules = (array) $this->Request()->getParam('privileges', []);
        $this->denyUnlessMayGrant((int) $role->getId(), $newRules);

        // Iterate the new rules and create shopware models
        foreach ($newRules as $newRule) {
            $rule = new Rule();
            $rule->setRole($role);

            if (isset($newRule['resourceId'])) {
                $resource = $this->get('models')->find(Resource::class, $newRule['resourceId']);
                $rule->setResource($resource);
            }
            if (isset($newRule['privilegeId'])) {
                /** @var Privilege $privilege */
                $privilege = $this->get('models')->find(Privilege::class, $newRule['privilegeId']);
                $rule->setPrivilege($privilege);
            } else {
                $rule->setPrivilege(null);
            }
            $this->modelManager->persist($rule);
        }

        // Clear mapping table s_core_acl_roles
        $query = $this->getUserRepository()->getRuleDeleteByRoleIdQuery($role->getId());
        $query->execute();

        $this->modelManager->flush();

        $data = $this->modelManager->toArray($role);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Verifies if an action name must be password confirm protected
     */
    private function isPasswordConfirmProtectedAction(string $name): bool
    {
        return \in_array(ActionRules::normalizeName($name), $this->getPasswordConfirmProtectedActions(), true);
    }

    /**
     * Returns an array of actions which must be password confirmed.
     *
     * @return string[]
     */
    private function getPasswordConfirmProtectedActions(): array
    {
        return [
            'deleterole',
            'updaterole',
            'updateuser',
            'deleteuser',
            'deleteresource',
            'deleteprivilege',
            'updateroleprivileges',
            'unlockuser',
            'saveresource',
            'saveprivilege',
        ];
    }

    /**
     * Whether the current user has all rights.
     */
    private function isAdministrator(): bool
    {
        $auth = Shopware()->Plugins()->Backend()->Auth();
        if (!$auth->shouldAuth() || !$auth->shouldUseAcl()) {
            return true;
        }

        $identity = $this->get('auth')->getIdentity();

        return $identity !== null && $this->get('acl')->isAllowed($identity->role);
    }

    /**
     * Roles with all rights and their users can only be changed by administrators.
     *
     * @throws Enlight_Controller_Exception
     */
    private function denyUnlessMayManageRole(int $roleId): void
    {
        if (!$this->isAdministrator() && $this->loadRoleRights()->isAdministrator($roleId)) {
            throw new Enlight_Controller_Exception('Only administrators can change administrators', 401);
        }
    }

    /**
     * Users can only be managed, and roles only be assigned or inherited, by users who have all rights of the role.
     *
     * @throws Enlight_Controller_Exception
     */
    private function denyUnlessHasRightsOfRole(int $roleId): void
    {
        if (!$this->hasRightsOfRole($roleId)) {
            throw new Enlight_Controller_Exception('The role has rights the current user does not have', 401);
        }
    }

    private function hasRightsOfRole(int $roleId): bool
    {
        return $this->isAdministrator() || $this->loadRoleRights()->isCoveredBy(
            $roleId,
            fn (string $resource, ?string $privilege): bool => $this->_isAllowed($privilege, $resource)
        );
    }

    private function loadRoleRights(): RoleRights
    {
        return $this->get(BackendAccess::class)->roleRights();
    }

    /**
     * A user can only add rights to a role that the user has as well.
     *
     * @param array<array-key, mixed> $rules
     *
     * @throws Enlight_Controller_Exception
     */
    private function denyUnlessMayGrant(int $roleId, array $rules): void
    {
        if ($this->isAdministrator()) {
            return;
        }

        $connection = $this->get(Connection::class);
        $existing = [];
        foreach ($connection->fetchAllAssociative('SELECT resourceID, privilegeID FROM s_core_acl_roles WHERE roleID = :roleId', ['roleId' => $roleId]) as $row) {
            $existing[(int) $row['resourceID'] . '-' . (int) $row['privilegeID']] = true;
        }
        /** @var array<int, string> $resources */
        $resources = $connection->fetchAllKeyValue('SELECT id, name FROM s_core_acl_resources');
        /** @var array<int, string> $privileges */
        $privileges = $connection->fetchAllKeyValue('SELECT id, name FROM s_core_acl_privileges');

        foreach ($rules as $rule) {
            $resourceId = \is_array($rule) ? (int) ($rule['resourceId'] ?? 0) : 0;
            $privilegeId = \is_array($rule) ? (int) ($rule['privilegeId'] ?? 0) : 0;
            if (isset($existing[$resourceId . '-' . $privilegeId])) {
                continue;
            }
            if (!isset($resources[$resourceId])
                || ($privilegeId !== 0 && !isset($privileges[$privilegeId]))
                || !$this->_isAllowed($privilegeId === 0 ? null : $privileges[$privilegeId], $resources[$resourceId])
            ) {
                throw new Enlight_Controller_Exception('Rights can only be granted by users who have them', 401);
            }
        }
    }

    /**
     * Helper function to get access to the user repository.
     */
    private function getUserRepository(): Repository
    {
        if ($this->userRepository === null) {
            $this->userRepository = $this->modelManager->getRepository(User::class);
        }

        return $this->userRepository;
    }

    /**
     * Returns all resource ids for the passed role where a rule with privilege NULL exists.
     *
     * @return int[]
     */
    private function getResourceAdminRules(int $roleId): array
    {
        $resources = $this->getUserRepository()
            ->getResourcesWithAdminRuleQuery($roleId)
            ->getArrayResult();

        $data = [];
        foreach ($resources as $resource) {
            $data[$resource['resourceId']] = 1;
        }

        return $data;
    }

    /**
     * Internal helper function which converts a resource shopware model
     * to an tree panel node with checkboxes.
     *
     * @return array<string, mixed>
     */
    private function getResourceNode(?Resource $resource, ?Role $role, array $resourceAdmins): array
    {
        if (!$resource) {
            return [];
        }

        $resourceNode = [
            'id' => $resource->getId(),
            'helperId' => $resource->getId(),
            'resourceId' => $resource->getId(),
            'parentId' => null,
            'type' => 'resource',
            'name' => $resource->getName(),
            'checked' => false,
            'expanded' => false,
        ];

        if ($role) {
            if (\array_key_exists($resource->getId(), $resourceAdmins) || $role->getAdmin() === 1) {
                $resourceNode['checked'] = true;
                $resourceNode['expanded'] = true;
            }
        }

        if (\count($resource->getPrivileges()) > 0) {
            $children = [];
            foreach ($resource->getPrivileges() as $privilege) {
                $children[] = $this->getPrivilegeNode($resourceNode, $privilege, $role);
            }
            $resourceNode['data'] = $children;
            $resourceNode['leaf'] = false;
        } else {
            $resourceNode['leaf'] = true;
            $resourceNode['data'] = [];
        }

        return $resourceNode;
    }

    /**
     * Internal helper function which converts a privilege shopware model
     * to an tree panel node with checkboxes.
     *
     * @return array<string, mixed>
     */
    private function getPrivilegeNode(array &$resourceNode, ?Privilege $privilege, ?Role $role): array
    {
        if (!$privilege) {
            return [];
        }

        $privilegeNode = [
            'id' => $privilege->getResourceId() . '_' . $privilege->getId(),
            'helperId' => $privilege->getId(),
            'resourceId' => $privilege->getResourceId(),
            'type' => 'privilege',
            'name' => $privilege->getName(),
            'checked' => $resourceNode['checked'] ? true : false,
            'expanded' => false,
            'leaf' => true,
            'requirements' => [],
        ];

        if (\count($privilege->getRequirements()) > 0) {
            $requirements = [];
            foreach ($privilege->getRequirements() as $requirement) {
                $requirements[] = $requirement->getId();
            }
            $privilegeNode['requirements'] = $requirements;
        }

        if ($role) {
            if ($role->getPrivileges()->contains($privilege) || $role->getAdmin() === 1) {
                $privilegeNode['checked'] = true;
                $resourceNode['expanded'] = true;
            }
        }

        return $privilegeNode;
    }
}
