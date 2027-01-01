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
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\Components\Emotion\EmotionAutofill;
use Nuevo5\Components\ResultLimit;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\Emotion;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\SearchBundle\ProductSearchResult;
use Shopware\Bundle\SearchBundle\Sorting\PopularitySorting;
use Shopware\Bundle\SearchBundle\Sorting\PriceSorting;
use Shopware\Bundle\SearchBundle\Sorting\ReleaseDateSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactory;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContext;
use Shopware\Components\Compatibility\LegacyStructConverter;
use Shopware\Components\Emotion\DeviceConfiguration;
use Shopware\Components\ProductStream\Repository;

class Shopware_Controllers_Widgets_Emotion extends Enlight_Controller_Action
{
    private const MAX_SLIDER_PRODUCTS = 1000;

    /**
     * The getEmotions function selects all emotions for the passed category id
     * and sets the result into the view variable "sEmotions".
     */
    public function indexAction()
    {
        /** @var ShopContext $shopContext */
        $shopContext = $this->container->get(ContextServiceInterface::class)->getShopContext();
        $emotionService = $this->container->get(EmotionServiceInterface::class);

        $emotionIds = [(int) $this->Request()->getParam('emotionId')];

        $emotions = $emotionService->getList($emotionIds, $shopContext);

        if (!\count($emotions)) {
            return;
        }

        /** @var Emotion $emotion */
        $emotion = reset($emotions);

        $isVisible = $this->container->get(EmotionAutofill::class)->isVisible($emotion, $this->Request()->getParam('secret'));
        if ($emotion->isPreview() || !$isVisible) {
            $this->forbidStorage();
        }
        if (!$isVisible) {
            return;
        }

        $emotions = array_map([$this, 'getLegacyEmotion'], $emotions);

        if ($emotion->getTemplate()) {
            $this->View()->loadTemplate('widgets/emotion/' . $emotion->getTemplate()->getFile());
        }

        $this->View()->assign('categoryId', (int) $this->Request()->getParam('categoryId'));
        $this->View()->assign('Controller', (string) $this->Request()->getParam('controllerName'));
        $this->View()->assign('sEmotions', $emotions, true);
    }

    /**
     * Further articles of a shopping world whose free areas are filled automatically (button "load more articles").
     * Renders the template of the shopping world with these articles only.
     */
    public function autofillAction(): void
    {
        $request = $this->Request();
        $page = $request->getParam('page');
        $emotion = \is_scalar($page) && preg_match('/^[1-9]\d{0,2}$/D', (string) $page) === 1
            ? $this->container->get(EmotionAutofill::class)->page(
                (int) $request->getParam('emotionId'),
                (int) $page,
                $this->container->get(ContextServiceInterface::class)->getShopContext(),
                $request->getParam('secret')
            )
            : null;

        if ($emotion === null) {
            // Without a template the HTTP cache does not store the response
            $this->View()->setTemplate();
            $this->Response()->setStatusCode(404);

            return;
        }

        if ($emotion->isPreview()) {
            $this->forbidStorage();
        }

        // The articles belong to the page of the shopping world, not to an own one
        $this->Response()->setHeader('X-Robots-Tag', 'noindex, follow', true);
        $this->View()->loadTemplate('widgets/emotion/' . ($emotion->getTemplate()?->getFile() ?: 'index.tpl'));
        $controllerName = $request->getParam('controllerName');
        $this->View()->assign('Controller', \is_string($controllerName) ? $controllerName : '');
        $this->View()->assign('sEmotions', [$emotion->getId() => $this->getLegacyEmotion($emotion)], true);
    }

    /**
     * Action that will be triggered by product slider type top seller
     */
    public function emotionArticleSliderAction()
    {
        $this->View()->loadTemplate('frontend/_includes/product_slider_items.tpl');

        $category = (int) $this->Request()->getParam('category');
        if (!$category) {
            $this->Response()->setStatusCode(404);

            return;
        }

        [$offset, $limit] = $this->getSliderRange();
        $sort = $this->Request()->getParam('sort', 'newcomer');
        $max = (int) $this->Request()->getParam('max');
        $maxPages = round($max / $limit);

        $values = $this->getProductSliderData($category, $offset, $limit, $sort);

        $this->View()->assign('articles', $values['values']);
        $this->View()->assign('productBoxLayout', $this->Request()->getParam('productBoxLayout', 'emotion'));
        $this->View()->assign('fixedImageSize', $this->Request()->getParam('fixedImageSize', true));
        $this->View()->assign('pages', $values['pages'] > $maxPages ? $maxPages : $values['pages']);
        $this->View()->assign('sPerPage', $limit);
    }

    /**
     * preview action method
     *
     * generates the backend iframe emotion preview
     */
    public function previewAction()
    {
        $this->forbidStorage();
        $emotionId = (int) $this->Request()->getParam('emotionId');

        $emotion = $this->get(DeviceConfiguration::class)->getById($emotionId);

        // The user can preview the emotion for every device.
        $emotion['devices'] = '0,1,2,3,4';

        $viewAssignments['emotion'] = $emotion;
        $viewAssignments['previewSecret'] = $this->Request()->getParam('secret');
        $viewAssignments['hasEmotion'] = !empty($emotion);

        $showListing = array_column($emotion, 'showListing');

        if (empty($showListing)) {
            $viewAssignments['showListing'] = false;
        } else {
            $viewAssignments['showListing'] = (bool) max($showListing);
        }

        $showListing = empty($emotion) || !empty($emotion['show_listing']);
        $viewAssignments['showListing'] = $showListing;

        $this->View()->assign($viewAssignments);

        // fake to prevent rendering the templates with the widgets module.
        // otherwise the template engine don't accept to load templates of the `frontend` module
        $this->Request()->setModuleName('frontend');
    }

    public function productStreamArticleSliderAction()
    {
        $this->View()->loadTemplate('frontend/_includes/product_slider_items.tpl');
        [$offset, $limit] = $this->getSliderRange();

        $streamId = (int) $this->Request()->getParam('streamId');

        $max = (int) $this->Request()->getParam('max');
        $maxPages = round($max / $limit);

        $values = $this->getProductStream($streamId, $offset, $limit);

        $this->View()->assign('articles', $values['values']);
        $this->View()->assign('productBoxLayout', $this->Request()->getParam('productBoxLayout', 'emotion'));
        $this->View()->assign('fixedImageSize', $this->Request()->getParam('fixedImageSize', true));
        $this->View()->assign('pages', $values['pages'] > $maxPages ? $maxPages : $values['pages']);
        $this->View()->assign('sPerPage', $limit);
    }

    /**
     * nuevo5: offset and number of products that a slider loads at once. The upper limit is far above what sliders ask
     * for; a shop that shows more products per page may load as many here.
     *
     * @return array{int<0, max>, int<1, max>}
     */
    private function getSliderRange(): array
    {
        $request = $this->Request();
        $max = max(self::MAX_SLIDER_PRODUCTS, (int) $this->get(Shopware_Components_Config::class)->get('maxStoreFrontLimit'));
        $limit = max(1, min((int) $request->getParam('limit', 5), $max));
        $offset = (int) $request->getParam('start', $limit * (ResultLimit::page($request->getParam('pages', 1), $limit) - 1));

        return [max(0, min($offset, ResultLimit::MAX_OFFSET)), $limit];
    }

    /**
     * A preview shows a draft and ends with its copy: neither the HTTP cache nor the browser may keep it.
     */
    private function forbidStorage(): void
    {
        $this->Response()->headers->set('cache-control', 'no-store, private', true);
    }

    /**
     * Returns a list of top sold products
     *
     * @param int    $category
     * @param int    $offset
     * @param int    $limit
     * @param string $sort
     *
     * @return array
     */
    private function getProductSliderData($category, $offset, $limit, $sort = null)
    {
        /** @var ShopContext $context */
        $context = Shopware()->Container()->get(ContextServiceInterface::class)->getShopContext();
        /** @var StoreFrontCriteriaFactory $factory */
        $factory = Shopware()->Container()->get(StoreFrontCriteriaFactoryInterface::class);
        $criteria = $factory->createBaseCriteria([$category], $context);

        $criteria->offset($offset)
            ->limit($limit);

        switch ($sort) {
            case 'price_asc':
                $criteria->addSorting(new PriceSorting(SortingInterface::SORT_ASC));
                break;
            case 'price_desc':
                $criteria->addSorting(new PriceSorting(SortingInterface::SORT_DESC));
                break;
            case 'topseller':
                $criteria->addSorting(new PopularitySorting(SortingInterface::SORT_DESC));
                break;
            case 'newcomer':
                $criteria->addSorting(new ReleaseDateSorting(SortingInterface::SORT_DESC));
                break;
        }

        /** @var ProductSearchResult $result */
        $result = Shopware()->Container()->get(ProductSearchInterface::class)->search($criteria, $context);
        $data = Shopware()->Container()->get(LegacyStructConverter::class)->convertListProductStructList($result->getProducts());

        $count = $result->getTotalCount();
        if ($limit !== 0) {
            $pages = round($count / $limit);
        } else {
            $pages = 0;
        }

        if ($pages === 0 && $count > 0) {
            $pages = 1;
        }

        return ['values' => $data, 'pages' => $pages];
    }

    /**
     * @param int $productStreamId
     * @param int $offset
     * @param int $limit
     *
     * @return array
     */
    private function getProductStream($productStreamId, $offset = 0, $limit = 100)
    {
        $context = Shopware()->Container()->get(ContextServiceInterface::class)->getShopContext();
        $factory = Shopware()->Container()->get(StoreFrontCriteriaFactoryInterface::class);

        $category = $context->getShop()->getCategory()->getId();
        $criteria = $factory->createBaseCriteria([$category], $context);
        $criteria->offset($offset)
                 ->limit($limit);

        $streamRepository = $this->get(Repository::class);
        $streamRepository->prepareCriteria($criteria, $productStreamId);

        $result = Shopware()->Container()->get(ProductSearchInterface::class)->search($criteria, $context);
        $data = Shopware()->Container()->get(LegacyStructConverter::class)->convertListProductStructList($result->getProducts());

        $count = $result->getTotalCount();

        if ($limit !== 0) {
            $pages = round($count / $limit);
        } else {
            $pages = 0;
        }

        if ($pages === 0 && $count > 0) {
            $pages = 1;
        }

        return ['values' => $data, 'pages' => $pages];
    }

    /**
     * @return array
     */
    private function getLegacyEmotion(Emotion $emotion)
    {
        $emotionConverter = $this->container->get('shopware_emotion.emotion_struct_converter');
        $legacyEmotion = $emotionConverter->convertEmotion($emotion);

        /** @var Element $element */
        foreach ($emotion->getElements() as $index => $element) {
            $legacyEmotion['elements'][$index] = $emotionConverter->convertEmotionElement($element);
        }

        $legacyEmotion['elements'] = array_values($legacyEmotion['elements']);

        return $legacyEmotion;
    }
}
