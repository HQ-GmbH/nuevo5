<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\SearchBundle\ProductSearchResult;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomFacet;

class Shopware_Controllers_Widgets_ProductStreamListing extends Enlight_Controller_Action {

    public function listingCountAction() {
        if ($this->Request()->getParam('sSearch')) {
            $productStreamId = $this->Request()->getParam('productStreamId');

            if (!$productStreamId) {
                throw new \InvalidArgumentException('Argument productStreamId missing');
            }
            $result = $this->fetchStreamListing($productStreamId);
            $this->setSearchResultResponse($result);

            return;
        }

        $result = $this->fetchCategoryListing();
        $this->setSearchResultResponse($result);
    }

    public function streamAction() {
        $streamId = $this->Request()->getParam('streamId');

        $this->setDefaultSorting();
        
        $term = $this->getSearchTerm();

        $this->View()->loadTemplate('frontend/listing/listing.tpl');

        $minLengthSearchTerm = $this->get('config')->get('minSearchLenght');
        if (strlen($term) < (int) $minLengthSearchTerm) {
            return;
        }

        if (!$streamId) {
            return;
        }
        $this->Request()->setParam("sSearch", "");
        $context = $this->container->get('shopware_storefront.context_service')->getShopContext();
        $criteria = $this->container->get('shopware_product_stream.criteria_factory')
                ->createCriteria($this->Request(), $context);
        $this->container->get('shopware_product_stream.repository')->prepareCriteria($criteria, $streamId);

        /** @var \Shopware\Bundle\StoreFrontBundle\Service\CustomFacetServiceInterface $facetService */
        $facetService = $this->get('shopware_storefront.custom_facet_service');
        $facets = $facetService->getAllCategoryFacets($context);

        /** @var CustomFacet[] $facets */
//        $facets = array_shift($facets);

        foreach ($facets as $facet) {
            $criteria->addFacet($facet->getFacet());
        }

        /** @var \Shopware\Components\ProductStream\FacetFilter $facetFilter */
        $facetFilter = $this->get('shopware_product_stream.facet_filter');
        $facetFilter->add($criteria);

        $products = $this->container->get('shopware_search.product_search')->search($criteria, $context);

        $facets = $facetFilter->filter($products->getFacets(), $criteria);

        $convertedProducts = $this->container->get('legacy_struct_converter')
                ->convertListProductStructList($products->getProducts());

        $service = Shopware()->Container()->get('shopware_storefront.custom_sorting_service');

        /** @var \Shopware\Components\QueryAliasMapper $mapper */
        $mapper = $this->get('query_alias_mapper');

        $sortingIds = $this->container->get('config')->get('searchSortings');
        $sortingIds = array_filter(explode('|', $sortingIds));
        $sortings = $service->getList($sortingIds, $context);

        $pageSizes = explode('|', $this->container->get('config')->get('numberArticlesToShow'));

        $countCtrlUrl = $this->Front()->Router()->assemble([
            'module' => 'widgets',
            'controller' => 'productstreamlisting',
            'sAction' => 'listingCount',
            'productStreamId' => $streamId
        ]);

        $this->View()->assign([
            'term' => $term,
            'criteria' => $criteria,
            'sArticles' => $convertedProducts,
            'sNumberArticles' => $products->getTotalCount(),
            'sTemplate' => "listing",
            'sBoxMode' => "table",
            'showListing' => "true",
            'sPerPage' => $criteria->getLimit(),
            'shortParameters' => $mapper->getQueryAliases(),
            'facets' => $facets,
            'ajaxCountUrlParam' => [],
            'pageSizes' => $pageSizes,
            'sPage' => $this->Request()->getParam('sPage', 1),
            'sSort' => $this->Request()->getParam('sSort', 7),
            'sortings' => $sortings,
            'pages' => ceil($products->getTotalCount() / $criteria->getLimit()),
            'productBoxLayout' => $this->container->get('config')->get('searchProductBoxLayout'),
            'countCtrlUrl' => $countCtrlUrl,
        ]);
    }

    private function fetchStreamListing($productStreamId) {
        /** @var ContextServiceInterface $contextService */
        $contextService = $this->get('shopware_storefront.context_service');
        $context = $contextService->getShopContext();

        /** @var \Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface $factory */
        $factory = $this->get('shopware_search.store_front_criteria_factory');
        $this->Request()->setParam("sSearch", "");
        $criteria = $factory->createSearchCriteria($this->Request(), $context);

        $streamRepository = $this->get('shopware_product_stream.repository');
        $streamRepository->prepareCriteria($criteria, $productStreamId);

        /** @var \Shopware\Bundle\StoreFrontBundle\Service\CustomFacetServiceInterface $facetService */
        $facetService = $this->get('shopware_storefront.custom_facet_service');
        $facets = $facetService->getAllCategoryFacets($context);

        /** @var CustomFacet[] $facets */
        $facets = array_shift($facets);
        foreach ($facets as $facet) {
            $criteria->addFacet($facet->getFacet());
        }

        /** @var \Shopware\Components\ProductStream\FacetFilter $facetFilter */
        $facetFilter = $this->get('shopware_product_stream.facet_filter');
        $facetFilter->add($criteria);

        if (!$this->Request()->get('loadFacets')) {
            $criteria->resetFacets();
        }

        /** @var ProductSearchInterface $search */
        $search = $this->get('shopware_search.product_search');

        if (!$this->Request()->getParam('loadProducts')) {
            $criteria->limit(1);
        }

        $result = $search->search($criteria, $context);

        if (!$this->Request()->get('loadFacets')) {
            return $result;
        }

        return new ProductSearchResult(
                $result->getProducts(), $result->getTotalCount(), $facetFilter->filter($result->getFacets(), $criteria), $criteria, $context
        );
    }

    private function setSearchResultResponse(ProductSearchResult $result) {
        $body = [
            'totalCount' => $result->getTotalCount(),
        ];

        if ($this->Request()->getParam('loadFacets')) {
            $body['facets'] = array_values($result->getFacets());
        }
        if ($this->Request()->getParam('loadProducts')) {
            $body['listing'] = $this->fetchListing($result);
            $body['pagination'] = $this->fetchPagination($result);
        }

        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        $this->Response()->setBody(json_encode($body));
        $this->Response()->setHeader('Content-type', 'application/json', true);
    }

    private function fetchListing(ProductSearchResult $result) {
        $categoryId = (int) $this->Request()->getParam('sCategory');

        if ($this->Request()->has('productBoxLayout')) {
            $boxLayout = $this->Request()->get('productBoxLayout');
        } else {
            $boxLayout = $this->get('config')->get('searchProductBoxLayout');
            if ($categoryId) {
                $boxLayout = Shopware()->Modules()->Categories()->getProductBoxLayout($categoryId);
            }
        }

        $products = $this->convertProductsResult($result, $categoryId);

        $this->View()->assign($this->Request()->getParams());

        $this->loadThemeConfig();

        $this->View()->assign([
            'sArticles' => $products,
            'pageIndex' => (int) $this->Request()->getParam('sPage'),
            'productBoxLayout' => $boxLayout,
            'sCategoryCurrent' => $categoryId,
            'sCategoryContent' => Shopware()->Modules()->Categories()->sGetCategoryContent($categoryId),
        ]);

        $this->get('events')->notify('Shopware_Controllers_Widgets_Listing_fetchListing_preFetch', [
            'result' => $result,
            'subject' => $this,
        ]);

        return $this->View()->fetch('frontend/listing/listing_ajax.tpl');
    }

    private function fetchPagination(ProductSearchResult $result) {
        $sPerPage = (int) $this->Request()->getParam('sPerPage');

        if ($sPerPage <= 0) {
            $sPerPage = 1;
        }

        $this->View()->assign([
            'sPage' => (int) $this->Request()->getParam('sPage'),
            'pages' => ceil($result->getTotalCount() / $sPerPage),
            'baseUrl' => $this->Request()->getBaseUrl() . $this->Request()->getPathInfo(),
            'pageSizes' => explode('|', $this->container->get('config')->get('numberArticlesToShow')),
            'shortParameters' => $this->container->get('query_alias_mapper')->getQueryAliases(),
            'limit' => $sPerPage,
        ]);

        $this->get('events')->notify('Shopware_Controllers_Widgets_Listing_fetchPagination_preFetch', [
            'result' => $result,
            'subject' => $this,
        ]);

        return $this->View()->fetch('frontend/listing/actions/action-pagination.tpl');
    }

    private function convertProductsResult(ProductSearchResult $result, $categoryId) {
        /** @var LegacyStructConverter $converter */
        $converter = $this->get('legacy_struct_converter');

        $products = $converter->convertListProductStructList($result->getProducts());

        if (empty($products)) {
            return $products;
        }

        return $this->get('shopware_storefront.listing_link_rewrite_service')->rewriteLinks(
                        $result->getCriteria(),
                        $products,
                        $result->getContext(),
                        $categoryId
        );
    }

    private function loadThemeConfig() {
        $inheritance = $this->container->get('theme_inheritance');

        /** @var \Shopware\Models\Shop\Shop $shop */
        $shop = $this->container->get('Shop');

        $config = $inheritance->buildConfig($shop->getTemplate(), $shop, false);

        $this->get('template')->addPluginsDir(
                $inheritance->getSmartyDirectories(
                        $shop->getTemplate()
                )
        );
        $this->View()->assign('theme', $config);
    }

    /**
     * @return ProductSearchResult
     */
    private function fetchCategoryListing() {
        /** @var ContextServiceInterface $contextService */
        $contextService = $this->get('shopware_storefront.context_service');
        $context = $contextService->getShopContext();

        /** @var \Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface $factory */
        $factory = $this->get('shopware_search.store_front_criteria_factory');
        $criteria = $factory->createListingCriteria($this->Request(), $context);

        $criteria->setGeneratePartialFacets(
                $this->container->get('config')->get('listingMode') === 'filter_ajax_reload'
        );

        if (!$this->Request()->get('loadFacets')) {
            $criteria->resetFacets();
        }

        /** @var ProductSearchInterface $search */
        $search = $this->get('shopware_search.product_search');

        if (!$this->Request()->getParam('loadProducts')) {
            $criteria->limit(1);
        }

        return $search->search($criteria, $context);
    }

    /**
     * @return string
     */
    private function getSearchTerm() {
        $term = $this->Request()->getParam('sSearch', '');

        /** @var SearchTermPreProcessorInterface $processor */
        $processor = $this->get('shopware_search.search_term_pre_processor');

        return $processor->process($term);
    }
    
    private function setDefaultSorting()
    {
        if ($this->Request()->has('sSort')) {
            return;
        }

        $sortings = $this->container->get('config')->get('searchSortings');
        $sortings = array_filter(explode('|', $sortings));
        $this->Request()->setParam('sSort', array_shift($sortings));
    }

}
