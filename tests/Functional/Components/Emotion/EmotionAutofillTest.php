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

namespace Shopware\Tests\Functional\Components\Emotion;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillDate;
use Nuevo5\Components\Emotion\AutofillProducts;
use Nuevo5\Components\Emotion\AutofillReferences;
use Nuevo5\Components\Emotion\AutofillTransfer;
use Nuevo5\Components\Emotion\EmotionAutofill;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Bundle\EmotionBundle\Service\EmotionElementServiceInterface;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Service\Gateway\EmotionGateway;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\Emotion;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\SearchBundle\Sorting\RandomSorting;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Components\Emotion\Preset\EmotionToPresetDataTransformerInterface;
use Shopware\Models\Emotion\Emotion as EmotionModel;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Free areas of a shopping world filled with articles: selection, parts of "load more" and output.
 */
class EmotionAutofillTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const SHOP_CATEGORY = 3;

    /**
     * Main category of the second shop of the test data
     */
    private const OTHER_SHOP_CATEGORY = 39;

    private Connection $connection;

    private int $categoryId;

    private int $sortingId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->categoryId = $this->createCategory('Autofill', self::SHOP_CATEGORY);
        $this->sortingId = $this->createSorting(ProductNameSorting::class, ['direction' => 'ASC']);
    }

    public function testWorldsWithoutTheSettingKeepTheirOutput(): void
    {
        $ids = array_map('\intval', $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE preview_id IS NULL ORDER BY id'));
        static::assertNotSame([], $ids);
        foreach ($ids as $id) {
            $this->connection->update('s_emotion', ['autofill' => null], ['id' => $id]);
            $before = $this->getStableHtml($id);
            static::assertStringNotContainsString('autofill', $before);
            $emotion = $this->load($id);
            static::assertFalse($emotion->hasAttribute(EmotionAutofill::ATTRIBUTE));
            foreach ([$this->settings(['active' => false]), $this->settings(['sources' => []]), '{broken', '{"version":9,"active":true}'] as $settings) {
                $this->connection->update('s_emotion', ['autofill' => $settings], ['id' => $id]);
                static::assertSame($before, $this->getStableHtml($id), 'Shopping world ' . $id);
            }
        }
    }

    public function testFillsFreeAreasInOrder(): void
    {
        $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8', 'A9']);
        $id = $this->createEmotion($this->settings(['rows' => 3, 'tiles' => ['xs' => ['cols' => 2, 'rows' => 1]] + $this->tiles()]));
        $bannerId = $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 4], ['text' => 'Fixed']);

        $emotion = $this->load($id);
        static::assertSame(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8'], $this->numbers($emotion));
        $elements = $emotion->getElements();
        static::assertSame([$bannerId, -1, -2, -3, -4, -5, -6, -7, -8], array_map(static fn (Element $element): int => $element->getId(), $elements));
        $last = $elements[8];
        static::assertSame([3, 4, 3, 4], [$last->getStartRow(), $last->getStartCol(), $last->getEndRow(), $last->getEndCol()]);
        static::assertCount(5, $last->getViewports());
        static::assertSame(['xs', 5, 3], [$last->getViewports()[4]->getAlias(), $last->getViewports()[4]->getStartRow(), $last->getViewports()[4]->getStartCol()]);
        $attribute = $emotion->getAttribute(EmotionAutofill::ATTRIBUTE);
        static::assertNotNull($attribute);
        static::assertSame(['nextPage' => null, 'streamIds' => [], 'categoryIds' => [$this->categoryId]], $attribute->toArray());
        // Nothing is stored
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_element WHERE emotionID = ?', [$id]));

        $html = $this->getHtml('/widgets/emotion/index/emotionId/' . $id);
        static::assertSame(8, substr_count($html, 'class="product--box'));
        static::assertStringContainsString('start-row-xs-5', $html);
        static::assertStringNotContainsString('emotion--autofill-more', $html);
    }

    public function testWorldWithoutFixedElements(): void
    {
        $this->createArticles(['A1', 'A2']);

        static::assertSame(['A1', 'A2'], $this->numbers($this->load($this->createEmotion($this->settings()))));
    }

    public function testMasonryAndFullGridAreNotFilled(): void
    {
        $this->createArticles(['A1']);
        static::assertSame([], $this->numbers($this->load($this->createEmotion($this->settings(), ['mode' => 'masonry']))));

        $id = $this->createEmotion($this->settings(['rows' => 1]));
        $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 4], ['text' => 'Fixed']);
        static::assertSame([], $this->numbers($this->load($id)));
    }

    public function testSourcesInOrderAndEachArticleOnce(): void
    {
        $ids = $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5']);
        $stream = $this->createSelection([$ids['A4'], $ids['A2']]);
        $sources = [['type' => 'stream', 'streamId' => $stream], ['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $this->sortingId]];
        $id = $this->createEmotion($this->settings(['sources' => $sources]));

        static::assertSame(['A2', 'A4', 'A1', 'A3', 'A5'], $this->numbers($this->load($id)));
    }

    public function testFixedArticlesAreNotRepeated(): void
    {
        $ids = $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8']);
        $id = $this->createEmotion($this->settings(['rows' => 4]));
        $this->addElement($id, 'emotion-components-article', [1, 1, 1, 1], ['article_type' => 'selected_article', 'article' => 'A1']);
        $this->addElement($id, 'emotion-components-article', [1, 2, 1, 2], ['article_type' => 'selected_variant', 'variant' => 'A2']);
        $this->addElement($id, 'emotion-components-article', [1, 3, 1, 3], ['article_type' => 'newcomer', 'article_category' => (string) $this->categoryId]);
        $this->addElement($id, 'emotion-components-article-slider', [2, 1, 2, 4], ['article_slider_type' => 'selected_article', 'selected_articles' => '|A4|A5|']);
        $this->addElement($id, 'emotion-components-article', [3, 1, 3, 1], ['article_type' => 'selected_article', 'article' => 'A6'], false);
        $this->connection->update('s_articles', ['datum' => '2001-01-01'], ['active' => 1]);
        $this->connection->update('s_articles_details', ['releasedate' => null], ['active' => 1]);
        $this->connection->update('s_articles_details', ['releasedate' => '2030-01-01'], ['articleID' => $ids['A8']]);
        $this->connection->update('s_articles', ['datum' => '2030-01-01'], ['id' => $ids['A8']]);

        $emotion = $this->load($id);
        $newcomer = null;
        foreach ($emotion->getElements() as $element) {
            if ($element->getConfig()->get('article_type') === 'newcomer') {
                $newcomer = $element->getData()->get('product');
            }
        }
        static::assertInstanceOf(BaseProduct::class, $newcomer);
        // The article of the invisible element may appear
        static::assertSame(array_values(array_diff(['A3', 'A6', 'A7', 'A8'], [$newcomer->getNumber()])), $this->numbers($emotion));
    }

    public function testArticlesThatTheShopDoesNotShowLeaveNoGap(): void
    {
        $ids = $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7']);
        $group = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'EK'");
        $this->connection->insert('s_articles_avoid_customergroups', ['articleID' => $ids['A1'], 'customergroupID' => $group]);
        $this->connection->update('s_articles', ['active' => 0], ['id' => $ids['A2']]);
        $this->connection->update('s_articles_details', ['laststock' => 1, 'instock' => 0], ['articleID' => $ids['A3']]);
        $this->connection->delete('s_articles_prices', ['articleID' => $ids['A4']]);
        $this->connection->update('s_articles_details', ['laststock' => 0, 'instock' => 0], ['articleID' => $ids['A5']]);

        $available = $this->load($this->createEmotion($this->settings(['onlyAvailable' => true])));
        static::assertSame(['A5', 'A6', 'A7'], $this->numbers($available));
        static::assertSame(['1/1', '1/2', '1/3'], array_map(static fn (Element $element): string => $element->getStartRow() . '/' . $element->getStartCol(), $available->getElements()));
        // Without "hideNoInStock" sold-out articles appear, if the setting of the world allows it
        static::assertSame(['A3', 'A5', 'A6', 'A7'], $this->numbers($this->load($this->createEmotion($this->settings()))));
    }

    /**
     * The limit is applied after the stock, so sold-out articles do not use up places.
     */
    public function testOnlyAvailableIsPartOfTheSearch(): void
    {
        $ids = $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6']);
        foreach (['A1', 'A2', 'A3'] as $number) {
            $this->connection->update('s_articles_details', ['laststock' => 1, 'instock' => 0], ['articleID' => $ids[$number]]);
        }
        $settings = $this->settings(['onlyAvailable' => true, 'rows' => 1, 'tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 2, 'rows' => 1])]);

        static::assertSame(['A4', 'A5'], $this->numbers($this->load($this->createEmotion($settings))));
    }

    public function testStreamKeepsTheLimitsOfTheShop(): void
    {
        $this->createArticles(['A1', 'A2']);
        $other = $this->createCategory('Autofill other shop', self::OTHER_SHOP_CATEGORY);
        $this->createArticles(['B1'], $other);
        $both = $this->createArticles(['C1'], $this->categoryId, $other);
        static::assertArrayHasKey('C1', $both);

        $stream = $this->createConditions([CategoryCondition::class => ['categoryIds' => [$this->categoryId, $other]]]);
        $id = $this->createEmotion($this->settings(['sources' => [['type' => 'stream', 'streamId' => $stream]]]));
        static::assertSame(['A1', 'A2', 'C1'], $this->numbers($this->load($id)));

        $id = $this->createEmotion($this->settings(['sources' => [['type' => 'category', 'categoryId' => $other, 'sortingId' => $this->sortingId]]]));
        static::assertSame(['C1'], $this->numbers($this->load($id)));
    }

    /**
     * Such a stream lists the variants of an article one by one, so the first rows can all be the same article.
     */
    public function testStreamWithSingleVariantsStillFillsTheAreas(): void
    {
        $names = array_map(static fn (int $number): string => 'N5 ' . $number, range(1, 12));
        $this->getContainer()->get(ArticleResource::class)->create([
            'name' => 'A1', 'active' => true, 'taxId' => 1, 'supplierId' => 1, 'categories' => [['id' => $this->categoryId]],
            'mainDetail' => ['number' => 'A1', 'active' => true, 'inStock' => 10, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]]],
            'configuratorSet' => ['groups' => [['name' => 'N5 size', 'options' => array_map(static fn (string $name): array => ['name' => $name], $names)]]],
            'variants' => array_map(static fn (string $name, int $index): array => [
                'number' => 'A1.' . $index, 'isMain' => $index === 0, 'active' => true, 'inStock' => 10, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]],
                'configuratorOptions' => [['group' => 'N5 size', 'option' => $name]],
            ], $names, array_keys($names)),
        ]);
        $groupId = (int) $this->connection->fetchOne("SELECT id FROM s_article_configurator_groups WHERE name = 'N5 size'");
        $optionIds = array_map('\intval', $this->connection->fetchFirstColumn('SELECT id FROM s_article_configurator_options WHERE group_id = ?', [$groupId]));
        static::assertCount(12, $optionIds);
        // Articles with the same option, of the same group
        foreach (['A2', 'A3'] as $number) {
            $this->getContainer()->get(ArticleResource::class)->create([
                'name' => $number, 'active' => true, 'taxId' => 1, 'supplierId' => 1, 'categories' => [['id' => $this->categoryId]],
                'mainDetail' => ['number' => $number, 'active' => true, 'inStock' => 10, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]]],
                'configuratorSet' => ['groups' => [['name' => 'N5 size', 'options' => [['name' => 'N5 1']]]]],
                'variants' => [['number' => $number . '.0', 'isMain' => true, 'active' => true, 'inStock' => 10, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]], 'configuratorOptions' => [['group' => 'N5 size', 'option' => 'N5 1']]]],
            ]);
        }
        $stream = $this->createConditions([
            CategoryCondition::class => ['categoryIds' => [$this->categoryId]],
            VariantCondition::class => ['optionIds' => $optionIds, 'expandVariants' => true, 'groupId' => $groupId],
        ]);
        $numbers = $this->numbers($this->load($this->createEmotion($this->settings(['rows' => 1, 'sources' => [['type' => 'stream', 'streamId' => $stream]]]))));

        static::assertSame(['A1', 'A2', 'A3'], array_map(static fn (string $number): string => substr($number, 0, 2), $numbers));
    }

    public function testMissingSourceDoesNotShowTheWholeShop(): void
    {
        $this->createArticles(['A1', 'A2']);
        $missing = [['type' => 'stream', 'streamId' => 99999999], ['type' => 'category', 'categoryId' => 99999998, 'sortingId' => null]];
        static::assertSame([], $this->numbers($this->load($this->createEmotion($this->settings(['sources' => $missing])))));

        $missing[] = ['type' => 'category', 'categoryId' => null, 'sortingId' => 99999999];
        static::assertSame(['A1', 'A2'], $this->numbers($this->load($this->createEmotion($this->settings(['sources' => $missing])))));
        // Landing page without category
        $id = $this->createEmotion($this->settings(), ['is_landingpage' => 1]);
        $this->connection->delete('s_emotion_categories', ['emotion_id' => $id]);
        static::assertSame([], $this->numbers($this->load($id)));
    }

    public function testBrokenSearchKeepsTheFixedElements(): void
    {
        $id = $this->createEmotion($this->settings());
        $elementId = $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 4], ['text' => 'Fixed']);

        $emotion = $this->load($id);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error');
        $this->autofillWithBrokenSearch($logger)->fill($emotion, $this->context());

        static::assertSame([$elementId], array_map(static fn (Element $element): int => $element->getId(), array_values($emotion->getElements())));
        static::assertNull($this->nextPage($emotion));
        static::assertTrue($emotion->hasAttribute(EmotionAutofill::ATTRIBUTE));
    }

    /**
     * The button must offer another attempt and not say that there are no further articles.
     */
    public function testBrokenSearchOfAFurtherPartIsNoEnd(): void
    {
        $id = $this->createEmotion($this->settings(['loadMore' => true]));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Search is down');
        $this->autofillWithBrokenSearch(static::createStub(LoggerInterface::class))->page($id, 2, $this->context());
    }

    /**
     * The search finds articles without a price, the shop does not show them.
     */
    public function testPartWithoutVisibleArticlesDoesNotEndTheList(): void
    {
        $ids = $this->createArticles(['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13']);
        foreach (['A05', 'A06', 'A07', 'A08', 'A13'] as $number) {
            $this->connection->delete('s_articles_prices', ['articleID' => $ids[$number]]);
        }
        $id = $this->createEmotion($this->settings(['rows' => 1, 'loadMore' => true]));

        $first = $this->load($id);
        static::assertSame(['A01', 'A02', 'A03', 'A04'], $this->numbers($first));
        static::assertSame(2, $this->nextPage($first));
        $second = $this->autofill()->page($id, 2, $this->context());
        static::assertNotNull($second);
        static::assertSame(['A09', 'A10', 'A11', 'A12'], $this->numbers($second));
        static::assertSame(4, $this->nextPage($second));
        static::assertNull($this->autofill()->page($id, 4, $this->context()));
    }

    public function testPartsRepeatAndSkipNothing(): void
    {
        $names = array_map(static fn (int $i): string => sprintf('A%02d', $i), range(1, 25));
        $this->createArticles($names);
        $id = $this->createEmotion($this->settings(['rows' => 2, 'loadMore' => true]));
        $this->addElement($id, 'emotion-components-article', [1, 1, 1, 4], ['article_type' => 'selected_article', 'article' => 'A03']);

        $emotion = $this->load($id);
        $parts = [$this->numbers($emotion)];
        for ($page = 2; ($next = $this->nextPage($emotion)) !== null; ++$page) {
            static::assertSame($page, $next);
            $emotion = $this->autofill()->page($id, $page, $this->context());
            static::assertNotNull($emotion);
            static::assertSame(1, array_values($emotion->getElements())[0]->getStartRow());
            static::assertLessThan(-1000, array_values($emotion->getElements())[0]->getId());
            $parts[] = $this->numbers($emotion);
        }

        static::assertSame([4, 8, 8, 4], array_map('\count', $parts));
        static::assertSame(array_values(array_diff($names, ['A03'])), array_merge(...$parts));
        static::assertNull($this->autofill()->page($id, 5, $this->context()));
    }

    public function testFullGridOffersFurtherArticles(): void
    {
        $this->createArticles(['A1']);
        $id = $this->createEmotion($this->settings(['rows' => 1, 'loadMore' => true]));
        $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 4], ['text' => 'Fixed']);

        static::assertSame(2, $this->nextPage($this->load($id)));
        $second = $this->autofill()->page($id, 2, $this->context());
        static::assertNotNull($second);
        static::assertSame(['A1'], $this->numbers($second));
        static::assertNull($this->nextPage($second));
    }

    public function testRandomOrderHasOnePart(): void
    {
        $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6']);
        $random = $this->createSorting(RandomSorting::class, ['direction' => 'ASC']);
        $id = $this->createEmotion($this->settings([
            'rows' => 1,
            'loadMore' => true,
            'sources' => [['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $random]],
        ]));

        $emotion = $this->load($id);
        static::assertCount(4, $this->numbers($emotion));
        static::assertNull($this->nextPage($emotion));
        static::assertNull($this->autofill()->page($id, 2, $this->context()));
    }

    public function testRouteForFurtherArticles(): void
    {
        $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8', 'A9', 'B1']);
        $id = $this->createEmotion($this->settings(['rows' => 1, 'loadMore' => true]));

        $first = $this->getHtml('/widgets/emotion/index/emotionId/' . $id . '/controllerName/listing');
        static::assertSame(1, preg_match('/data-url="([^"]+)"/', $first, $match));
        static::assertStringContainsString('/widgets/emotion/autofill/', $match[1]);
        static::assertStringContainsString('/page/2', $match[1]);
        static::assertStringNotContainsString('secret', $match[1]);
        static::assertStringContainsString('data-devices="0,1,2,3,4"', $first);
        static::assertStringContainsString('<button type="button"', $first);
        static::assertStringContainsString('role="status"', $first);

        $second = $this->getHtml('/widgets/emotion/autofill/emotionId/' . $id . '/page/2/controllerName/listing');
        static::assertSame('noindex, follow', $this->Response()->getHeader('X-Robots-Tag'));
        static::assertSame(4, substr_count($second, 'class="product--box'));
        static::assertStringContainsString('data-ordernumber="A5"', $second);
        static::assertStringContainsString('/page/3', $second);
        // As in the listing with sidebar
        static::assertSame(1, preg_match('/data-baseWidth="(\d+)"/', $first, $firstWidth));
        static::assertStringContainsString($firstWidth[0], $second);

        $third = $this->getHtml('/widgets/emotion/autofill/emotionId/' . $id . '/page/3');
        static::assertStringNotContainsString('emotion--autofill-more', $third);

        foreach (['4', '1', '0', '51', '-2', '2x', '2.0', ''] as $page) {
            $this->assertNotFound('/widgets/emotion/autofill/emotionId/' . $id . '/page/' . $page);
        }
        $this->assertNotFound('/widgets/emotion/autofill/emotionId/' . $id);
        $this->assertNotFound('/widgets/emotion/autofill/emotionId/99999999/page/2');
        $this->connection->update('s_emotion', ['autofill' => $this->settings(['rows' => 1])], ['id' => $id]);
        $this->assertNotFound('/widgets/emotion/autofill/emotionId/' . $id . '/page/2');
        $this->connection->update('s_emotion', ['autofill' => $this->settings(['rows' => 1, 'loadMore' => true]), 'active' => 0], ['id' => $id]);
        $this->assertNotFound('/widgets/emotion/autofill/emotionId/' . $id . '/page/2');
    }

    public function testPreviewNeedsItsSecret(): void
    {
        $this->createArticles(['A1', 'A2', 'A3', 'A4', 'A5']);
        $settings = $this->settings(['rows' => 1, 'loadMore' => true]);
        $original = $this->createEmotion($settings);
        $id = $this->createEmotion($settings, ['active' => 0, 'preview_id' => $original, 'preview_secret' => 'abc123', 'device' => '0', 'modified' => date('Y-m-d H:i:s')]);
        $url = '/widgets/emotion/autofill/emotionId/' . $id . '/page/2';

        $first = $this->getHtml('/widgets/emotion/index/emotionId/' . $id . '/secret/abc123');
        static::assertStringContainsString('/secret/abc123', $first);
        static::assertStringContainsString('data-devices="0,1,2,3,4"', $first);
        static::assertStringContainsString('data-ordernumber="A5"', $this->getHtml($url . '/secret/abc123'));
        $this->assertNotFound($url);
        $this->assertNotFound($url . '/secret/abc');
        // Expired, but not deleted yet
        $this->connection->update('s_emotion', ['modified' => date('Y-m-d H:i:s', time() - EmotionAutofill::PREVIEW_LIFETIME - 60)], ['id' => $id]);
        $this->assertNotFound($url . '/secret/abc123');
        $this->connection->update('s_emotion', ['modified' => date('Y-m-d H:i:s')], ['id' => $id]);
        $this->connection->update('s_emotion', ['preview_secret' => null], ['id' => $id]);
        $this->assertNotFound($url . '/secret/');
    }

    public function testReferences(): void
    {
        $references = $this->getContainer()->get(AutofillReferences::class);
        $random = $this->createSorting(RandomSorting::class, ['direction' => 'ASC']);
        $manual = $this->createSorting(ManualSorting::class, ['direction' => 'ASC']);
        $randomStream = $this->createConditions([], null, $random);
        $check = static fn (array $sources, bool $loadMore = false): array => $references->errors(AutofillConfig::fromArray(['sources' => $sources, 'loadMore' => $loadMore]));

        static::assertSame([], $check([
            ['type' => 'category', 'categoryId' => null, 'sortingId' => null],
            ['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $random],
            ['type' => 'stream', 'streamId' => $randomStream],
        ]));
        static::assertSame([
            ['field' => 'autofill.sources.0.streamId', 'code' => 'not_found'],
            ['field' => 'autofill.sources.1.categoryId', 'code' => 'not_found'],
            ['field' => 'autofill.sources.1.sortingId', 'code' => 'option'],
        ], $check([['type' => 'stream', 'streamId' => 99999999], ['type' => 'category', 'categoryId' => 99999999, 'sortingId' => $manual]]));
        $notWithMore = [['field' => 'autofill.loadMore', 'code' => 'invalid']];
        static::assertSame($notWithMore, $check([['type' => 'category', 'categoryId' => null, 'sortingId' => $random]], true));
        static::assertSame($notWithMore, $check([['type' => 'stream', 'streamId' => $randomStream]], true));
        static::assertSame([], $check([['type' => 'category', 'categoryId' => null, 'sortingId' => $this->sortingId]], true));
    }

    public function testCopyAndPresetKeepTheSettings(): void
    {
        $settings = $this->settings();
        $id = $this->createEmotion($settings);
        $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 4], ['text' => 'Fixed']);
        $model = $this->getContainer()->get('models')->find(EmotionModel::class, $id);
        static::assertInstanceOf(EmotionModel::class, $model);
        static::assertSame($settings, $model->getAutofill());
        static::assertSame($settings, (clone $model)->getAutofill());

        $preset = $this->getContainer()->get(EmotionToPresetDataTransformerInterface::class)->transform($id);
        $data = json_decode($preset['presetData'], true)['autofill'];
        static::assertSame(AutofillConfig::VERSION, $data['version']);
        static::assertEquals(json_decode($settings, true)['sources'][0] + ['path' => null, 'sortingLabel' => 'Autofill'], $data['sources'][0]);
        $config = $this->getContainer()->get(AutofillTransfer::class)->resolve($data)['config'];
        static::assertSame($settings, $config?->toJson());
    }

    /**
     * The module of the classic backend has no input fields for the settings.
     */
    public function testClassicModuleKeepsTheSettings(): void
    {
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $settings = $this->settings();
        $id = $this->createEmotion($settings);
        $data = [
            'id' => $id,
            'name' => 'Saved',
            'categoryId' => $this->categoryId,
            'categories' => [$this->categoryId],
            'templateId' => 1,
            'active' => true,
            'device' => '0,1,2,3,4',
            'mode' => 'fluid',
            'rows' => 4,
            'cols' => 4,
            'cellSpacing' => 10,
            'cellHeight' => 185,
            'articleHeight' => 2,
            'seoTitle' => '',
            'seoKeywords' => '',
            'seoDescription' => '',
            'customerStreamIds' => null,
            'replacement' => null,
            'listingVisibility' => 'only_start',
        ];

        $this->connection->executeStatement('DELETE FROM s_emotion_categories WHERE category_id = ? AND emotion_id <> ?', [$this->categoryId, $id]);

        // The preview is created and then updated
        foreach ([$settings, $this->settings(['rows' => 7])] as $current) {
            $this->connection->update('s_emotion', ['autofill' => $current], ['id' => $id]);
            $this->saveInBackend('savePreview', $data);
            static::assertSame([$current], $this->connection->fetchFirstColumn('SELECT autofill FROM s_emotion WHERE preview_id = ?', [$id]));
        }

        $this->saveInBackend('save', $data);
        // The copy made for the preview is no second shopping world for the same devices
        static::assertFalse($this->View()->getAssign('alreadyExists'));
        static::assertSame(
            ['name' => 'Saved', 'autofill' => $this->settings(['rows' => 7])],
            $this->connection->fetchAssociative('SELECT name, autofill FROM s_emotion WHERE id = ?', [$id])
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function saveInBackend(string $action, array $data): void
    {
        $this->resetRequest();
        $this->resetResponse();
        $this->getContainer()->get('models')->clear();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($data);
        $this->dispatch('/backend/Emotion/' . $action);
        $result = $this->View()->getAssign();
        static::assertTrue($result['success'], (string) ($result['message'] ?? ''));
    }

    /**
     * Without the ID and the picture of a random article that category teasers get anew with every request
     */
    private function getStableHtml(int $emotionId): string
    {
        return (string) preg_replace(
            ['~<style type="text/css">#teaser--.*?</style>~s', '/teaser--[0-9a-f]{32}/'],
            '',
            $this->getHtml('/widgets/emotion/index/emotionId/' . $emotionId)
        );
    }

    private function getHtml(string $url): string
    {
        $this->resetRequest();
        $this->resetResponse();
        $this->dispatch($url);
        static::assertSame(200, $this->Response()->getStatusCode(), $url);

        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    private function assertNotFound(string $url): void
    {
        $this->resetRequest();
        $this->resetResponse();
        $this->dispatch($url);
        static::assertSame(404, $this->Response()->getStatusCode(), $url);
        static::assertEmpty($this->Response()->getBody(), $url);
    }

    private function autofill(): EmotionAutofill
    {
        return $this->getContainer()->get(EmotionAutofill::class);
    }

    private function autofillWithBrokenSearch(LoggerInterface $logger): EmotionAutofill
    {
        $products = static::createStub(AutofillProducts::class);
        $products->method('find')->willThrowException(new RuntimeException('Search is down'));
        $container = $this->getContainer();

        return new EmotionAutofill(
            $this->connection,
            $container->get(EmotionGateway::class),
            $container->get(EmotionElementServiceInterface::class),
            $products,
            $container->get(AutofillDate::class),
            $logger
        );
    }

    private function context(): ShopContextInterface
    {
        return $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, null, 'EK');
    }

    private function load(int $emotionId): Emotion
    {
        $emotion = $this->getContainer()->get(EmotionServiceInterface::class)->getList([$emotionId], $this->context())[$emotionId] ?? null;
        static::assertInstanceOf(Emotion::class, $emotion);

        return $emotion;
    }

    private function nextPage(Emotion $emotion): ?int
    {
        return $emotion->getAttribute(EmotionAutofill::ATTRIBUTE)?->get('nextPage');
    }

    /**
     * Numbers of the automatic articles in reading order
     *
     * @return list<string>
     */
    private function numbers(Emotion $emotion): array
    {
        $numbers = [];
        foreach ($emotion->getElements() as $element) {
            if ($element->getId() < 0) {
                $numbers[] = $element->getData()->get('product')->getNumber();
            }
        }

        return $numbers;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function settings(array $values = []): string
    {
        return AutofillConfig::fromArray($values + [
            'active' => true,
            'rows' => 4,
            'tiles' => $this->tiles(),
            'sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => $this->sortingId]],
        ])->toJson();
    }

    /**
     * @return array<string, array{cols: int, rows: int}>
     */
    private function tiles(): array
    {
        return array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]);
    }

    private function createCategory(string $name, int $parentId): int
    {
        return (int) $this->getContainer()->get(CategoryResource::class)->create(['name' => $name, 'parentId' => $parentId])->getId();
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $arguments
     */
    private function createSorting(string $class, array $arguments): int
    {
        $this->connection->insert('s_search_custom_sorting', [
            'label' => 'Autofill',
            'active' => 1,
            'display_in_categories' => 0,
            'position' => 9999,
            'sortings' => json_encode([$class => $arguments], \JSON_THROW_ON_ERROR),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<string> $numbers name and number
     *
     * @return array<string, int> number => ID
     */
    private function createArticles(array $numbers, int ...$categoryIds): array
    {
        $resource = $this->getContainer()->get(ArticleResource::class);
        $ids = [];
        foreach ($numbers as $number) {
            $ids[$number] = (int) $resource->create([
                'name' => $number,
                'active' => true,
                'taxId' => 1,
                'supplierId' => 1,
                'categories' => array_map(static fn (int $id): array => ['id' => $id], $categoryIds === [] ? [$this->categoryId] : array_values($categoryIds)),
                'mainDetail' => [
                    'number' => $number,
                    'active' => true,
                    'inStock' => 10,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 10]],
                ],
            ])->getId();
        }

        return $ids;
    }

    /**
     * @param list<int> $articleIds
     */
    private function createSelection(array $articleIds): int
    {
        $id = $this->createConditions([], null, null, 2);
        foreach ($articleIds as $articleId) {
            $this->connection->insert('s_product_streams_selection', ['stream_id' => $id, 'article_id' => $articleId]);
        }

        return $id;
    }

    /**
     * @param array<string, array<string, mixed>> $conditions
     */
    private function createConditions(array $conditions, ?string $sorting = null, ?int $sortingId = null, int $type = 1): int
    {
        $this->connection->insert('s_product_streams', [
            'name' => 'Autofill',
            'type' => $type,
            'conditions' => json_encode($conditions, \JSON_THROW_ON_ERROR),
            'sorting' => $sorting ?? json_encode([ProductNameSorting::class => ['direction' => 'ASC']], \JSON_THROW_ON_ERROR),
            'sorting_id' => $sortingId,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, int|string|null> $values
     */
    private function createEmotion(?string $autofill, array $values = []): int
    {
        $this->connection->insert('s_emotion', [
            'active' => 1,
            'name' => 'Autofill',
            'cols' => 4,
            'cell_spacing' => 10,
            'cell_height' => 185,
            'article_height' => 2,
            '`rows`' => 4,
            'show_listing' => 0,
            'is_landingpage' => 0,
            'seo_title' => '',
            'seo_keywords' => '',
            'seo_description' => '',
            'create_date' => '2026-01-01 00:00:00',
            'modified' => '2026-01-01 00:00:00',
            'template_id' => 1,
            'device' => '0,1,2,3,4',
            'fullscreen' => 0,
            'mode' => 'fluid',
            'position' => 1,
            'listing_visibility' => 'only_start',
            'autofill' => $autofill,
        ]);
        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->createQueryBuilder()
                ->update('s_emotion')
                ->set($column, ':value')
                ->where('id = :id')
                ->setParameters(['value' => $value, 'id' => $id])
                ->executeStatement();
        }
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);

        return $id;
    }

    /**
     * @param array{int, int, int, int} $area   start row, start column, end row, end column
     * @param array<string, string>     $values field name => value
     */
    private function addElement(int $emotionId, string $type, array $area, array $values, bool $visible = true): int
    {
        $componentId = (int) $this->connection->fetchOne('SELECT id FROM s_library_component WHERE x_type = ?', [$type]);
        $position = array_combine(['start_row', 'start_col', 'end_row', 'end_col'], $area);
        $this->connection->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => $componentId] + $position);
        $id = (int) $this->connection->lastInsertId();
        foreach (AutofillConfig::VIEWS as $view) {
            $this->connection->insert('s_emotion_element_viewports', ['elementID' => $id, 'emotionID' => $emotionId, 'alias' => $view, 'visible' => (int) $visible] + $position);
        }
        foreach ($values as $name => $value) {
            $fieldId = $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]);
            static::assertNotFalse($fieldId, $name);
            $this->connection->insert('s_emotion_element_value', [
                'emotionID' => $emotionId,
                'elementID' => $id,
                'componentID' => $componentId,
                'fieldID' => (int) $fieldId,
                'value' => $value,
            ]);
        }

        return $id;
    }
}
