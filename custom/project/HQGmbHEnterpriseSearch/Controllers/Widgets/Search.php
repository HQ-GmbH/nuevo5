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
// TODO Standardrelevanzfelder

namespace HQGmbHEnterpriseSearch\Controllers\Widgets;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\SearchBundle\ProductSearchResult;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Currency;

class Product implements \JsonSerializable {

    public $highlighted;
    public $categories;
    public $calcPriceFormatted;
    public $calcPseudoPriceFormatted;
    public $discountPercentFormatted;
    public $cover;
    public $id;
    public $shortDescription;
    public $title;
    public $attr;
    public $purchaseUnit;
    public $unitName;
    public $link;
    public $ordernumber;

    public function jsonSerialize(): array {
        $result = get_object_vars($this);
        $result['title'] = $this->validate($result['title']);
        $result['highlighted'] = $this->validate($result['highlighted']);
        $result['shortDescription'] = $this->validate($result['shortDescription']);
        return $result;
    }

    private function validate($str) {
        if (!mb_detect_encoding($str, 'UTF-8', true)) {
            $str = mb_convert_encoding((string) $str, 'UTF-8', 'ISO-8859-1');
        }
        return $str;
    }

}

/**
 * Description of Search
 *
 * @author christopher
 */
class Search extends \Enlight_Controller_Action {

    /**
     *
     * @var SettingProviderInterface
     */
    private $settingProvider;

    public function searchAction() {
        $this->Front()->Plugins()->Json()->setRenderer();
        $this->View()->setTemplate();

        $this->settingProvider = $this->container->get('h_q_gmb_h_enterprise_search.setting_provider');
        $checkElasticsearchComponent = $this->container->get('h_q_gmb_h_enterprise_search.check_elasticsearch');

        $db = $this->container->get('db');

        if (!$checkElasticsearchComponent->check()) {
            return;
        }
        /** @var SearchTermPreProcessorInterface $processor */
        $processor = $this->get('shopware_search.search_term_pre_processor');
        $term = $processor->process($this->Request()->getParam('sSearch'));

        if (!$term || strlen($term) < Shopware()->Config()->get('MinSearchLenght')) {
            return;
        }
        $this->setDefaultSorting();

        /** @var ShopContextInterface $context */
        $context = $this->get('shopware_storefront.context_service')->getShopContext();

        $criteria = $this->get('shopware_search.store_front_criteria_factory')
                ->createAjaxSearchCriteria($this->Request(), $context);

        $result = $this->search($term, $criteria, $context);
        $additionalCategory = [];

        // ProductSearch
        $article = $this->convertProducts($result, $term, $db, $additionalCategory);
        // ElasticSearch
        $articleelastic['content'] = $this->restructureSearchElastic($result, 'content', $term);
        $articleelastic['emotion'] = $this->restructureSearchElastic($result, 'emotion', $term);
        $articleelastic['blog'] = $this->restructureSearchElastic($result, 'blog', $term);
        $articleelastic['categories'] = $this->restructureSearchElastic($result, 'category', $term);
        $articleelastic['manufacturers'] = $this->restructureSearchElastic($result, 'supplier', $term);

        // Settings
        $curformat = '';
        $curformat = $this->getCurrency();
        $setting = $this->settingProvider->getSetting();
        $settingarr = [
            'displayContent' => $setting->getDisplayContent(),
            'displayEmotions' => $setting->getDisplayEmotions(),
            'displayBlogs' => $setting->getDisplayBlogs(),
            'displayCategories' => $setting->getDisplayCategories(),
            'displaySupplier' => $setting->getDisplaySupplier(),
            'displayArticleprices' => $setting->getDisplayArticleprices(),
            'displayFilter' => $setting->getDisplayFilter(),
            'displaySuggest' => $setting->getDisplaySuggest(),
            'displayUnit' => $setting->getDisplayUnit(),
            'categoryMaxItems' => $setting->getCategoryMaxItems(),
            'manufacturerMaxItems' => $setting->getManufacturerMaxItems(),
            'currencyFormat' => $curformat
        ];

        //Edit facets
        $filter = $result->getFacets();
        $newlabel = "";
        $additionalmanufacturer = [];
        if ($filter) {
            foreach ($filter as $filterattr) {
                if ($filterattr->getFacetName() == "manufacturer") {
                    $i = 0;
                    foreach ($filterattr->getValues() as $manufactureattr) {
                        $newlabel = preg_replace('/\(\d*\)/', '', $manufactureattr->getLabel());
                        $trimnewlabel = trim($newlabel);
                        $url = $this->Front()->Router()->assemble([
                            'controller' => 'listing',
                            'sAction' => 'manufacturer',
                            'sSupplier' => $manufactureattr->getId(),
                            'title' => $trimnewlabel
                        ]);
                        if ($trimnewlabel) {
                            $highlightTerm = $this->createSearchHighlightedTerm($manufactureattr, $term, $trimnewlabel);
                        }

                        /** @var Manufacturer|null $manufacturer */
                        $manufacturer = $this->get('shopware_storefront.manufacturer_service')->get(
                                $manufactureattr->getId(),
                                $this->get('shopware_storefront.context_service')->getShopContext()
                        );
                        $coverstr = $manufacturer->getCoverFile();
                        // coverstr is already the Url
//                        $cover = Shopware()->Container()->get('shopware_media.media_service')->getUrl($coverstr);

                        $additionalmanufacturer[$i]['id'] = $manufactureattr->getId();
                        $additionalmanufacturer[$i]['highlighted'] = $highlightTerm;
                        $additionalmanufacturer[$i]['title'] = $trimnewlabel;
                        $additionalmanufacturer[$i]['link'] = $url;
                        if ($coverstr) {
                            $additionalmanufacturer[$i]['cover'] = $coverstr;
                        }
                        $i++;
                    }
                }
            }
        }
        //Display Results
        $this->View()->assign('searchResultFacets', $result->getFacets());

        $this->View()->assign('blogSuggestion', $articleelastic['blog']);
        $this->View()->assign('contentSuggestion', $articleelastic['content']);
        $this->View()->assign('categorySuggestion', $articleelastic['categories']);
        $this->View()->assign('manufacturerSuggestion', $articleelastic['manufacturers']);
        $this->View()->assign('filterManufacturer', $additionalmanufacturer);
        $this->View()->assign('productCategory', $additionalCategory);
        $this->View()->assign('emotionSuggestion', $articleelastic['emotion']);
        $this->View()->assign('elasticConfig', $settingarr);
        $this->View()->assign('totalCount', $result->getTotalCount());
        $this->View()->assign('products', $article['products']);
        $this->View()->assign('term', $term);
    }

    private function convertProducts(ProductSearchResult $result, $term, $db, &$additionalCategory) {
        $articles['products'] = [];
        $links = [];
        foreach ($result->getProducts() as $product) {
            $links[$product->getId()] = [
                'controller' => 'detail',
                'sArticle' => $product->getId(),
                'title' => $product->getName()
            ];
            $articles['products'][] = $this->restructureSearchProduct($product, $term, $db, $additionalCategory);
        }
        //generate ProduktLinks in Bulk               
        $resolvedLinks = $this->Front()->Router()->generateList($links);
        foreach ($articles['products'] as $article) {
            if (isset($resolvedLinks[$article->id]))
                $article->link = $resolvedLinks[$article->id];
        }
        return $articles;
    }

    private function search($term, Criteria $criteria, ShopContextInterface $context) {
        $result = null;

        // If the search for product numbers is active, do that first
        if ((int) Shopware()->Container()->get('config')->get('activateNumberSearch') === 1) {
            // Check if search-term is a valid product-number
            /** @var null|ListProduct $directHit */
            $directHit = Shopware()->Container()->get('shopware_storefront.list_product_service')
                    ->get($term, $context);

            if ($directHit) {
                /** @var ProductSearchResult $result */
                $result = new ProductSearchResult([$directHit], 1, [], $criteria, $context);
            }
        }

        // If number search is inactive or didn't find anything, do a regular search
        if (!$result || $result->getTotalCount() === 0) {
            $result = Shopware()->Container()->get('shopware_search.product_search')->search($criteria, $context);
        }

        /** @var SearchTermLoggerInterface $searchTermLogger */
        $searchTermLogger = $this->container->get('h_q_gmb_h_enterprise_search.search_term_logger');
        $searchTermLogger->logResult(
                $criteria, $result, $context->getShop()
        );
        return $result;
    }

    private function setDefaultSorting() {
        if ($this->Request()->has('sSort')) {
            return;
        }

        $sortings = Shopware()->Container()->get('config')->get('searchSortings');
        $sortings = array_filter(explode('|', $sortings));
        $this->Request()->setParam('sSort', array_shift($sortings));
    }

    private function restructureSearchProduct(ListProduct $article, $term, $db, &$additionalCategory) {


        $calcPrice = $article->getPrices()[0]->getCalculatedPrice();
        $calcPriceFormatted = $this->getCurrency($calcPrice); //je 6
        $calcPseudoPrice = $article->getPrices()[0]->getCalculatedPseudoPrice();
        $calcPseudoPriceFormatted = $this->getCurrency($calcPseudoPrice); //je 6

        $discountPercentFormatted = '';
        if ($calcPseudoPrice > 0) {

            $discountPercent = (1 - ($calcPrice / $calcPseudoPrice)) * -100;
            $discountPercentFormatted = \Nuevo5\Math\Rounding::numberFormat((float) $discountPercent, 2, ',', '.') . ' %';
        }

        $cats = $article->getCategories();
        $cover = $article->getCover();
        $priceRule = $article->getCheapestPriceRule();

        $purchaseUnit = $priceRule->getUnit()->getPurchaseUnit();
        $unitName = $priceRule->getUnit()->getName();

        $cat_short = [];
        $i = 0;
        foreach ($cats as $cat) {
            $categoryId = $cat->getId();
            $categoryName = $cat->getName();

            $hasChildren = $this->container->get(Connection::class)->fetchOne(
                'SELECT 1 FROM `s_categories` WHERE `parent` = :parentId LIMIT 1',
                ['parentId' => $categoryId]
            );
            if ($hasChildren === false) {
                // Multiarray Search - do not save same category more than once
                if (array_search($categoryId, array_column($additionalCategory, 'id')) === FALSE) {
                    end($additionalCategory);
                    $lastIndex = key($additionalCategory);
                    reset($additionalCategory);

                    if (is_null($lastIndex) === false) { //Mindestens 1 item
                        $lastIndex = $lastIndex + 1;
                    } else {
                        $lastIndex = 0;
                    }
                    if ($categoryName) {
                        $highlightTerm = $this->createSearchHighlightedTerm($cat, $term, $categoryName);
                    }
                    $url = $this->Front()->Router()->assemble([
                        'controller' => 'cat',
                        'sCategory' => $categoryId,
                        'title' => $categoryName
                    ]);

                    $additionalCategory[$lastIndex]['id'] = $categoryId;
                    $additionalCategory[$lastIndex]['highlighted'] = $highlightTerm;
                    $additionalCategory[$lastIndex]['title'] = $categoryName;
                    $additionalCategory[$lastIndex]['link'] = $url;
                }
            }
            $cat_short[$i]['id'] = $categoryId;
            $cat_short[$i]['name'] = $categoryName;
            $i++;
        }
        $product = new Product();
        $product->highlighted = $this->createSearchHighlightedTerm($article, $term);
        $product->categories = $cat_short;
        $product->calcPriceFormatted = $calcPriceFormatted;
        $product->calcPseudoPriceFormatted = $calcPseudoPriceFormatted;
        $product->discountPercentFormatted = $discountPercentFormatted;
        $product->purchaseUnit = $purchaseUnit;
        $product->unitName = $unitName;

        if ($cover) {
            $thumbnails = $cover->getThumbnails();
            foreach ($thumbnails as $thumbnail) {
                $product->cover = $thumbnail->getSource();
                if ($product->cover) {
                    break;
                }
            }
        }
        if (!$product->cover) {
            $product->cover = $cover ? $cover->getFile() : "";
        }
        $product->id = $article->getId();

        $product->shortDescription = $article->getShortDescription();
        $product->title = $article->getName();
        $product->ordernumber = $article->getNumber();

        $attributes = $article->getAttributes();
        $product->attr = $attributes;

        return $product;
    }

    private function restructureSearchElastic($result, $prop = "", $term = "") {
        if (!$result->hasAttribute('swag_elastic_search')) {
            return [];
        }
        $attributes = $result->getAttribute('swag_elastic_search')->get($prop);
        $prop_content = [];
        $i = 0;
        foreach ($attributes as $attr) {
            if ($term) {
                $prop_content[$i]['highlighted'] = $this->createSearchHighlightedTerm($attr, $term);
            }
            $prop_content[$i]['link'] = $this->createSearchLink($attr, $prop);
            $prop_content[$i]['title'] = $attr->getName();
            $prop_content[$i]['id'] = $attr->getId();
            $this->addAdditionalAttributes($attr, $prop, $i, $prop_content);
            $i++;
        }
        return $prop_content;
    }

    private function createSearchLink($attr, $attribute) {
        switch ($attribute) {
            case 'blog':
                return $this->Front()->Router()->assemble([
                            'controller' => 'blog',
                            'sAction' => 'detail',
                            'sCategory' => $attr->getCategoryId(),
                            'blogArticle' => $attr->getId(),
                            'title' => $attr->getName()
                ]);
            case 'content':
                return $this->Front()->Router()->assemble([
                            'controller' => 'custom',
                            'sCustom' => $attr->getId(),
                            'title' => $attr->getName()
                ]);

            case 'emotion':
                return $this->Front()->Router()->assemble([
                            'controller' => 'campaign',
                            'emotionId' => $attr->getId(),
                            'title' => $attr->getName()
                ]);
            case 'category':
                if ($attr->getBlog() == false) {
                    return $this->Front()->Router()->assemble([
                                'controller' => 'cat',
                                'sCategory' => $attr->getId(),
                                'title' => $attr->getName()
                    ]);
                }
                //Blogkategorien
                else {
                    return $this->Front()->Router()->assemble([
                                'controller' => 'blog',
                                'sCategory' => $attr->getId(),
                                'title' => $attr->getName()
                    ]);
                }
            case 'supplier':
                return $this->Front()->Router()->assemble([
                            'controller' => 'listing',
                            'sAction' => 'manufacturer',
                            'sSupplier' => $attr->getId(),
                            'title' => $attr->getName()
                ]);
        }
        return "";
    }

    private function createSearchHighlightedTerm($attr, $term, $name = "") {
        if ($name) {
            $attrname = $name;
        } else {
            $attrname = $attr->getName();
        }
        $attrname = (string) $attrname;
        $term = (string) $term;
        $pos = $term === '' ? false : mb_stripos($attrname, $term);
        if ($pos === false) {
            return htmlspecialchars($attrname, ENT_QUOTES, 'UTF-8');
        }
        // Escape every part before wrapping the match, so names and search terms never inject markup.
        $len = mb_strlen($term);

        return htmlspecialchars(mb_substr($attrname, 0, $pos), ENT_QUOTES, 'UTF-8')
            . '<b>' . htmlspecialchars(mb_substr($attrname, $pos, $len), ENT_QUOTES, 'UTF-8') . '</b>'
            . htmlspecialchars(mb_substr($attrname, $pos + $len), ENT_QUOTES, 'UTF-8');
    }

    private function addAdditionalAttributes($attr, $prop, $i, &$prop_content) {
        if ($prop == 'supplier') {
            $coverstr = $attr->getImg();
            $cover = Shopware()->Container()->get('shopware_media.media_service')->getUrl($coverstr);
            if ($cover) {
                $prop_content[$i]['cover'] = $cover;
            }
        }
    }

    private function getCurrency($number = 0) {
        $currency = Shopware()->Container()->get('currency');
//        \Timer::tick(get_class($currency));
//        $calcPriceFormatted = (float) str_replace(',', '.', $number);
        $calcPriceFormatted = $currency->toCurrency($number);
//        $calcPriceFormatted = mb_convert_encoding($calcPriceFormatted, 'HTML-ENTITIES', 'UTF-8');

        return $calcPriceFormatted;
    }

}
