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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\ContentTypeBundle\Controller\Api;

use Nuevo5\Components\Acl\ActionRules;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\PrivilegeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Controllers_Api_Rest;

class ContentType extends Shopware_Controllers_Api_Rest
{
    /**
     * Privileges of the content type by action, those of the module in the backend
     */
    private const PRIVILEGES = ['index' => 'read', 'get' => 'read', 'post' => 'create', 'put' => 'edit', 'delete' => 'delete'];

    /**
     * @var RepositoryInterface
     */
    protected $repository;

    private ?Type $type;

    public function __construct(RepositoryInterface $repository, ModelManager $manager, ShopRegistrationServiceInterface $shopRegistrationService, ?Type $type = null)
    {
        $this->repository = $repository;
        $this->type = $type;

        $shopRepository = $manager->getRepository(Shop::class);
        $shopRegistrationService->registerShop($shopRepository->getDefault());
    }

    /**
     * @throws PrivilegeException
     */
    public function preDispatch(): void
    {
        parent::preDispatch();

        $privilege = self::PRIVILEGES[strtolower((string) $this->Request()->getActionName())] ?? null;
        if ($privilege !== null) {
            $this->checkPrivilege($privilege);
        }
    }

    public function indexAction(
        int $start = 0,
        int $limit = 0,
        array $sort = [],
        array $filter = [],
        bool $resolve = false,
        bool $loadTranslations = false
    ): void {
        $criteria = new Criteria();
        $criteria->offset = $start;
        $criteria->limit = $limit;
        $criteria->sort = $sort;
        $criteria->filter = $filter;
        $criteria->loadAssociations = $resolve;
        $criteria->loadTranslations = $loadTranslations;

        $result = $this->repository->findAll($criteria);

        $this->View()->assign('data', $result->items);
        $this->View()->assign('total', $result->total);
        $this->View()->assign('success', true);
    }

    public function getAction(int $id, bool $resolve = false, bool $loadTranslations = false): void
    {
        $filter = [['property' => 'id', 'value' => $id]];

        $criteria = new Criteria();
        $criteria->filter = $filter;
        $criteria->loadAssociations = $resolve;
        $criteria->loadTranslations = $loadTranslations;

        $result = current($this->repository->findAll($criteria)->items);

        if (!$result) {
            throw new NotFoundException(sprintf('Entity by id %d not found', $id));
        }

        $this->View()->assign('data', $result);
        $this->View()->assign('success', true);
    }

    public function postAction(): void
    {
        $params = $this->Request()->getPost();
        $result = [];
        $result['id'] = $this->repository->save($params);
        $result['location'] = $this->apiBaseUrl . $this->Request()->getControllerName() . '/' . $result['id'];

        $this->View()->assign($result);
        $this->Response()->setHeader('Location', $result['location']);
    }

    public function putAction(int $id): void
    {
        $params = $this->Request()->getPost();
        $result = [];
        $result['id'] = $this->repository->save($params, $id);
        $result['location'] = $this->apiBaseUrl . $this->Request()->getControllerName() . '/' . $result['id'];

        $this->View()->assign($result);
        $this->Response()->setHeader('Location', $result['location']);
    }

    public function deleteAction(int $id): void
    {
        $this->repository->delete($id);

        $this->View()->assign(['success' => true]);
    }

    /**
     * As for the other resources of the REST API: without a role or without a resource in the ACL nothing is checked.
     *
     * @throws PrivilegeException
     */
    private function checkPrivilege(string $privilege): void
    {
        $role = $this->container->initialized('auth') ? ($this->container->get('auth')->getIdentity()->role ?? null) : null;
        $acl = $this->container->get('acl');
        $resource = $this->type !== null ? strtolower($this->type->getControllerName()) : ActionRules::normalizeName($this->Request()->getControllerName());
        if ($role === null || !$acl->has($resource) || $acl->isAllowed($role, $resource, $privilege)) {
            return;
        }

        throw new PrivilegeException(sprintf('Role "%s" is not allowed to "%s" on resource "%s"', $role->getRoleId(), $privilege, $resource));
    }
}
