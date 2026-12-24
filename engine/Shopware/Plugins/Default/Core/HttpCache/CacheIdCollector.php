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

namespace ShopwarePlugins\HttpCache;

use Enlight_Controller_Action as Controller;
use Enlight_Controller_Request_Request as Request;
use Enlight_View_Default as View;
use Nuevo5\Components\Emotion\EmotionAutofill;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ArticleComponentHandler;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ArticleSliderComponentHandler;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class CacheIdCollector
{
    /**
     * Returns an array of affected cache ids for this $controller
     *
     * @return array
     */
    public function getCacheIdsFromController(Controller $controller, ShopContextInterface $context)
    {
        $request = $controller->Request();
        $view = $controller->View();
        $controllerName = $this->getControllerRoute($request);

        switch ($controllerName) {
            case 'frontend/blog':
                return $this->getBlogCacheIds($request, $view);

            case 'widgets/listing':
                return [...$this->getProductStreamCacheIds($request, 'stream'), ...$this->getAjaxListingCacheIds($request, $view)];

            case 'frontend/index':
                return $this->getHomePageCacheIds($context);

            case 'widgets/recommendation':
                return $this->getRecommendationCacheIds($view);

            case 'frontend/detail':
                return $this->getDetailCacheIds($request, $view);

            case 'widgets/emotion':
                return [
                    ...$this->getProductStreamCacheIds($request, 'productStreamArticleSlider'),
                    ...$this->getEmotionCacheIds($view),
                    // nuevo5: product sliders that load their articles on their own, of a category or a product stream
                    ...$this->getSliderCategoryCacheIds($request),
                    ...$this->getProductCacheIds($view->getAssign('articles')),
                ];

            case 'frontend/campaign':
                return $this->getLandingPageCacheIds($view);

            case 'frontend/listing':
                return $this->getListingCacheIds($request, $view);

            case 'frontend/custom':
                return $this->getStaticSiteCacheIds($request);

            case 'frontend/forms':
                return $this->getFormsCacheIds($request);

            default:
                return [];
        }
    }

    /**
     * Articles of a product stream that a page loads on their own
     *
     * @return list<string>
     */
    private function getProductStreamCacheIds(Request $request, string $action): array
    {
        $streamId = (int) $request->getParam('streamId');

        return $streamId > 0 && strcasecmp((string) $request->getActionName(), $action) === 0 ? ['ps' . $streamId] : [];
    }

    /**
     * @return list<string>
     */
    private function getSliderCategoryCacheIds(Request $request): array
    {
        $categoryId = (int) $request->getParam('category');

        return $categoryId > 0 && strcasecmp((string) $request->getActionName(), 'emotionArticleSlider') === 0 ? ['c' . $categoryId] : [];
    }

    /**
     * The landing page and those for other devices that appear at its address: the page contains their names, texts for
     * search engines and devices, their elements are loaded on their own
     *
     * @return list<string>
     */
    private function getLandingPageCacheIds(View $view): array
    {
        $landingPage = $view->getAssign('landingPage');
        $emotions = \is_array($landingPage) && \is_array($landingPage['emotions'] ?? null) ? $landingPage['emotions'] : [];

        return array_map(static fn (int $id): string => 'e' . $id, array_values(array_filter(array_map(intval(...), array_column($emotions, 'id')))));
    }

    private function getControllerRoute(Request $request)
    {
        return implode('/', [
            strtolower($request->getModuleName()),
            strtolower($request->getControllerName()),
        ]);
    }

    /**
     * @return array
     */
    private function getBlogCacheIds(Request $request, View $view)
    {
        $cacheIds = [];

        $cacheIds[] = 'c' . (int) $request->getParam('sCategory');

        $blogPost = $view->getAssign('sArticle');
        foreach ($blogPost['assignedArticles'] as $article) {
            $cacheIds[] = 'a' . $article['id'];
        }

        return $cacheIds;
    }

    private function getAjaxListingCacheIds(Request $request, View $view)
    {
        $cacheIds = [];

        $categoryId = (int) $request->getParam('sCategory');
        $cacheIds[] = 'c' . $categoryId;

        foreach ($view->getAssign('sArticles') as $article) {
            $cacheIds[] = 'a' . $article['articleID'];
        }

        foreach ($view->getAssign('sCharts') as $article) {
            $cacheIds[] = 'a' . $article['articleID'];
        }

        return $cacheIds;
    }

    /**
     * @return list<string>
     */
    private function getProductCacheIds(mixed $products): array
    {
        return \is_array($products) ? array_map(static fn ($id): string => 'a' . (int) $id, array_values(array_column($products, 'articleID'))) : [];
    }

    /**
     * @return array
     */
    private function getHomePageCacheIds(ShopContextInterface $context)
    {
        $categoryId = (int) $context->getShop()->getCategory()->getId();

        return ['c' . $categoryId];
    }

    /**
     * @return array
     */
    private function getRecommendationCacheIds(View $view)
    {
        // nuevo5: the controller assigns the sliders "also viewed" and "also bought" with these names
        return [
            ...$this->getProductCacheIds($view->getAssign('viewedArticles')),
            ...$this->getProductCacheIds($view->getAssign('boughtArticles')),
        ];
    }

    /**
     * @return array
     */
    private function getDetailCacheIds(Request $request, View $view)
    {
        // nuevo5: categories of the blog articles assigned to the product
        $blogCategoryIds = $view->getAssign('nuevo5BlogCategoryIds');
        $product = $view->getAssign('sArticle');
        $product = \is_array($product) ? $product : [];

        return [
            'a' . $request->getParam('sArticle', 0),
            // nuevo5: the page shows the prices of accessories and similar articles
            ...$this->getProductCacheIds($product['sRelatedArticles'] ?? null),
            ...$this->getProductCacheIds($product['sSimilarArticles'] ?? null),
            ...array_map(static fn ($id): string => 'c' . (int) $id, \is_array($blogCategoryIds) ? $blogCategoryIds : []),
        ];
    }

    /**
     * @return array
     */
    private function getEmotionCacheIds(View $view)
    {
        $cacheIds = [];

        /** @var \Shopware\Bundle\EmotionBundle\Struct\Emotion $emotion */
        foreach ($view->getAssign('sEmotions') ?: [] as $emotion) {
            $cacheIds[] = 'e' . $emotion['id'];
            $cacheIds = [...$cacheIds, ...$this->getAutofillCacheIds($emotion)];

            foreach ($emotion['elements'] as $element) {
                if ($element['component']['type'] === ArticleComponentHandler::COMPONENT_NAME) {
                    /** @var \Shopware\Bundle\StoreFrontBundle\Struct\ListProduct $product */
                    $product = $element['data']['product'];
                    if (!$product) {
                        continue;
                    }
                    $cacheIds[] = 'a' . $product->getId();
                } elseif ($element['component']['type'] === ArticleSliderComponentHandler::COMPONENT_NAME) {
                    /** @var \Shopware\Bundle\StoreFrontBundle\Struct\ListProduct[] $products */
                    $products = $element['data']['products'];
                    foreach ($products as $product) {
                        $cacheIds[] = 'a' . $product->getId();
                    }
                }
            }
        }

        return $cacheIds;
    }

    /**
     * Streams and categories whose articles fill the free areas of a shopping world
     *
     * @return list<string>
     */
    private function getAutofillCacheIds(mixed $emotion): array
    {
        $autofill = \is_array($emotion) ? $emotion['attributes'][EmotionAutofill::ATTRIBUTE] ?? null : null;
        if (!\is_array($autofill)) {
            return [];
        }

        return [
            ...array_map(static fn (int $id): string => 'ps' . $id, array_values($autofill['streamIds'])),
            ...array_map(static fn (int $id): string => 'c' . $id, array_values($autofill['categoryIds'])),
        ];
    }

    /**
     * @return array
     */
    private function getListingCacheIds(Request $request, View $view)
    {
        $cacheIds = [];

        $categoryId = (int) $request->getParam('sCategory');
        $cacheIds[] = 'c' . $categoryId;

        // Pages with shopping worlds only have no articles of their own
        foreach ($view->getAssign('sArticles') ?: [] as $article) {
            $cacheIds[] = 'a' . $article['articleID'];
        }

        return $cacheIds;
    }

    /**
     * @return array
     */
    private function getStaticSiteCacheIds(Request $request)
    {
        $staticSiteId = $request->getParam('sCustom');

        return ['s' . (int) $staticSiteId];
    }

    private function getFormsCacheIds(Request $request): array
    {
        $formsId = $request->getParam('sFid');
        $formsId = $formsId ?: $request->getParam('id');

        return ['f' . (int) $formsId];
    }
}
