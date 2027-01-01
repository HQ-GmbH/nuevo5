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

use Doctrine\Common\Collections\ArrayCollection;
use Nuevo5\AdminApi\ProductExport\ExportDetails;
use Nuevo5\AdminApi\ProductExport\ExportEngine;
use Nuevo5\AdminApi\Sql\SqlTrial;
use Nuevo5\Components\Model\FieldNames;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Supplier;
use Shopware\Models\Category\Category;
use Shopware\Models\ProductFeed\ProductFeed;
use Shopware\Models\Shop\Shop;

/**
 * Shopware Backend Controller for the Voucher Module
 *
 * Backend Controller for the product feed backend module.
 * Displays all feeds in an Ext.grid.Panel and allows to delete,
 * add and edit feeds. On the detail page the feeds data are displayed and can be edited
 */
class Shopware_Controllers_Backend_ProductFeed extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @var \Shopware\Models\Article\Repository
     */
    protected $articleRepository;

    /**
     * @var \Shopware\Models\Shop\Repository
     */
    protected $shopRepository;

    /**
     * Returns a JSON string to the view containing all Product Feeds
     */
    public function getFeedsAction()
    {
        try {
            $repository = $this->get('models')->getRepository(ProductFeed::class);
            $dataQuery = $repository->getListQuery(
                $this->Request()->getParam('sort', []),
                $this->Request()->getParam('start'),
                $this->Request()->getParam('limit')
            );

            $totalCount = $this->get('models')->getQueryCount($dataQuery);
            $feeds = $dataQuery->getArrayResult();

            $this->View()->assign(['success' => true, 'data' => $feeds, 'totalCount' => $totalCount]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage(), 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * Returns a JSON string to the view containing the detail information of an Product Feed
     */
    public function getDetailFeedAction()
    {
        $feedId = (int) $this->Request()->feedId;
        $feed = $this->getFeed($feedId);
        $this->View()->assign(['success' => true, 'data' => $feed]);
    }

    /**
     * Returns a JSON string to the view containing the supplier information of an Product Feed
     */
    public function getSuppliersAction()
    {
        $filter = $this->Request()->filter;
        $usedIds = $this->Request()->usedIds;

        $offset = $this->Request()->getParam('start');
        $limit = $this->Request()->getParam('limit', 20);

        $dataQuery = $this->getArticleRepository()
                          ->getSuppliersWithExcludedIdsQuery($usedIds, $filter, $offset, $limit);
        $total = $this->get('models')->getQueryCount($dataQuery);

        $data = $dataQuery->getArrayResult();

        // Return the data and total count
        $this->View()->assign(['success' => true, 'data' => $data, 'total' => $total]);
    }

    /**
     * returns a JSON string to the view containing the shops information of an Product Feed we can't use the base
     * store because we need all shops and children
     */
    public function getShopsAction()
    {
        $shopQuery = $this->getShopRepository()->getBaseListQuery();
        $data = $shopQuery->getArrayResult();

        // Return the data and total count
        $this->View()->assign(['success' => true, 'data' => $data, 'total' => \count($data)]);
    }

    /**
     * Returns a JSON string to the view containing the article information of an Product Feed
     */
    public function getArticlesAction()
    {
        $filter = $this->Request()->filter;
        $usedIds = $this->Request()->usedIds;

        $offset = $this->Request()->getParam('start');
        $limit = $this->Request()->getParam('limit', 20);

        $dataQuery = $this->getArticleRepository()
                          ->getArticlesWithExcludedIdsQuery($usedIds, $filter, $offset, $limit);
        $total = $this->get('models')->getQueryCount($dataQuery);
        $data = $dataQuery->getArrayResult();

        // Return the data and total count
        $this->View()->assign(['success' => true, 'data' => $data, 'total' => $total]);
    }

    /**
     * Creates or updates a new Product Feed
     *
     * @throws RuntimeException
     */
    public function saveFeedAction()
    {
        $params = FieldNames::canonical(ProductFeed::class, $this->Request()->getParams());

        $feedId = $params['id'];
        $this->denyUnlessMaySave($feedId);
        // Same rule as in the form: the file is created in a public directory
        if (preg_match('/\.(php|phtml|phar|htaccess)/i', basename((string) ($params['fileName'] ?? ''))) === 1) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->get('snippets')->getNamespace('backend/product_feed/view/feed')->get('invalid_filename', 'Invalid file name'),
            ]);

            return;
        }
        if (!empty($feedId)) {
            // Edit Product Feed
            $productFeed = $this->get('models')->getRepository(ProductFeed::class)->find($feedId);
            if (!$productFeed instanceof ProductFeed) {
                $this->View()->assign(['success' => false, 'message' => 'Product feed not found']);

                return;
            }
        } else {
            $productFeed = null;
        }

        // Without the right the filter stays as it is
        if (!$this->_isAllowed('sqli', 'productfeed')) {
            unset($params['ownFilter']);
        }
        $problem = $this->ownFilterProblem($params, $productFeed);
        if ($problem !== null) {
            $this->View()->assign(['success' => false, 'message' => $problem]);

            return;
        }

        if ($productFeed !== null) {
            // Clear all previous associations
            $productFeed->getCategories()->clear();
            $productFeed->getSuppliers()->clear();
            $productFeed->getArticles()->clear();
        } else {
            // New Product Feed
            $productFeed = new ProductFeed();
            // To set this value initial
            $productFeed->setLastExport('now');
        }

        if (empty($params['shopId'])) {
            $params['shopId'] = null;
        }
        if (empty($params['categoryId'])) {
            $params['categoryId'] = null;
        }
        if (empty($params['customerGroupId'])) {
            $params['customerGroupId'] = null;
        }
        if (empty($params['languageId'])) {
            $params['languageId'] = null;
        }

        // The hash is part of the name of the exported file
        if (isset($params['hash']) && preg_match('/^\w+$/D', (string) $params['hash']) !== 1) {
            unset($params['hash']);
        }

        // Save data of the category tree
        $params['categories'] = $this->prepareAssociationDataForSaving('categories', Category::class, $params);

        // Save data of the supplier filter
        $params['suppliers'] = $this->prepareAssociationDataForSaving('suppliers', Supplier::class, $params);

        // Save data of the article filter
        $params['articles'] = $this->prepareAssociationDataForSaving('articles', Article::class, $params);

        // The file in the cache carries the name the feed had until now
        $oldFileName = empty($feedId) ? null : $productFeed->getHash() . '_' . $productFeed->getFileName();
        $productFeed = $this->setDirty($productFeed, $params);
        $params['fileName'] = basename($params['fileName']);
        $productFeed->fromArray($params);

        // Just for future use
        $productFeed->setExpiry(new DateTime());
        $productFeed->setLastChange(new DateTime());

        // Clear feed cache
        $cacheDir = $this->container->getParameter('shopware.product_export.cache_dir');
        if (!\is_string($cacheDir)) {
            throw new RuntimeException('Parameter shopware.product_export.cache_dir has to be an string');
        }

        if (!is_dir($cacheDir)) {
            if (@mkdir($cacheDir, 0777, true) === false) {
                throw new RuntimeException(sprintf("Unable to create the %s directory (%s)\n", 'Productexport', $cacheDir));
            }
        } elseif (!is_writable($cacheDir)) {
            throw new RuntimeException(sprintf("Unable to write in the %s directory (%s)\n", 'Productexport', $cacheDir));
        }

        $fileName = $productFeed->getHash() . '_' . $productFeed->getFileName();
        foreach (array_unique(array_filter([$oldFileName, $fileName])) as $name) {
            $filePath = $cacheDir . basename($name);
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
        $productFeed->setCacheRefreshed('2000-01-01');

        try {
            $this->get('models')->persist($productFeed);
            $this->get('models')->flush();

            $data = $this->getFeed($productFeed->getId());
            $this->View()->assign(['success' => true, 'data' => $data]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Deletes a Feed from the database
     */
    public function deleteFeedAction()
    {
        try {
            /** @var ProductFeed|null $model */
            $model = $this->get('models')->getRepository(ProductFeed::class)->find($this->Request()->id);
            if ($model !== null) {
                $this->get('models')->remove($model);
            }
            $this->get('models')->flush();
            $this->View()->assign(['success' => true, 'data' => $this->Request()->getParams()]);
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage(), 'errorMsg' => $e->getMessage()]);
        }
    }

    /**
     * helper method to prepare the association request data to save it directly
     * into the model via fromArray
     *
     * @param string       $paramString
     * @param class-string $modelName
     * @param array        $params
     *
     * @return ArrayCollection
     */
    public function prepareAssociationDataForSaving($paramString, $modelName, $params)
    {
        $collection = new ArrayCollection();
        if (!empty($params[$paramString])) {
            foreach ($params[$paramString] as $param) {
                $model = $this->get('models')->find($modelName, $param['id']);
                $collection->add($model);
            }
        }

        return $collection;
    }

    /**
     * Registers the different acl permission for the different controller actions.
     */
    protected function initAcl()
    {
        /*
         * Permission to list all feeds
         */
        $this->addAclPermission('getFeedsAction', 'read', 'Insufficient Permissions');

        /*
         * Permission to show detail information of a feed
         */
        $this->addAclPermission('getDetailFeedAction', 'read', 'Insufficient Permissions');

        /*
         * Permission to delete the feed
         */
        $this->addAclPermission('deleteFeedAction', 'delete', 'Insufficient Permissions');
        $this->addAclPermissions('read', ['getSuppliers', 'getShops', 'getArticles']);
        $this->addAclPermissionAnyOf([['productfeed', 'create'], ['productfeed', 'update']], ['saveFeed']);
    }

    /**
     * nuevo5: tries an own filter that is new or gets into use, as the new backend does: a faulty one stops the export.
     *
     * @param array<string, mixed> $params
     *
     * @return string|null message
     */
    private function ownFilterProblem(array $params, ?ProductFeed $feed): ?string
    {
        $stored = $feed !== null ? (string) $feed->getOwnFilter() : '';
        $filter = (string) ($params['ownFilter'] ?? $stored);
        $isActivated = !empty($params['active']) && ($feed === null || !$feed->getActive());
        if (trim($filter) === '' || ($filter === $stored && !$isActivated)) {
            return null;
        }
        $details = $this->get(ExportDetails::class);
        $row = $feed !== null ? $details->row((int) $feed->getId()) : ExportEngine::defaults();
        foreach (ExportDetails::FIELDS as [$column, $property]) {
            if (\is_scalar($params[$property] ?? null)) {
                $row[$column] = $params[$property];
            }
        }
        // The values of the form with the types the table has
        foreach ($details->fields($row) as $field => $value) {
            if (isset(ExportDetails::FIELDS[$field])) {
                $row[ExportDetails::FIELDS[$field][0]] = ExportDetails::toDatabase($field, $value);
            }
        }
        $problem = $this->get(ExportEngine::class)->tryFilter(['own_filter' => $filter] + $row)['problem'];
        // A shop, currency or customer group that is gone is no fault of the filter
        if ($problem === null || $problem['code'] === 'settings') {
            return null;
        }
        $message = $this->get('snippets')->getNamespace('backend/product_feed/view/feed')->get('invalid_own_filter', 'The own filter does not work. Nothing has been saved.');
        $mayUseSql = $this->_isAllowed('sqli', 'productfeed');

        return $message . ($mayUseSql ? ' (' . SqlTrial::describe($problem) . ')' : '');
    }

    /**
     * Helper function to get access to the shop repository.
     *
     * @return \Shopware\Models\Shop\Repository
     */
    private function getShopRepository()
    {
        if ($this->shopRepository === null) {
            $this->shopRepository = $this->get('models')->getRepository(Shop::class);
        }

        return $this->shopRepository;
    }

    /**
     * Helper function to get access to the article repository.
     *
     * @return \Shopware\Models\Article\Repository
     */
    private function getArticleRepository()
    {
        if ($this->articleRepository === null) {
            $this->articleRepository = $this->get('models')->getRepository(Article::class);
        }

        return $this->articleRepository;
    }

    /**
     * Returns an array with feed data for the passed feed id.
     *
     * @param int $id
     */
    private function getFeed($id)
    {
        $repository = $this->get('models')->getRepository(ProductFeed::class);
        $dataQuery = $repository->getDetailQuery($id);
        $feed = $dataQuery->getArrayResult();

        return $feed[0];
    }

    /**
     * Determines if a feed needs to be marked as dirty
     * New feeds, feeds whose header, body or footer have been
     * changed are marked as dirty
     *
     * @param ProductFeed $productFeed
     * @param array       $params
     *
     * @return ProductFeed
     */
    private function setDirty($productFeed, $params)
    {
        if ($productFeed->isDirty()) {
            return $productFeed;
        }

        if (!$productFeed->getId()) {
            $productFeed->setDirty(true);
        } elseif (isset($params['header']) && $params['header'] != $productFeed->getHeader()) {
            $productFeed->setDirty(true);
        } elseif (isset($params['body']) && $params['body'] != $productFeed->getBody()) {
            $productFeed->setDirty(true);
        } elseif (isset($params['footer']) && $params['footer'] != $productFeed->getFooter()) {
            $productFeed->setDirty(true);
        }

        return $productFeed;
    }
}
