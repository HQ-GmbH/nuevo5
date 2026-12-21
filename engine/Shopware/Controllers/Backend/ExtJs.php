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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\Components\Acl\ActionRules;

abstract class Shopware_Controllers_Backend_ExtJs extends Enlight_Controller_Action
{
    /**
     * Array with all permissions to check in this controller
     *
     * @var array
     */
    protected $aclPermissions = [];

    /**
     * ACL resource of this controller; null: the resource has the name of the controller
     *
     * @var string|null
     */
    private $aclResourceName;

    /**
     * Enable script renderer and json request plugin
     * Do acl checks
     *
     * @return void
     */
    public function init()
    {
        $this->Front()->Plugins()->ScriptRenderer()->setRender();
        $this->Front()->Plugins()->JsonRequest()
            ->setParseInput()
            ->setParseParams(['group', 'sort', 'filter'])
            ->setPadding($this->Request()->targetField);

        // Call controller acl rules (user - defined)
        $this->initAcl();
    }

    /**
     * Enable json renderer for index / load action
     * Checks acl rules
     */
    public function preDispatch()
    {
        if (!\in_array($this->Request()->getActionName(), ['index', 'load', 'skeleton', 'extends'])) {
            $this->Front()->Plugins()->Json()->setRenderer();
        }
    }

    /**
     * Returns all acl permissions
     *
     * @return array
     */
    public function getAclRules()
    {
        return $this->aclPermissions;
    }

    /**
     * ACL resource of this controller, null if it has the name of the controller
     */
    public function getAclResourceName(): ?string
    {
        return $this->aclResourceName;
    }

    /**
     * Needs to be present for the script renderer
     */
    public function indexAction()
    {
        $identity = Shopware()->Container()->get('auth')->getIdentity();
        $this->View()->assign('user', $identity, true);

        if ($this->Request()->get('file') === 'bootstrap') {
            $this->View()->assign('tinymceLang', $this->getTinyMceLang($identity), true);
        }

        $this->enableBrowserCache();
    }

    /**
     * Needs to be present for the script renderer
     */
    public function loadAction()
    {
        $this->enableBrowserCache();
    }

    /**
     * This method must be overwritten by any module which wants to use ACL.
     *
     * Method to define acl dependencies in backend controllers
     * <code>
     * $this->setAclResourceName('name_of_your_resource'); // Default to controller base name
     * $this->addAclPermission('name_of_action_with_action_prefix','name_of_assigned_privilege','optionally error message');
     * // $this->addAclPermission('indexAction','read','Ops. You have no permission to view that...');
     * </code>
     *
     * @return void
     */
    protected function initAcl()
    {
    }

    /**
     * Add an acl permission rule to $this->aclPermissions array
     * Permissions will be checked automatically.
     *
     * @param string $action       Name of action with or without 'Action'-suffix
     * @param string $privilege    Name of privilege as you have set in s_core_acl_privileges
     * @param string $errorMessage Optionally error message to show if permission denied
     */
    protected function addAclPermission($action, $privilege, $errorMessage = '')
    {
        $this->aclPermissions[$this->aclActionName($action)] = [
            'privilege' => $privilege,
            'errorMessage' => $errorMessage,
        ];
    }

    /**
     * Sets the ACL resource of this controller. Actions without a rule need its privilege "read".
     */
    protected function setAclResourceName(string $resource): void
    {
        $this->aclResourceName = $resource;
    }

    /**
     * Assigns one privilege to several actions.
     *
     * @param list<string> $actions
     * @param string|null  $resource null: resource of this controller
     */
    protected function addAclPermissions(string $privilege, array $actions, ?string $resource = null): void
    {
        foreach ($actions as $action) {
            $this->aclPermissions[$this->aclActionName($action)] = [
                'privilege' => $privilege,
                'errorMessage' => '',
                'resource' => $resource,
            ];
        }
    }

    /**
     * One of the given rights is enough to call the actions.
     *
     * @param list<array{0: string, 1: string}> $rights  pairs of resource and privilege
     * @param list<string>                      $actions
     */
    protected function addAclPermissionAnyOf(array $rights, array $actions): void
    {
        foreach ($actions as $action) {
            $this->aclPermissions[$this->aclActionName($action)] = [
                'privilege' => null,
                'errorMessage' => '',
                'anyOf' => $rights,
            ];
        }
    }

    /**
     * Every signed-in backend user may call these actions.
     *
     * @param list<string> $actions
     */
    protected function allowForSignedInUsers(array $actions): void
    {
        foreach ($actions as $action) {
            $this->aclPermissions[$this->aclActionName($action)] = [
                'privilege' => null,
                'errorMessage' => '',
                'signedIn' => true,
            ];
        }
    }

    /**
     * Stops the action unless the user has the privilege.
     *
     * @throws Enlight_Controller_Exception
     */
    protected function denyUnlessAllowed(string $privilege, ?string $resource = null): void
    {
        $this->denyUnlessAnyAllowed([[$resource, $privilege]]);
    }

    /**
     * Stops the action unless the user has one of the rights. Nothing is checked if the action can be called without
     * signing in (setNoAuth).
     *
     * @param list<array{0: string|null, 1: string|null}> $rights pairs of resource and privilege (null: all privileges)
     *
     * @throws Enlight_Controller_Exception
     */
    protected function denyUnlessAnyAllowed(array $rights): void
    {
        if (!Shopware()->Plugins()->Backend()->Auth()->shouldAuth()) {
            return;
        }

        foreach ($rights as [$resource, $privilege]) {
            if ($this->_isAllowed($privilege, $resource)) {
                return;
            }
        }

        throw new Enlight_Controller_Exception('Permission denied', 401);
    }

    /**
     * Stops the action unless the rule of another action of this controller is met. Without such a rule nothing is
     * checked.
     *
     * @throws Enlight_Controller_Exception
     */
    protected function denyUnlessActionAllowed(string $action): void
    {
        $rule = ActionRules::find($this->getAclRules(), $action);
        $auth = Shopware()->Plugins()->Backend()->Auth();
        if ($rule !== null && $auth->shouldAuth() && !ActionRules::isGranted($rule, static fn (array $params): bool => $auth->isAllowed($params))) {
            throw new Enlight_Controller_Exception(($rule['errorMessage'] ?? '') ?: 'Permission denied', 401);
        }
    }

    /**
     * For actions that save a record: a new record needs "create", an existing one "update".
     *
     * @throws Enlight_Controller_Exception
     */
    protected function denyUnlessMaySave(mixed $id, ?string $resource = null): void
    {
        $this->denyUnlessAllowed(empty($id) ? 'create' : 'update', $resource);
    }

    /**
     * Helper method to do particular in code acl checks
     *
     * @param string|null                             $privilege Name of privilege
     * @param string|Zend_Acl_Role_Interface|null     $resource
     * @param string|Zend_Acl_Resource_Interface|null $role
     *
     * @return bool
     */
    protected function _isAllowed($privilege, $resource = null, $role = null)
    {
        return Shopware()->Plugins()->Backend()->Auth()->isAllowed([
            'privilege' => $privilege,
            'resource' => $resource,
            'role' => $role,
        ]);
    }

    /**
     * @param mixed|null $identity
     *
     * @return bool|string
     */
    protected function getTinyMceLang($identity)
    {
        if (!$identity || !$identity->locale) {
            return 'en';
        }

        $attemptedLanguage = substr($identity->locale->getLocale(), 0, 2);

        if (file_exists(Shopware()->DocPath() . 'engine/Library/TinyMce/langs/' . $attemptedLanguage . '.js')) {
            return $attemptedLanguage;
        }

        return 'en';
    }

    private function aclActionName(string $action): string
    {
        return str_ends_with($action, 'Action') ? substr($action, 0, -6) : $action;
    }

    private function enableBrowserCache(): void
    {
        if ($this->container->getParameter('shopware.template.forceCompile')) {
            return;
        }

        $this->Response()->headers->set('cache-control', 'max-age=2592000, public', true);
    }
}
