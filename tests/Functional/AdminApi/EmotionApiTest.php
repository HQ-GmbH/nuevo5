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
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Whole shopping worlds, their elements and the choices of the forms in the Admin API (docs/backend/emotions.md).
 */
class EmotionApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('emotions');
    }

    public function testReadsAWholeShoppingWorld(): void
    {
        $this->signIn();
        $categoryId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_categories WHERE parent IS NOT NULL');
        $id = $this->emotion(['name' => 'N5 World', 'device' => '0,4', 'customer_stream_ids' => '|7|3|', 'valid_from' => '2026-12-01 08:00:00', 'cols' => 6]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $categoryId]);
        $medium = $this->connection->fetchAssociative("SELECT id, path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        static::assertIsArray($medium);

        $second = $this->element($id, 'emotion-components-html-element', [2, 1, 2, 6], ['text' => "<p>{\$a}</p>\r\n", 'cms_title' => null]);
        $first = $this->element($id, 'emotion-components-banner', [1, 2, 1, 3], ['file' => $medium['path'], 'bannerMapping' => '[{"x":1,"extra":{"a":[]}}]', 'link' => 'media/image/missing-n5.jpg'], ['xs' => 0, 'xl' => 1]);
        // The number of the shopping world at the children can be outdated, the shop goes by the element
        $this->connection->update('s_emotion_element_value', ['emotionID' => 987654], ['elementID' => $second]);
        $this->connection->insert('s_emotion_element_value', ['emotionID' => $id, 'elementID' => $second, 'componentID' => 1, 'fieldID' => 987654, 'value' => 'x']);
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $second, ['cms_title' => 'Title']);

        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        static::assertSame(['N5 World', 6, [0, 4], [7, 3], [], [$categoryId], [], 'only_start', null], array_map(
            static fn (string $name): mixed => $emotion['settings'][$name],
            ['name', 'cols', 'devices', 'customerStreamIds', 'replacementIds', 'categoryIds', 'shopIds', 'listingVisibility', 'validTo']
        ));
        static::assertSame(date(\DATE_ATOM, (int) strtotime('2026-12-01 08:00:00')), $emotion['settings']['validFrom']);
        static::assertSame([], $emotion['addresses']);
        static::assertSame([$first, $second], array_column($emotion['elements'], 'id'));
        [$banner, $text] = $emotion['elements'];
        static::assertSame('emotion-components-banner', $banner['xType']);
        static::assertSame(['startRow' => 1, 'startCol' => 2, 'endRow' => 1, 'endCol' => 3], $banner['position']);
        static::assertSame([false, true], [$banner['viewports']['xs']['visible'], $banner['viewports']['xl']['visible']]);
        static::assertSame(['file' => $medium['path'], 'bannerMapping' => [['x' => 1, 'extra' => ['a' => []]]], 'link' => 'media/image/missing-n5.jpg'], array_column($banner['values'], 'value', 'name'));
        static::assertSame(['text' => "<p>{\$a}</p>\r\n", 'cms_title' => null], array_column($text['values'], 'value', 'name'));
        static::assertSame([[], 1, [2]], [$text['viewports'], $text['unknownValues'], $text['translatedShopIds']]);
        static::assertSame([$medium['path']], array_keys($emotion['media']));
        static::assertSame((int) $medium['id'], $emotion['media'][$medium['path']]['id']);

        // The same state has the same value, a change in the Ext JS module another one
        static::assertSame($emotion['changed'], $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['changed']);
        $this->connection->update('s_emotion_element_value', ['value' => 'other'], ['elementID' => $second, 'fieldID' => 987654]);
        static::assertNotSame($emotion['changed'], $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['changed']);
    }

    public function testPreviewCopiesAreNotFound(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 Original']);
        $this->requestJson(404, 'GET', '/v1/emotions/' . $this->emotion(['name' => 'N5 Preview', 'preview_id' => $id]));
        $this->requestJson(404, 'GET', '/v1/emotions/987654321');
    }

    public function testLandingPagesHaveTheAddressesOfTheirMaster(): void
    {
        $this->signIn();
        $master = $this->emotion(['name' => 'N5 Landing', 'is_landingpage' => 1]);
        $child = $this->emotion(['name' => 'N5 Phone', 'is_landingpage' => 1, 'parent_id' => $master, 'device' => '3,4']);
        static::assertSame([['id' => $child, 'name' => 'N5 Phone', 'devices' => [3, 4], 'active' => true]], $this->requestJson(200, 'GET', '/v1/emotions/' . $master)['children']);
        // Without a shop it is nowhere
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/emotions/' . $master)['addresses']);

        $this->connection->insert('s_emotion_shops', ['emotion_id' => $master, 'shop_id' => 1]);
        foreach ([$master, $child] as $id) {
            $addresses = $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['addresses'];
            static::assertSame([1], array_column($addresses, 'shopId'));
            static::assertStringEndsWith('/campaign/index/emotionId/' . $master, $addresses[0]['url']);
        }
        $this->connection->update('s_emotion', ['active' => 0], ['id' => $master]);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/emotions/' . $child)['addresses']);
    }

    public function testFormOptions(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/emotions/form-options');
        static::assertSame(['fluid', 'resize', 'rows'], $options['modes']);
        static::assertSame([0, 1, 2, 3, 4], array_column($options['devices'], 'id'));
        static::assertSame(1, $options['templates'][0]['id']);
        $sortings = $this->connection->fetchAllAssociative("SELECT id, sortings FROM s_search_custom_sorting WHERE sortings NOT LIKE '%ManualSorting%' ORDER BY position, id");
        static::assertNotSame([], $sortings);
        static::assertSame(['id', 'name', 'active', 'random'], array_keys($options['sortings'][0]));
        static::assertSame(array_map(\intval(...), array_column($sortings, 'id')), array_column($options['sortings'], 'id'));
        static::assertSame(array_map(static fn (array $row): bool => str_contains((string) $row['sortings'], 'RandomSorting'), $sortings), array_column($options['sortings'], 'random'));
        static::assertFalse($options['defaults']['active']);
        static::assertSame([], $options['attributes']['unsupported']);
    }

    /**
     * Fields a migration adds to the elements of the core must have a form as well.
     */
    public function testElementsOfTheCoreHaveFormsAndLabels(): void
    {
        $this->signIn();
        $components = array_column($this->requestJson(200, 'GET', '/v1/emotions/components')['data'], null, 'xType');
        static::assertArrayHasKey('emotion-components-content-type', $components);
        foreach ($components as $xType => $component) {
            if ($component['plugin'] !== null) {
                continue;
            }
            static::assertNotSame('', $component['name']);
            foreach ($component['fields'] as $field) {
                static::assertNotNull($field['form'], $xType . ' ' . $field['name']);
                static::assertNotSame('', $field['form']['label']);
            }
        }
        $youtube = array_column($components['emotion-components-youtube']['fields'], 'form', 'name');
        static::assertFalse($youtube['preview_image']['required']);
        static::assertArrayHasKey('load_video_on_confirmation', $youtube);
    }

    /**
     * An element of an inactive plugin can still be part of a shopping world.
     */
    public function testElementsOfPlugins(): void
    {
        $this->signIn();
        $plugin = $this->connection->fetchAssociative('SELECT id, name, label FROM s_core_plugins ORDER BY id LIMIT 1');
        static::assertIsArray($plugin);
        $pluginId = (int) $plugin['id'];
        $this->connection->update('s_core_plugins', ['active' => 0], ['id' => $pluginId]);
        $this->connection->insert('s_library_component', ['name' => 'N5 Element', 'x_type' => 'n5-element', 'description' => '', 'template' => 'n5', 'cls' => 'n5', 'pluginID' => $pluginId]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_library_component_field', ['componentID' => $id, 'name' => 'tree', 'x_type' => 'n5-tree', 'value_type' => '', 'field_label' => 'N5 Tree', 'support_text' => '', 'help_title' => '', 'help_text' => '<b>Help</b>', 'store' => '', 'display_field' => '', 'value_field' => '', 'default_value' => '', 'allow_blank' => 0]);

        $component = array_column($this->requestJson(200, 'GET', '/v1/emotions/components')['data'], null, 'xType')['n5-element'];
        static::assertSame(['N5 Element', ['name' => $plugin['name'], 'label' => $plugin['label'], 'active' => false]], [$component['name'], $component['plugin']]);
        static::assertSame(['N5 Tree', true, null, 'unknown_type'], [$component['fields'][0]['label'], $component['fields'][0]['required'], $component['fields'][0]['form'], $component['fields'][0]['reason']]);
    }
}
