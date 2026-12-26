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

use Nuevo5\AdminApi\Controller\ManufacturerController;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Model\FieldNames;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Repository;
use Shopware\Models\Article\Supplier;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class Shopware_Controllers_Backend_Supplier extends Shopware_Controllers_Backend_ExtJs
{
    private ?Repository $repository = null;

    /**
     * Deletes a Supplier from the database
     * Feeds the view with an json encoded array containing
     * - success : boolean Set to true if everything went well otherwise it is set to false
     * - data    : int  Id of the deleted supplier
     *
     * @return void
     */
    public function deleteSupplierAction()
    {
        if (!$this->Request()->isPost()) {
            $this->View()->assign(['success' => false]);

            return;
        }

        $id = (int) $this->Request()->get('id');
        $identity = $this->get('auth')->getIdentity();
        // nuevo5: with the rules of the new backend: not while articles use it, and with its translations
        try {
            $this->get(ManufacturerController::class)->delete(
                new SymfonyRequest(['force' => '1'], [], ['id' => (string) $id]),
                new AdminApiContext($identity instanceof stdClass ? $identity : null, null, $this->get('acl'))
            );
        } catch (ProblemException $exception) {
            $namespace = $this->get('snippets')->getNamespace('backend/supplier/controller/main');
            $this->View()->assign([
                'success' => false,
                'message' => ($exception->toArray()['code'] ?? null) === 'in_use'
                    ? $namespace->get('delete_forbidden', 'Suppliers with assigned articles can not be deleted.')
                    : $namespace->get('delete_unknown', 'This supplier does not exist any more.'),
            ]);

            return;
        }

        $this->View()->assign(['success' => true, 'data' => $id]);
    }

    /**
     * Returns a JSON string containing all Suppliers
     * Json Structure
     * - success : boolean Set to true if everything went well otherwise it is set to false;
     *             Will return false if no suppliers are found
     * - data : array of suppliers containing the following keys
     *          - name : String
     *          - id : Int
     *          - link : String
     *          - articleCounter : Int
     *          - description : String
     *
     * @return void
     */
    public function getSuppliersAction()
    {
        $request = $this->Request();
        // if id is provided return a single form instead of a collection
        if ($id = $request->getParam('id')) {
            $this->getSingleSupplier($id);

            return;
        }

        $filter = $request->getParam('filter', []);
        $sort = $request->getParam('sort', [['property' => 'name']]);
        $limit = $request->getParam('limit', 20);
        $offset = $request->getParam('start', 0);

        $query = trim($request->getParam('query', ''));
        if ($query !== '') {
            $filter[] = [
                'property' => 'name',
                'value' => $query,
            ];
        }

        $query = $this->getRepository()->getSupplierListQuery($filter, $sort, $limit, $offset);
        $total = $this->get('models')->getQueryCount($query);

        $suppliers = $query->getArrayResult();
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);

        foreach ($suppliers as &$supplier) {
            $supplier['description'] = strip_tags($supplier['description']);
            $supplier['image'] = $mediaService->getUrl($supplier['image']);
        }
        unset($supplier);

        $this->View()->assign([
            'success' => true,
            'data' => $suppliers,
            'total' => $total,
        ]);
    }

    /**
     * This method is called if a new supplier should be written to the database.
     * It works as a wrapper around the saveSupplier method to use ACL
     * ACL configuration is done in initAcl()
     *
     * @return void
     */
    public function createSupplierAction()
    {
        $this->saveSuppliers();
    }

    /**
     * This method is called if a supplier should be updated.
     * It works as a wrapper around the saveSupplier method to use ACL
     * ACL configuration is done in initAcl()
     *
     * @return void
     */
    public function updateSupplierAction()
    {
        $this->saveSuppliers();
    }

    /**
     * Creates a new supplier
     * on the passed values
     *
     * Json Structure
     * - success : boolean Set to true if everything went well otherwise it is set to false
     * - data : Data for the new saved supplier containing
     *          - name : String
     *          - id : Int
     *          - link : String
     *          - articleCounter : Int
     *          - description : String
     * [-errorMsg] : String containing the error message
     *
     * @return void
     */
    public function saveSuppliers()
    {
        if (!$this->Request()->isPost()) {
            $this->View()->assign(['success' => false]);

            return;
        }
        $id = (int) $this->Request()->get('id');
        $this->denyUnlessMaySave($id);
        if ($id > 0) {
            $supplierModel = $this->get('models')->find(Supplier::class, $id);
            if (!$supplierModel instanceof Supplier) {
                $this->View()->assign(['success' => false, 'errorMsg' => 'Supplier not found']);

                return;
            }
        } else {
            $supplierModel = new Supplier();
        }

        $params = FieldNames::canonical(Supplier::class, $this->Request()->getParams());

        // The link is the target of a link in the shop. A link saved before is not checked.
        $link = $params['link'] ?? null;
        if (\is_string($link) && $link !== $supplierModel->getLink() && !self::isWebLink($link)) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'The link must be a page of the shop or start with http:// or https://']);

            return;
        }

        // set data to model and overwrite the image field
        $supplierModel->fromArray($params);
        $supplierModel->setChanged();

        $mediaData = $this->Request()->get('media-manager-selection');
        if (!empty($mediaData)) {
            $supplierModel->setImage($this->Request()->get('media-manager-selection'));
        }

        // strip full qualified url
        $mediaService = $this->get(MediaServiceInterface::class);
        $supplierModel->setImage($mediaService->normalize($supplierModel->getImage()));

        // backend checks
        $name = $supplierModel->getName();
        if (empty($name)) {
            $this->View()->assign([
                'success' => false,
                'errorMsg' => 'No supplier name given',
            ]);

            return;
        }

        $manager = $this->get('models');
        $manager->persist($supplierModel);
        $manager->flush();
        $params['id'] = $supplierModel->getId();
        $this->View()->assign(['success' => true, 'data' => $params]);
    }

    /**
     * @deprecated in 5.6, will removed in 5.7 without any replacement
     *
     * Returns all known Suppliers from the database. there are ordered by there name
     *
     * @return array
     */
    public function getAllSupplier()
    {
        trigger_error(sprintf('%s:%s is deprecated since Shopware 5.6 and will be removed with 5.7. Will be removed without replacement.', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort', [['property' => 'name']]);
        $limit = $this->Request()->getParam('limit', 20);
        $offset = $this->Request()->getParam('start', 0);

        $query = $this->getRepository()->getSupplierListQuery($filter, $sort, $limit, $offset);
        $count = $this->get('models')->getQueryCount($query);

        return [
            'result' => $query->getArrayResult(),
            'total' => $count,
        ];
    }

    /**
     * Gets a single supplier
     *
     * @param int $id
     *
     * @return void
     */
    protected function getSingleSupplier($id)
    {
        $mediaService = Shopware()->Container()->get(MediaServiceInterface::class);
        $data = $this->getRepository()->getSupplierQuery($id)->getArrayResult();
        if (empty($data)) {
            $this->View()->assign(['success' => false, 'message' => 'Supplier not found']);

            return;
        }
        $data[0]['image'] = $data[0]['image'] ? $mediaService->getUrl($data[0]['image']) : null;

        $this->View()->assign(['success' => true, 'data' => $data, 'total' => 1]);
    }

    /**
     * Method to define acl dependencies in backend controllers
     * <code>
     * $this->addAclPermission("name_of_action_with_action_prefix","name_of_assigned_privilege","optionally error message");
     * </code>
     */
    protected function initAcl()
    {
        $namespace = Shopware()->Snippets()->getNamespace('backend/supplier');

        $this->addAclPermission('getSuppliersAction', 'read', $namespace->get('no_list_rights', 'Read access denied.'));
        $this->addAclPermission('deleteSupplierAction', 'delete', $namespace->get('no_list_rights', 'Delete access denied.'));
        $this->addAclPermission('updateSupplierAction', 'update', $namespace->get('no_update_rights', 'Update access denied.'));
        $this->addAclPermission('createSupplierAction', 'create', $namespace->get('no_create_rights', 'Create access denied.'));
    }

    /**
     * Address of a page of the shop, also without scheme such as "www.example.com", or a web address
     */
    private static function isWebLink(string $link): bool
    {
        // Browsers skip control characters and spaces in front of the scheme
        $link = (string) preg_replace('/[\x00-\x20]+/', '', $link);
        // An entity in front of the path is no part of an address
        if (preg_match('~^[^/?]*&~', $link) === 1) {
            return false;
        }

        return preg_match('~^[^/?#]*:~', $link) !== 1 || preg_match('~^(?:https?://|[a-z0-9.-]+\.[a-z0-9-]+:\d+(?:/|$))~i', $link) === 1;
    }

    /**
     * Internal helper function to get access to the form repository.
     */
    private function getRepository(): Repository
    {
        if ($this->repository === null) {
            $this->repository = $this->get('models')->getRepository(Article::class);
        }

        return $this->repository;
    }
}
