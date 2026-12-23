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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Emotion\AutofillConfig;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementViewport;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Preview of the free areas filled with articles in the Admin API (docs/backend/emotion-autofill.md).
 */
class EmotionAutofillApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PATH = '/v1/emotions/autofill/preview';

    private Connection $connection;

    private int $categoryId;

    private int $sortingId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $parent = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE id = 1');
        $this->categoryId = (int) $this->getContainer()->get(CategoryResource::class)->create(['name' => 'N5 Autofill', 'parentId' => $parent])->getId();
        $this->connection->insert('s_search_custom_sorting', [
            'label' => 'N5 Autofill', 'active' => 1, 'display_in_categories' => 0, 'position' => 9999,
            'sortings' => json_encode([ProductNameSorting::class => ['direction' => 'ASC']], \JSON_THROW_ON_ERROR),
        ]);
        $this->sortingId = (int) $this->connection->lastInsertId();
        foreach (['N5A1', 'N5A2', 'N5A3', 'N5A4'] as $number) {
            $this->getContainer()->get(ArticleResource::class)->create([
                'name' => $number, 'active' => true, 'taxId' => 1, 'supplierId' => 1, 'categories' => [['id' => $this->categoryId]],
                'mainDetail' => ['number' => $number, 'active' => true, 'inStock' => 10, 'prices' => [['customerGroupKey' => 'EK', 'price' => 10]]],
            ]);
        }
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('emotion-autofill');
    }

    public function testFillsFreeAreasWithoutSaving(): void
    {
        $this->signInWithPrivileges(['emotion' => ['read']]);
        $worlds = $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion');
        $answer = $this->requestJson(200, 'POST', self::PATH, $this->body());
        static::assertSame(['xl', 4, 4, 'EUR', [['state' => 'ok']]], [$answer['reference'], $answer['slots'], $answer['placed'], $answer['currency'], $answer['sources']]);
        static::assertSame(['N5A1', 'N5A2', 'N5A3', 'N5A4'], array_column($answer['items'], 'number'));
        $first = $answer['items'][0];
        static::assertSame(['N5A1', null], [$first['name'], $first['thumbnail']]);
        static::assertGreaterThan(0, $first['price']);
        static::assertSame(AutofillConfig::VIEWS, array_keys($first['viewports']));
        static::assertSame(['startRow' => 2, 'startCol' => 1, 'endRow' => 2, 'endCol' => 1], $first['viewports']['xl']);
        // Hidden there, so the first row is free
        static::assertSame(['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 1], $first['viewports']['xs']);
        static::assertSame(array_fill_keys(AutofillConfig::VIEWS, 0), $answer['free']);

        $answer = $this->requestJson(200, 'POST', self::PATH, ['articleNumbers' => ['N5A2', 'N5 unknown']] + $this->body());
        static::assertSame(['N5A1', 'N5A3', 'N5A4'], array_column($answer['items'], 'number'));
        static::assertSame([4, 3, 1], [$answer['slots'], $answer['placed'], $answer['free']['xl']]);
        static::assertSame($worlds, $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion'));
    }

    /**
     * The editor asks with the stored shopping world: articles, order and places in every view are those of the shop.
     *
     * @param list<int> $devices
     */
    #[TestWith(['fluid', [0, 1, 2, 3, 4]])]
    #[TestWith(['resize', [2, 4]])]
    #[TestWith(['rows', [4]])]
    public function testIsWhatTheShopShows(string $mode, array $devices): void
    {
        $this->connection->insert('s_emotion', [
            'active' => 1, 'name' => 'N5 Autofill', 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 4, 'show_listing' => 0, 'is_landingpage' => 0,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'create_date' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00', 'template_id' => 1,
            'device' => implode(',', $devices), 'fullscreen' => 0, 'mode' => $mode, 'position' => 1, 'listing_visibility' => 'only_start',
        ]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        // One without places in the views, one with a gap between them, one that is hidden and one with an article
        $this->addElement($id, 'emotion-components-html-element', [1, 2, 1, 3], []);
        $this->addElement($id, 'emotion-components-html-element', [2, 1, 2, 2], ['xs' => [3, 1, 3, 4, 1], 'm' => [2, 4, 2, 4, 1]]);
        $this->addElement($id, 'emotion-components-html-element', [1, 1, 1, 1], array_fill_keys(AutofillConfig::VIEWS, [1, 1, 1, 1, 0]));
        $this->addElement($id, 'emotion-components-article', [3, 3, 3, 3], ['xs' => [2, 1, 2, 2, 1], 's' => [4, 3, 4, 3, 1]], ['article_type' => 'selected_article', 'article' => 'N5A2']);
        $sources = [['type' => 'stream', 'streamId' => 987654321], ['type' => 'category', 'categoryId' => null, 'sortingId' => $this->sortingId]];
        $autofill = $this->body(['rows' => 8, 'tiles' => ['m' => ['cols' => 2, 'rows' => 1], 'xs' => ['cols' => 3, 'rows' => 1]] + array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]), 'sources' => $sources])['autofill'];
        $this->connection->update('s_emotion', ['autofill' => AutofillConfig::fromArray($autofill)->toJson()], ['id' => $id]);

        $this->signIn();
        $stored = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $answer = $this->requestJson(200, 'POST', self::PATH, [
            'cols' => $stored['settings']['cols'], 'mode' => $stored['settings']['mode'], 'devices' => $stored['settings']['devices'], 'categoryIds' => $stored['settings']['categoryIds'],
            'autofill' => $stored['autofill'],
            'elements' => array_map(static fn (array $element): array => ['position' => $element['position'], 'viewports' => $element['viewports']], $stored['elements']),
            'articleNumbers' => ['N5A2'], 'shopId' => 1,
        ]);
        static::assertSame([['state' => 'missing'], ['state' => 'ok']], $answer['sources']);

        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1, null, 'EK');
        $shown = [];
        $cells = [];
        $emotion = $this->getContainer()->get(EmotionServiceInterface::class)->getList([$id], $context)[$id];
        foreach ($emotion->getElements() as $element) {
            $views = [];
            foreach ($element->getViewports() as $viewport) {
                $area = ['startRow' => $viewport->getStartRow(), 'startCol' => $viewport->getStartCol(), 'endRow' => $viewport->getEndRow(), 'endCol' => $viewport->getEndCol()];
                $views[$viewport->getAlias()] = $area;
                for ($row = $area['startRow']; $viewport->getVisible() && $row <= $area['endRow']; ++$row) {
                    for ($col = $area['startCol']; $col <= $area['endCol']; ++$col) {
                        $cells[] = implode('/', [$viewport->getAlias(), $row, $col]);
                    }
                }
            }
            // The script of the shop finds each element by its place in the view
            static::assertEqualsCanonicalizing(AutofillConfig::VIEWS, array_keys($views));
            if ($element->getId() < 0) {
                $shown[-$element->getId() - 1] = ['number' => $element->getData()->get('product')->getNumber(), 'viewports' => $views];
            }
        }
        ksort($shown);
        static::assertSame(['N5A1', 'N5A3', 'N5A4'], array_column($shown, 'number'));
        static::assertEquals($shown, array_map(static fn (array $item): array => ['number' => $item['number'], 'viewports' => $item['viewports']], $answer['items']));
        static::assertSame([], array_filter(array_count_values($cells), static fn (int $count): bool => $count > 1), 'Overlapping cells');

        // The preview in the shop shows the same, also for views that are not stored
        $output = fn (int $emotionId): array => array_map(static fn (Element $element): array => [
            $element->getId() < 0 ? $element->getData()->get('product')->getNumber() : null,
            array_map(static fn (ElementViewport $place): array => [$place->getAlias(), $place->getStartRow(), $place->getStartCol(), $place->getEndRow(), $place->getEndCol(), $place->getVisible()], $element->getViewports()),
        ], array_values($this->getContainer()->get(EmotionServiceInterface::class)->getList([$emotionId], $context)[$emotionId]->getElements()));
        $this->getContainer()->get('models')->clear();
        $previewId = $this->requestJson(200, 'POST', '/v1/emotions/' . $id . '/preview', [])['previewId'];
        static::assertEquals($output($id), $output($previewId));
    }

    public function testNamesMissingSources(): void
    {
        $this->signIn();
        $sources = [['type' => 'stream', 'streamId' => 987654321], ['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $this->sortingId], ['type' => 'category', 'categoryId' => null, 'sortingId' => null]];
        $answer = $this->requestJson(200, 'POST', self::PATH, $this->body(['rows' => 1, 'sources' => $sources], []));
        static::assertSame([4, [['state' => 'missing'], ['state' => 'ok'], ['state' => 'ok']]], [$answer['placed'], $answer['sources']]);
        $answer = $this->requestJson(200, 'POST', self::PATH, $this->body(['active' => false]));
        static::assertSame([4, 0, [], [['state' => 'unused']]], [$answer['slots'], $answer['placed'], $answer['items'], $answer['sources']]);
        $problem = $this->requestJson(422, 'POST', self::PATH, $this->body(['sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => 987654321]]]));
        static::assertSame(['autofill.sources.0.sortingId'], array_column($problem['errors'], 'field'));
    }

    public function testWithoutAShopTheCategoriesDecide(): void
    {
        $this->signIn();
        // A source of its own: without categories there is none "of the shopping world"
        $body = ['shopId' => null] + $this->body(['sources' => [['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $this->sortingId]]]);
        $this->connection->insert('s_categories', ['parent' => 1, 'path' => null, 'description' => 'N5 subshop', 'active' => 1]);
        $rootId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_categories', ['parent' => $rootId, 'path' => '|' . $rootId . '|', 'description' => 'N5 child', 'active' => 1]);
        $childId = (int) $this->connection->lastInsertId();
        static::assertSame(1, $this->requestJson(200, 'POST', self::PATH, ['categoryIds' => [$childId]] + $body)['shopId'], 'No shop has the category: the default shop');

        $this->connection->update('s_core_shops', ['active' => 1, 'main_id' => null, 'host' => 'n5-sub.example.com', 'category_id' => $rootId], ['id' => 2]);
        foreach ([[[$childId], 2], [[$rootId], 2], [[$childId, $this->categoryId], 1], [[], 1]] as [$categoryIds, $shopId]) {
            static::assertSame($shopId, $this->requestJson(200, 'POST', self::PATH, ['categoryIds' => $categoryIds] + $body)['shopId'], implode(', ', $categoryIds));
        }
        static::assertSame(1, $this->requestJson(200, 'POST', self::PATH, ['shopId' => 1, 'categoryIds' => [$childId]] + $body)['shopId'], 'The chosen shop applies');
    }

    public function testAStreamNeedsItsPrivilege(): void
    {
        $body = $this->body(['sources' => [['type' => 'stream', 'streamId' => 1]]]);
        $this->signInWithPrivileges(['emotion' => ['read']]);
        $this->requestJson(403, 'POST', self::PATH, $body);
        $this->signInWithPrivileges(['emotion' => ['read'], 'productstream' => ['read']]);
        $this->requestJson(200, 'POST', self::PATH, $body);
    }

    public function testChecksTheRequest(): void
    {
        $this->signIn();
        static::assertSame([['field' => 'shopId', 'code' => 'option']], $this->requestJson(422, 'POST', self::PATH, ['shopId' => 987654321] + $this->body())['errors']);
        static::assertSame([['field' => 'customerGroupKey', 'code' => 'option']], $this->requestJson(422, 'POST', self::PATH, ['customerGroupKey' => 'N5?'] + $this->body())['errors']);
        static::assertSame([['field' => 'autofill.active', 'code' => 'unsupported']], $this->requestJson(422, 'POST', self::PATH, ['mode' => 'masonry'] + $this->body())['errors']);
    }

    /**
     * @param array{int, int, int, int}                     $position start row, start column, end row, end column
     * @param array<string, array{int, int, int, int, int}> $views    the same and whether it is visible
     * @param array<string, string>                         $values   by field name
     */
    private function addElement(int $emotionId, string $type, array $position, array $views, array $values = []): void
    {
        $names = ['start_row', 'start_col', 'end_row', 'end_col'];
        $componentId = (int) $this->connection->fetchOne('SELECT id FROM s_library_component WHERE x_type = ?', [$type]);
        $this->connection->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => $componentId] + array_combine($names, $position));
        $id = (int) $this->connection->lastInsertId();
        foreach ($views as $view => $place) {
            $this->connection->insert('s_emotion_element_viewports', ['elementID' => $id, 'emotionID' => $emotionId, 'alias' => $view] + array_combine([...$names, 'visible'], $place));
        }
        foreach ($values as $name => $value) {
            $fieldId = (int) $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]);
            $this->connection->insert('s_emotion_element_value', ['emotionID' => $emotionId, 'elementID' => $id, 'componentID' => $componentId, 'fieldID' => $fieldId, 'value' => $value]);
        }
    }

    /**
     * Four columns, two rows, the first one occupied except on phones.
     *
     * @param array<string, mixed>            $autofill
     * @param list<array<string, mixed>>|null $elements
     *
     * @return array<string, mixed>
     */
    private function body(array $autofill = [], ?array $elements = null): array
    {
        return [
            'cols' => 4,
            'mode' => 'fluid',
            'devices' => [0, 1, 2, 3, 4],
            'categoryIds' => [$this->categoryId],
            'autofill' => $autofill + [
                'active' => true, 'rows' => 2, 'tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]),
                'sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => $this->sortingId]],
                'onlyAvailable' => false, 'imageOnly' => false, 'noBorder' => false, 'loadMore' => false,
            ],
            'elements' => $elements ?? [['position' => ['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4], 'viewports' => ['xs' => ['visible' => false], 's' => ['startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'visible' => true]]]],
            'shopId' => 1,
        ];
    }
}
