<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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
declare(strict_types=1);

namespace Shopware\Tests\Functional\Plugins\Core\HttpCache;

use Enlight_Controller_Action;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_View_Default;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use ShopwarePlugins\HttpCache\CacheIdCollector;

/**
 * Pages that load the articles of a product stream carry its id, so that a change of the stream renews them.
 */
class CacheIdCollectorTest extends TestCase
{
    public function testProductStream(): void
    {
        static::assertSame(['ps7'], $this->collect('emotion', 'productStreamArticleSlider', ['streamId' => '7']));
        static::assertSame(['ps7', 'c3', 'a5'], $this->collect('listing', 'stream', ['streamId' => '7', 'sCategory' => '3']));
        static::assertSame(['c3', 'a5'], $this->collect('listing', 'ajaxListing', ['streamId' => '7', 'sCategory' => '3']));
        static::assertSame([], $this->collect('emotion', 'productStreamArticleSlider', ['streamId' => 'x']));
        static::assertSame([], $this->collect('emotion', 'index', ['streamId' => '7']));
    }

    /**
     * Pages and sliders carry the ids of all articles whose prices they show
     */
    public function testArticlesOfSliders(): void
    {
        $article = ['sRelatedArticles' => [['articleID' => 3]], 'sSimilarArticles' => ['SW4' => ['articleID' => '4']]];
        static::assertSame(['a2', 'a3', 'a4'], $this->collect('detail', 'index', ['sArticle' => '2'], [], null, 'frontend', null, null, ['sArticle' => $article]));
        static::assertSame(['a5'], $this->collect('recommendation', 'viewed', [], assigns: ['viewedArticles' => ['SW5' => ['articleID' => 5]]]));
        static::assertSame(['a6'], $this->collect('recommendation', 'bought', [], assigns: ['boughtArticles' => ['SW6' => ['articleID' => 6]]]));
        static::assertSame([], $this->collect('recommendation', 'bought', [], assigns: ['boughtArticles' => []]));
        static::assertSame(['c3', 'a8'], $this->collect('emotion', 'emotionArticleSlider', ['category' => '3'], assigns: ['articles' => ['SW8' => ['articleID' => 8]]]));
        static::assertSame(['ps7', 'a8'], $this->collect('emotion', 'productStreamArticleSlider', ['streamId' => '7'], assigns: ['articles' => ['SW8' => ['articleID' => 8]]]));
    }

    /**
     * A page with shopping worlds only has no articles of its own
     */
    public function testListingWithoutArticles(): void
    {
        static::assertSame(['c3'], $this->collect('listing', 'index', ['sCategory' => '3'], [], null, 'frontend', null, null));
    }

    /**
     * Free areas of a shopping world filled with articles of streams and categories
     */
    public function testAutomaticArticlesOfAShoppingWorld(): void
    {
        $element = ['component' => ['type' => 'emotion-components-article'], 'data' => ['product' => new ListProduct(5, 6, 'A1')]];
        $emotion = ['id' => 2, 'elements' => [$element]];

        static::assertSame(['e2', 'a5'], $this->collect('emotion', 'index', [], [$emotion + ['attributes' => []]]));
        static::assertSame(['e2', 'a5'], $this->collect('emotion', 'index', [], [$emotion]));
        $filled = $emotion + ['attributes' => ['autofill' => ['nextPage' => 2, 'streamIds' => [7, 8], 'categoryIds' => [3]]]];
        static::assertSame(['e2', 'ps7', 'ps8', 'c3', 'a5'], $this->collect('emotion', 'index', [], [$filled]));
        static::assertSame(['e2', 'ps7', 'ps8', 'c3', 'a5'], $this->collect('emotion', 'autofill', [], [$filled]));
    }

    /**
     * The page of a landing page shows it and those for other devices
     */
    public function testLandingPages(): void
    {
        $landingPage = ['id' => 2, 'emotions' => [['id' => '2'], ['id' => '5']]];
        static::assertSame(['e2', 'e5'], $this->collect('campaign', 'index', ['emotionId' => '2'], [], $landingPage, 'frontend'));
        static::assertSame([], $this->collect('campaign', 'index', ['emotionId' => '2'], [], null, 'frontend'));
    }

    /**
     * A product page carries the categories of its blog articles; a template without them only its own id.
     */
    public function testBlogArticlesOfAProduct(): void
    {
        static::assertSame(['a2', 'c7', 'c8'], $this->collect('detail', 'index', ['sArticle' => '2'], [], null, 'frontend', [7, 8]));
        static::assertSame(['a2'], $this->collect('detail', 'index', ['sArticle' => '2'], [], null, 'frontend'));
    }

    /**
     * @param array<string, string>            $parameters
     * @param list<array<string, mixed>>       $emotions
     * @param array<string, mixed>|null        $landingPage
     * @param list<int>|null                   $blogCategoryIds
     * @param list<array{articleID: int}>|null $articles
     * @param array<string, mixed>             $assigns         further values of the view
     *
     * @return array<string>
     */
    private function collect(string $controller, string $action, array $parameters, array $emotions = [], ?array $landingPage = null, string $module = 'widgets', ?array $blogCategoryIds = null, ?array $articles = [['articleID' => 5]], array $assigns = []): array
    {
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setModuleName($module)->setControllerName($controller)->setActionName($action)->setParams($parameters);
        $view = static::createStub(Enlight_View_Default::class);
        $assigns += ['sArticles' => $articles, 'sCharts' => [], 'sEmotions' => $emotions, 'landingPage' => $landingPage, 'nuevo5BlogCategoryIds' => $blogCategoryIds];
        $view->method('getAssign')->willReturnCallback(static fn (string $name) => $assigns[$name] ?? null);
        $subject = static::createStub(Enlight_Controller_Action::class);
        $subject->method('Request')->willReturn($request);
        $subject->method('View')->willReturn($view);

        return (new CacheIdCollector())->getCacheIdsFromController($subject, static::createStub(ShopContextInterface::class));
    }
}
