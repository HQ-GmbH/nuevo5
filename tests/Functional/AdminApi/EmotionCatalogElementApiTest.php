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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Elements with articles, categories, manufacturers, blog articles and entries of a content type, as their forms in the
 * new backend send them (docs/backend/emotion-elements-catalog.md).
 */
class EmotionCatalogElementApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * @return iterable<string, array{0: string, 1: array<string, string|null>, 2: array<string, string>}> x_type, stored values, change
     */
    public static function elements(): iterable
    {
        yield 'article' => ['article', ['article_type' => 'selected_article', 'article' => 'N5-GONE', 'article_category' => '987654', 'no_border' => 'true'], ['article_type' => 'random_article']];
        yield 'article slider' => ['article-slider', ['article_slider_type' => 'selected_article', 'selected_articles' => '|N5-GONE|N5-GONE2|', 'article_slider_max_number' => '', 'article_slider_scrollspeed' => '500', 'article_slider_rotatespeed' => '5000'], ['article_slider_title' => 'New']];
        yield 'category teaser' => ['category-teaser', ['image_type' => 'random_article_image', 'image' => 'media/image/gone-n5.jpg', 'category_selection' => '987654', 'blog_category' => null], ['blog_category' => '1']];
        yield 'manufacturer slider' => ['manufacturer-slider', ['manufacturer_type' => 'manufacturers_by_cat', 'manufacturer_category' => '987654', 'selected_manufacturers' => '[ {"supplierId":"987654", "name":"Gone"} ]', 'manufacturer_slider_scrollspeed' => '500', 'manufacturer_slider_rotatespeed' => '5000'], ['manufacturer_slider_title' => 'New']];
        yield 'blog' => ['blog', ['entry_amount' => ' 3', 'blog_entry_selection' => '987654'], ['entry_amount' => '4']];
        yield 'content type' => ['content-type', ['content_type' => 'n5_gone', 'mode' => '2', 'ids' => '|7|8|'], ['mode' => '0']];
    }

    /**
     * Records that are gone stay stored, also in fields the choice hides.
     *
     * @param array<string, string|null> $stored
     * @param array<string, string>      $change
     */
    #[DataProvider('elements')]
    public function testOnlyTheChangedValueIsWritten(string $name, array $stored, array $change): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $element = $this->element($id, 'emotion-components-' . $name, [1, 1, 1, 4], $stored);
        $before = $this->values($element);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $emotion = $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, array_intersect_key($emotion, ['changed' => true, 'elements' => true]));
        static::assertSame($before, $this->values($element));

        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, $this->body($emotion, $change));
        static::assertEqualsCanonicalizing($change + $before, $this->values($element));
        static::assertSame($change, array_intersect_key($this->values($element), $change));
    }

    /**
     * The classic module saved sliders without a category. They stay as they are, with a warning.
     */
    public function testOldSliderWithoutACategory(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $element = $this->element($id, 'emotion-components-article-slider', [1, 1, 1, 4], ['article_slider_type' => 'newcomer', 'article_slider_category' => '', 'article_slider_max_number' => '25', 'article_slider_scrollspeed' => '500', 'article_slider_rotatespeed' => '5000']);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $emotion['elements'][0]['position'] = ['startRow' => 2, 'startCol' => 1, 'endRow' => 2, 'endCol' => 4];
        $saved = $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, array_intersect_key($emotion, ['changed' => true, 'elements' => true]));
        $warnings = array_column($saved['warnings'], null, 'code');
        static::assertSame([[$element], ['article_slider_category']], [$warnings['value_missing']['elementIds'], $warnings['value_missing']['fields']]);

        // A new one needs it
        $new = ['id' => null, 'key' => 'new', 'position' => ['startRow' => 3, 'startCol' => 1, 'endRow' => 3, 'endCol' => 4]] + $saved['elements'][0];
        unset($new['viewports']);
        $body = ['changed' => $saved['changed'], 'elements' => [...$saved['elements'], $new]];
        static::assertSame([['field' => 'elements.1.values.article_slider_category', 'code' => 'required']], $this->requestJson(422, 'PUT', '/v1/emotions/' . $id, $body)['errors']);
    }

    /**
     * Known manufacturers keep their names and the keys of plugins, new ones must exist.
     */
    public function testManufacturers(): void
    {
        $this->signIn();
        $supplier = (int) $this->connection->fetchOne('SELECT id FROM s_articles_supplier ORDER BY id LIMIT 1');
        $id = $this->emotion([]);
        $element = $this->element($id, 'emotion-components-manufacturer-slider', [1, 1, 1, 4], ['manufacturer_type' => 'selected_manufacturers', 'selected_manufacturers' => '[{"position":"0","name":"Gone","supplierId":"987654","extra":{}}]', 'manufacturer_slider_scrollspeed' => '500', 'manufacturer_slider_rotatespeed' => '5000']);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $old = array_column($emotion['elements'][0]['values'], 'value', 'name')['selected_manufacturers'][0];
        $rows = [['position' => 0, 'name' => 'N5', 'supplierId' => $supplier], ['position' => 1] + $old];

        $errors = $this->requestJson(422, 'PUT', '/v1/emotions/' . $id, $this->body($emotion, ['selected_manufacturers' => [...$rows, ['position' => 2, 'name' => 'x', 'supplierId' => 987655]]]))['errors'];
        static::assertSame(['elements.0.values.selected_manufacturers.2.supplierId'], array_column($errors, 'field'));

        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, $this->body($emotion, ['selected_manufacturers' => $rows]));
        static::assertSame(
            '[{"position":0,"name":"N5","supplierId":' . $supplier . '},{"position":1,"name":"Gone","supplierId":"987654","extra":{}}]',
            $this->values($element)['selected_manufacturers']
        );
    }

    /**
     * The shop shows the chosen records in the order of the form and leaves out those that are gone.
     */
    public function testTheShopShowsTheChosenOrder(): void
    {
        $this->signIn();
        $numbers = $this->connection->fetchFirstColumn(
            'SELECT d.ordernumber FROM s_articles_details d INNER JOIN s_articles a ON a.main_detail_id = d.id
             WHERE a.active = 1 AND d.active = 1 AND d.laststock = 0 AND EXISTS (SELECT 1 FROM s_articles_categories_ro c WHERE c.articleID = a.id AND c.categoryID = 3)
             AND NOT EXISTS (SELECT 1 FROM s_articles_avoid_customergroups g WHERE g.articleID = a.id)
             ORDER BY d.id DESC LIMIT 3'
        );
        $suppliers = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_articles_supplier ORDER BY id DESC LIMIT 3'));
        static::assertCount(3, $numbers);
        static::assertCount(3, $suppliers);
        $speeds = static fn (string $name): array => [$name . '_scrollspeed' => '500', $name . '_rotatespeed' => '5000'];
        $rows = static fn (array $ids): array => array_map(static fn (int $index, int $id): array => ['position' => $index, 'name' => 'N5', 'supplierId' => $id], array_keys($ids), $ids);

        foreach ([$numbers, array_reverse($numbers)] as $order) {
            $list = '|' . implode('|', $order) . '|';
            static::assertSame($order, $this->shown('article-slider', $speeds('article_slider') + ['article_slider_type' => 'selected_article', 'selected_articles' => '|N5-GONE|'], ['selected_articles' => '|N5-GONE' . $list], 'products'));
            static::assertSame($order, $this->shown('article-slider', $speeds('article_slider') + ['article_slider_type' => 'selected_variant', 'selected_variants' => ''], ['selected_variants' => $list], 'products'));
        }
        foreach ([$suppliers, array_reverse($suppliers)] as $order) {
            static::assertSame($order, $this->shown('manufacturer-slider', $speeds('manufacturer_slider') + ['manufacturer_type' => 'selected_manufacturers', 'selected_manufacturers' => '[]'], ['selected_manufacturers' => $rows($order)], 'manufacturers'));
        }
    }

    /**
     * Saves a change like the designer and returns the keys of the records the shop then shows.
     *
     * @param array<string, string> $stored
     * @param array<string, mixed>  $change
     *
     * @return list<int|string>
     */
    private function shown(string $name, array $stored, array $change, string $records): array
    {
        $id = $this->emotion([]);
        $this->element($id, 'emotion-components-' . $name, [1, 1, 1, 4], $stored, ['xs' => 1, 's' => 1, 'm' => 1, 'l' => 1, 'xl' => 1]);
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, $this->body($this->requestJson(200, 'GET', '/v1/emotions/' . $id), $change));
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $elements = array_values($this->getContainer()->get(EmotionServiceInterface::class)->getList([$id], $context)[$id]->getElements());
        static::assertCount(1, $elements);

        return array_keys($elements[0]->getData()->get($records));
    }

    /**
     * Body with changed values of the only element, as the designer sends it: other values are left out.
     *
     * @param array<string, mixed> $emotion
     * @param array<string, mixed> $change  by field name
     *
     * @return array<string, mixed>
     */
    private function body(array $emotion, array $change): array
    {
        $element = $emotion['elements'][0];
        $element['values'] = [];
        foreach ($change as $name => $value) {
            $element['values'][] = ['fieldId' => $this->fieldId($element['componentId'], $name), 'name' => $name, 'value' => $value];
        }

        return ['changed' => $emotion['changed'], 'elements' => [$element]];
    }

    private function fieldId(int $componentId, string $name): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]);
    }

    /**
     * @return array<string, string|null> by field name
     */
    private function values(int $elementId): array
    {
        return $this->connection->fetchAllKeyValue('SELECT f.name, v.value FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE v.elementID = ? ORDER BY v.id', [$elementId]);
    }
}
