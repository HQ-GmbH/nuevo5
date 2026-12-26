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

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Model\FieldNames;
use Shopware\Models\Article\Detail;
use Shopware\Models\Article\Repository as ProductRepository;
use Shopware\Models\Premium\Premium;
use Shopware\Models\Shop\Shop;

class Shopware_Controllers_Backend_Premium extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @var ProductRepository
     */
    protected $articleDetailRepository;

    public function initAcl()
    {
        $this->addAclPermission('getPremiumArticles', 'read', "You're not allowed to see the articles.");
        $this->addAclPermission('createPremiumArticle', 'create', "You're not allowed to create an article.");
        $this->addAclPermission('editPremiumArticle', 'update', "You're not allowed to update the article.");
        $this->addAclPermission('deletePremiumArticle', 'delete', "You're not allowed to delete the article.");
        $this->addAclPermissions('read', ['validateArticle']);
        // The risk management offers the shops as well.
        $this->addAclPermissionAnyOf([['premium', 'read'], ['riskmanagement', 'read']], ['getSubShops']);
    }

    /**
     * Disable template engine for all actions
     */
    public function preDispatch()
    {
        if (!\in_array($this->Request()->getActionName(), ['index', 'load', 'validateArticle'])) {
            $this->Front()->Plugins()->Json()->setRenderer(true);
        }
    }

    public function getSubShopsAction()
    {
        // load shop repository
        $repository = $this->get('models')->getRepository(Shop::class);

        $builder = $repository->createQueryBuilder('shops');
        $builder->select([
            'shops.id as id',
            'shopLocale.id as locale',
            'category.id as categoryId',
            'shops.name as name',
        ]);
        $builder->join('shops.category', 'category');
        $builder->leftJoin('shops.locale', 'shopLocale');
        $query = $builder->getQuery();

        // select all shops as array
        $data = $query->getArrayResult();

        // return the data and total count
        $this->View()->assign(['success' => true, 'data' => $data]);
    }

    /**
     * Function to get all premium-products and it's name and subshop-name
     * Also used to enable the search of products
     */
    public function getPremiumArticlesAction()
    {
        $repository = $this->get('models')->getRepository(Premium::class);

        $start = $this->Request()->get('start');
        $limit = $this->Request()->get('limit');

        // order data
        $order = (array) $this->Request()->getParam('sort', []);

        // If a search-filter is set
        if ($this->Request()->get('filter')) {
            // Get the value itself
            $filter = $this->Request()->get('filter');
            $filter = $filter[\count($filter) - 1];
            $filterValue = $filter['value'];

            $query = $repository->getBackendPremiumListQuery($start, $limit, $order, $filterValue);
            $totalResult = $this->get('models')->getQueryCount($query);
        } else {
            $query = $repository->getBackendPremiumListQuery($start, $limit, $order);
            $totalResult = $this->get('models')->getQueryCount($query);
        }

        try {
            $data = $query->getArrayResult();

            $this->View()->assign(['success' => true, 'data' => $data, 'total' => $totalResult]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * Function to create a premium-product
     *
     * @throws Exception
     */
    public function createPremiumArticleAction()
    {
        if (!$this->Request()->isPost()) {
            echo Zend_Json::encode(['success' => false, 'errorMsg' => 'Empty Post Request']);

            return;
        }

        $params = FieldNames::canonical(Premium::class, $this->Request()->getParams());
        $params['startPrice'] = str_replace(',', '.', $params['startPrice']);
        $premiumModel = new Shopware\Models\Premium\Premium();

        try {
            if (empty($params['orderNumberExport'])) {
                $params['orderNumberExport'] = $params['orderNumber'];
            }
            if (empty($params['orderNumber'])) {
                throw new Exception('No ordernumber was entered.');
            }
            // Fills the model by using the array $params
            $premiumModel->fromArray($params);

            // find the shop-model by using the subShopId
            /** @var Shop $shop */
            $shop = $this->get('models')->find(Shop::class, $params['shopId']);
            $premiumModel->setShop($shop);

            $productVariant = $this->getArticleDetailRepository()->findOneBy(['number' => $params['orderNumber']]);
            if (!$productVariant instanceof Detail) {
                $this->View()->assign(['success' => false, 'errorMsg' => $this->reason('unknown')]);

                return;
            }
            $premiumModel->setArticleDetail($productVariant);

            // If the product is already set as a premium-product
            if ($this->isTaken((string) $params['orderNumber'], (int) $params['shopId'])) {
                $this->View()->assign(['success' => false, 'errorMsg' => $this->reason('taken')]);

                return;
            }

            // saves the model
            $this->get('models')->persist($premiumModel);
            $this->get('models')->flush();

            $data = $this->get('models')->toArray($premiumModel);

            $this->View()->assign(['success' => true, 'data' => $data]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * Function to update a premium-product
     */
    public function editPremiumArticleAction()
    {
        $errorMsg = null;
        if (!$this->Request()->isPost()) {
            echo Zend_Json::encode(['success' => false, 'errorMsg' => 'Empty Post Request']);

            return;
        }

        $params = FieldNames::canonical(Premium::class, $this->Request()->getParams());
        $premiumModel = $this->get('models')->find(Premium::class, (int) ($params['id'] ?? 0));

        try {
            if (!$premiumModel instanceof Premium) {
                $this->View()->assign(['success' => false, 'errorMsg' => 'The premium-product does not exist.']);

                return;
            }
            // nuevo5: duplicates from earlier stay editable as long as article and shop do not change
            $number = (string) ($params['orderNumber'] ?? $premiumModel->getOrderNumber());
            $shopId = (int) ($params['shopId'] ?? $premiumModel->getShopId());
            if (($number !== (string) $premiumModel->getOrderNumber() || $shopId !== (int) $premiumModel->getShopId())
                && $this->isTaken($number, $shopId, (int) $premiumModel->getId())
            ) {
                $this->View()->assign(['success' => false, 'errorMsg' => $this->reason('taken')]);

                return;
            }
            if ($number !== (string) $premiumModel->getOrderNumber()
                && !$this->getArticleDetailRepository()->findOneBy(['number' => $number]) instanceof Detail
            ) {
                $this->View()->assign(['success' => false, 'errorMsg' => $this->reason('unknown')]);

                return;
            }

            if (empty($params['orderNumberExport'])) {
                $params['orderNumberExport'] = $number;
            }
            // Replace a comma with a dot
            $params['startPrice'] = str_replace(',', '.', $params['startPrice']);

            $premiumModel->fromArray($params);

            $this->get('models')->persist($premiumModel);
            $this->get('models')->flush();

            $this->View()->assign(['success' => true, 'data' => $params]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * Function to delete a single or multiple premium-product(s)
     */
    public function deletePremiumArticleAction()
    {
        try {
            if (!$this->Request()->isPost()) {
                $this->View()->assign(['success' => false, 'errorMsg' => 'Empty Post Request']);

                return;
            }
            $repository = $this->get('models')->getRepository(Premium::class);

            $params = $this->Request()->getParams();
            unset($params['module'], $params['controller'], $params['action'], $params['_dc']);

            if (!empty($params[0])) {
                $data = [];
                foreach ($params as $values) {
                    $model = \is_array($values) ? $repository->find((int) ($values['id'] ?? 0)) : null;
                    // Already deleted, e.g. in another window
                    if (!$model instanceof Premium) {
                        continue;
                    }
                    $this->get('models')->remove($model);
                    $this->get('models')->flush();
                    $data[] = $this->get('models')->toArray($model);
                }
            } else {
                $model = $repository->find((int) $this->Request()->get('id'));
                if (!$model instanceof Premium) {
                    $this->View()->assign(['success' => false, 'errorMsg' => 'The premium-product does not exist.']);

                    return;
                }

                $this->get('models')->remove($model);
                $this->get('models')->flush();
                $data = $this->get('models')->toArray($model);
            }
            $this->View()->assign(['success' => true, 'data' => $data]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * Function to check if an product exists or is already added as a premium-product
     */
    public function validateArticleAction()
    {
        Shopware()->Front()->Plugins()->ViewRenderer()->setNoRender();
        $value = trim($this->Request()->get('value'));

        // Is there a value in the textfield?
        if ($value == null) {
            return;
        }

        // If the product exists
        $repository = $this->get('models')->getRepository(Detail::class);
        $result = $repository->findOneBy(['number' => $value]);

        if ($result === null) {
            return;
        }

        // If the product is already set as a premium-product
        $repository = $this->get('models')->getRepository(Premium::class);
        $result = $repository->findOneBy(['orderNumber' => $value]);

        if ($result instanceof Premium) {
            return;
        }

        echo true;
    }

    private function reason(string $reason): string
    {
        $namespace = $this->get('snippets')->getNamespace('backend/premium/main');

        return $reason === 'taken'
            ? (string) $namespace->get('error/taken', 'The product already is a premium-product.')
            : (string) $namespace->get('error/unknown', 'There is no product with this order number.');
    }

    private function isTaken(string $number, int $shopId, int $id = 0): bool
    {
        return $this->get(Connection::class)->fetchOne(
            'SELECT 1 FROM s_addon_premiums WHERE ordernumber = ? AND subshopID = ? AND id <> ? LIMIT 1',
            [$number, $shopId, $id]
        ) !== false;
    }

    /**
     * Helper function to get access to the articleDetail repository.
     *
     * @return ProductRepository
     */
    private function getArticleDetailRepository()
    {
        if ($this->articleDetailRepository === null) {
            $this->articleDetailRepository = $this->get('models')->getRepository(Detail::class);
        }

        return $this->articleDetailRepository;
    }
}
