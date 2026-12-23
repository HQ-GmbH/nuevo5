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
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Sorting\ProductNameSorting;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Copies of shopping worlds, translations of their elements and the settings for automatically filled areas in the
 * Admin API (docs/admin-api/emotions.md).
 */
class EmotionCopyApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;

    private const BANNER = 'emotion-components-banner';
    private const TEXT = 'emotion-components-html-element';

    private int $categoryId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent > 1 ORDER BY id LIMIT 1');
    }

    protected function tearDown(): void
    {
        // Writing SEO addresses registers other shops
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testCopiesEverythingButIsInactive(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => str_repeat('ä', 255), 'userID' => 987, 'customer_stream_ids' => '', 'device' => '0,4', 'position' => 7, 'autofill' => '{"version":2,"later":1}', 'create_date' => null]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->connection->insert('s_emotion_attributes', ['emotionID' => $id]);
        // On the same place: only their ids tell them apart
        $elements = [
            $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => 'A', 'cms_title' => null], ['xs' => 1, 'xl' => 0]),
            $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => 'B'], ['xl' => 1]),
            $this->element($id, self::BANNER, [2, 1, 2, 4], ['file' => 'media/image/missing-n5.jpg', 'bannerMapping' => ''], ['n5-wide' => 1]),
        ];
        // As the Ext JS module leaves its copies
        $this->connection->update('s_emotion_element_viewports', ['emotionID' => 987], ['elementID' => $elements[0]]);
        $this->connection->insert('s_emotion_element_value', ['emotionID' => $id, 'elementID' => $elements[1], 'componentID' => 2, 'fieldID' => 987654, 'value' => 'x']);
        $translation = $this->getContainer()->get('translation');
        $translation->write(2, 'emotion', $id, ['name' => 'World', 'plugin' => 'x']);
        $translation->write(2, 's_emotion_attributes', $id, ['__attribute_n5' => 'x']);
        foreach (['First', 'Second'] as $index => $text) {
            $translation->write(2, 'emotionElement', $elements[$index], ['text' => $text, 'plugin' => $index]);
        }
        $before = $this->row($id);

        $copy = $this->requestJson(201, 'POST', '/v1/emotions/' . $id . '/duplicate', []);
        static::assertSame($before, $this->row($id));
        static::assertSame([false, str_repeat('ä', 247) . ' (Kopie)', [0, 4], [$this->categoryId], []], [$copy['settings']['active'], $copy['settings']['name'], $copy['settings']['devices'], $copy['settings']['categoryIds'], $copy['created']]);
        static::assertContains(['code' => 'stream_list_empty'], $copy['warnings']);
        $row = $this->row($copy['id']);
        $own = array_flip(['id', 'name', 'active', 'userID', 'create_date', 'modified']);
        static::assertEquals(array_diff_key($before, $own), array_diff_key($row, $own));
        static::assertSame('{"version":2,"later":1}', $row['autofill']);
        static::assertNotNull($row['create_date']);
        static::assertSame((int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'"), (int) $row['userID']);

        static::assertSame(['A', 'B', null], array_map(static fn (array $element): ?string => array_column($element['values'], 'value', 'name')['text'] ?? null, $copy['elements']));
        [$first, $second, $banner] = array_column($copy['elements'], 'id');
        static::assertSame([], array_intersect($elements, [$first, $second, $banner]));
        static::assertSame([false, true], [$copy['elements'][0]['viewports']['xl']['visible'], $copy['elements'][0]['viewports']['xs']['visible']]);
        static::assertSame(['n5-wide'], array_keys($copy['elements'][2]['viewports']));
        static::assertSame([0, 1, 0], array_column($copy['elements'], 'unknownValues'));
        static::assertSame('[]', $this->connection->fetchOne("SELECT v.value FROM s_emotion_element_value v JOIN s_library_component_field f ON f.id = v.fieldID AND f.name = 'bannerMapping' WHERE v.elementID = ?", [$banner]));
        foreach (['s_emotion_element_viewports', 's_emotion_element_value'] as $table) {
            static::assertSame([$copy['id']], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT emotionID FROM ' . $table . ' WHERE elementID IN (?, ?, ?)', [$first, $second, $banner])));
        }
        static::assertSame(['text' => 'First', 'plugin' => 0], $translation->read(2, 'emotionElement', $first));
        static::assertSame(['text' => 'Second', 'plugin' => 1], $translation->read(2, 'emotionElement', $second));
        static::assertSame(['name' => 'World', 'plugin' => 'x'], $translation->read(2, 'emotion', $copy['id']));
        static::assertSame(['__attribute_n5' => 'x'], $translation->read(2, 's_emotion_attributes', $copy['id']));
        static::assertSame('1', (string) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_attributes WHERE emotionID = ?', [$copy['id']]));
    }

    public function testNameAndViewsOfTheCopy(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 World', 'device' => '0,1,2,3,4']);
        $path = '/v1/emotions/' . $id . '/duplicate';
        $copy = $this->requestJson(201, 'POST', $path, ['name' => ' Phone ', 'devices' => [4, 3]]);
        static::assertSame(['Phone', [3, 4]], [$copy['settings']['name'], $copy['settings']['devices']]);
        static::assertSame('N5 World', $this->requestJson(201, 'POST', $path, ['name' => 'N5 World'])['settings']['name']);
        $worlds = $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion');
        static::assertSame(
            [['field' => 'active', 'code' => 'unknown'], ['field' => 'devices', 'code' => 'option'], ['field' => 'name', 'code' => 'required']],
            $this->requestJson(422, 'POST', $path, ['name' => '', 'devices' => [9], 'active' => true])['errors']
        );
        $this->requestJson(404, 'POST', '/v1/emotions/987654321/duplicate', []);
        $this->requestJson(404, 'POST', '/v1/emotions/' . $this->emotion(['preview_id' => $id]) . '/duplicate', []);
        static::assertSame((int) $worlds + 1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion'));
    }

    public function testACopyDoesNotAppearInMoreShops(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => 987654]);
        // Its only shop was deleted; without any the shopping world would be in all shops
        $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => 987654]);
        $copy = $this->requestJson(201, 'POST', '/v1/emotions/' . $id . '/duplicate', []);
        static::assertSame([[$this->categoryId, 987654], [987654]], [$copy['settings']['categoryIds'], $copy['settings']['shopIds']]);
        foreach (['s_emotion_categories' => 2, 's_emotion_shops' => 1] as $table => $rows) {
            static::assertSame($rows, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE emotion_id = ?', [$copy['id']]));
        }
    }

    public function testCopiesOfLandingPagesBelongToTheMaster(): void
    {
        $this->signIn();
        $master = $this->emotion(['name' => 'N5 Master', 'is_landingpage' => 1]);
        $this->connection->insert('s_emotion_shops', ['emotion_id' => $master, 'shop_id' => 1]);
        $child = $this->requestJson(201, 'POST', '/v1/emotions/' . $master . '/duplicate', ['devices' => [4]]);
        static::assertSame([$master, [1]], [$child['settings']['parentId'], $child['settings']['shopIds']]);
        static::assertSame($master, $this->requestJson(201, 'POST', '/v1/emotions/' . $child['id'] . '/duplicate', [])['settings']['parentId']);
        static::assertCount(2, $this->requestJson(200, 'GET', '/v1/emotions/' . $master)['children']);
    }

    public function testTranslatesAnElement(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $element = $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => 'Original']);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $path = '/v1/emotions/' . $id . '/elements/' . $element . '/translations/2';
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $element, ['plugin' => 'x']);

        $read = $this->requestJson(200, 'GET', $path);
        static::assertSame(2, $read['shopId']);
        $fields = array_column($read['fields'], null, 'name');
        static::assertEqualsCanonicalizing(['text', 'cms_title'], array_keys($fields));
        static::assertSame([null, 'Original', null], [$fields['text']['value'], $fields['text']['original'], $fields['text']['inherited']]);

        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $read['changed'], 'values' => ['text' => '<p>Text</p>', 'cms_title' => 'Title']]);
        static::assertSame(['<p>Text</p>', 'Title'], [array_column($saved['fields'], 'value', 'name')['text'], array_column($saved['fields'], 'value', 'name')['cms_title']]);
        static::assertSame(['plugin' => 'x', 'text' => '<p>Text</p>', 'cms_title' => 'Title'], $this->getContainer()->get('translation')->read(2, 'emotionElement', $element));
        // The shop needs a row for the title; an open editor sees no change
        static::assertSame([$id . '|', $id . '|Original'], $this->connection->fetchFirstColumn("SELECT CONCAT(emotionID, '|', value) FROM s_emotion_element_value WHERE elementID = ? ORDER BY value", [$element]));
        static::assertSame($emotion['changed'], $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['changed']);

        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $read['changed'], 'values' => ['text' => 'Other']])['code']);
        $this->requestJson(400, 'PUT', $path, ['values' => ['text' => 'Other']]);
        $forced = $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'values' => ['text' => null]]);
        static::assertSame([null, 'Title'], [array_column($forced['fields'], 'value', 'name')['text'], array_column($forced['fields'], 'value', 'name')['cms_title']]);

        // A stored "false" is read as an empty text and hides the original in the shop: sending what was read must not change that
        $stored = ['text' => false, 'cms_title' => 'Title'];
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $element, $stored);
        $read = $this->requestJson(200, 'GET', $path);
        $same = $this->requestJson(200, 'PUT', $path, ['changed' => $read['changed'], 'values' => array_column($read['fields'], 'value', 'name')]);
        static::assertSame($read['changed'], $same['changed']);
        static::assertSame($stored, $this->getContainer()->get('translation')->read(2, 'emotionElement', $element));
        $this->requestJson(200, 'PUT', $path, ['changed' => $same['changed'], 'values' => ['text' => null]]);
        static::assertSame(['cms_title' => 'Title'], $this->getContainer()->get('translation')->read(2, 'emotionElement', $element));

        // The last field removes the row
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $element, ['text' => 'x']);
        $read = $this->requestJson(200, 'GET', $path);
        static::assertNull($this->requestJson(200, 'PUT', $path, ['changed' => $read['changed'], 'values' => ['text' => ' ']])['changed']);
        static::assertFalse($this->connection->fetchOne("SELECT id FROM s_core_translations WHERE objecttype = 'emotionElement' AND objectkey = ?", [$element]));
    }

    public function testTranslationsAreCheckedAndInherited(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $element = $this->element($id, self::BANNER, [1, 1, 1, 4], ['link' => '/a']);
        $path = '/v1/emotions/' . $id . '/elements/' . $element . '/translations/';
        static::assertSame([['field' => 'shopId', 'code' => 'default_shop']], $this->requestJson(422, 'GET', $path . '1')['errors']);
        static::assertSame([['field' => 'shopId', 'code' => 'default_shop']], $this->requestJson(422, 'PUT', $path . '1', ['changed' => null])['errors']);
        $this->requestJson(404, 'GET', $path . '987654');
        $this->requestJson(404, 'GET', '/v1/emotions/' . $this->emotion([]) . '/elements/' . $element . '/translations/2');
        $preview = $this->emotion(['preview_id' => $id]);
        $this->requestJson(404, 'GET', '/v1/emotions/' . $preview . '/elements/' . $this->element($preview, self::TEXT, [1, 1, 1, 1], ['text' => 'x']) . '/translations/2');

        static::assertSame([
            ['field' => 'shop', 'code' => 'unknown'],
            ['field' => 'values.bannerMapping', 'code' => 'unknown'],
            ['field' => 'values.link', 'code' => 'type'],
            ['field' => 'values.title', 'code' => 'characters'],
        ], $this->requestJson(422, 'PUT', $path . '2', ['changed' => null, 'shop' => 2, 'values' => ['bannerMapping' => 'x', 'link' => 5, 'title' => "\u{1F600}"]])['errors']);

        $this->connection->executeStatement('INSERT INTO s_core_shops (main_id, name, position, category_id, locale_id, currency_id, customer_group_id, fallback_id, customer_scope, `default`, active) SELECT 1, \'N5\', 9, category_id, locale_id, currency_id, customer_group_id, 2, 0, 0, 1 FROM s_core_shops WHERE id = 2');
        $shopId = (int) $this->connection->lastInsertId();
        $this->requestJson(200, 'PUT', $path . '2', ['changed' => null, 'values' => ['link' => '/en']]);
        $link = array_column($this->requestJson(200, 'GET', $path . $shopId)['fields'], null, 'name')['link'];
        static::assertSame([null, '/a', '/en'], [$link['value'], $link['original'], $link['inherited']]);
    }

    public function testSavesTheSettingsOfFreeAreas(): void
    {
        $this->signIn();
        $id = $this->emotion(['autofill' => '{"version":2,"later":1}']);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $path = '/v1/emotions/' . $id;
        $emotion = $this->requestJson(200, 'GET', $path);
        static::assertNull($emotion['autofill']);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $emotion['changed'], 'autofill' => null]);
        static::assertSame([$emotion['changed'], '{"version":2,"later":1}'], [$saved['changed'], $this->row($id)['autofill']]);

        $streamId = $this->stream();
        $autofill = self::autofill([['type' => 'stream', 'streamId' => $streamId], ['type' => 'category', 'categoryId' => null, 'sortingId' => null]]);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $saved['changed'], 'autofill' => $autofill]);
        static::assertEquals($autofill, $saved['autofill']);
        $text = $this->row($id)['autofill'];
        static::assertStringContainsString('"streamId":' . $streamId . '}', (string) $text);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $emotion['changed'], 'autofill' => null])['code']);

        // The stream is gone: the same settings stay valid, new sources must exist
        $this->connection->delete('s_product_streams', ['id' => $streamId]);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $saved['changed'], 'autofill' => ['rows' => 5] + $autofill]);
        static::assertSame(5, $saved['autofill']['rows']);
        $missing = self::autofill([['type' => 'stream', 'streamId' => $streamId], ['type' => 'stream', 'streamId' => 987654]]);
        static::assertSame([['field' => 'autofill.sources.1.streamId', 'code' => 'not_found']], $this->requestJson(422, 'PUT', $path, ['changed' => $saved['changed'], 'autofill' => $missing])['errors']);
        // Checked against the grid as it will be
        static::assertContains(['field' => 'autofill.tiles.xl.cols', 'code' => 'max'], $this->requestJson(422, 'PUT', $path, [
            'changed' => $saved['changed'], 'settings' => ['cols' => 2], 'autofill' => ['tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 3, 'rows' => 1])] + $autofill,
        ])['errors']);

        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $saved['changed'], 'autofill' => null]);
        static::assertSame([null, null], [$saved['autofill'], $this->row($id)['autofill']]);

        $created = $this->requestJson(201, 'POST', '/v1/emotions', ['settings' => ['name' => 'N5', 'categoryIds' => [$this->categoryId]], 'autofill' => self::autofill([['type' => 'category', 'categoryId' => null, 'sortingId' => null]])]);
        static::assertTrue($created['autofill']['active']);
    }

    public function testANewStreamNeedsItsPrivilege(): void
    {
        $id = $this->emotion([]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $body = ['changed' => null, 'force' => true, 'autofill' => self::autofill([['type' => 'stream', 'streamId' => $this->stream()]])];
        $this->signInWithPrivileges(['emotion' => ['read', 'update']]);
        static::assertSame([['field' => 'autofill.sources.0.streamId', 'code' => 'forbidden']], $this->requestJson(422, 'PUT', '/v1/emotions/' . $id, $body)['errors']);
        $this->signInWithPrivileges(['emotion' => ['read', 'update'], 'productstream' => ['read']]);
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, $body);
        // Others can still save it
        $this->signInWithPrivileges(['emotion' => ['read', 'update']]);
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['autofill' => ['rows' => 2] + $body['autofill']] + $body);
    }

    public function testStreamsStayWithoutTheirPrivilege(): void
    {
        $streamId = $this->stream();
        $id = $this->emotion(['autofill' => AutofillConfig::fromArray(self::autofill([['type' => 'stream', 'streamId' => $streamId]]))->toJson()]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->element($id, 'emotion-components-article-slider', [1, 1, 1, 4], ['article_slider_type' => 'product_stream', 'article_slider_stream' => (string) $streamId, 'article_slider_title' => 'Old']);
        $stored = fn (): array => $this->connection->fetchAllKeyValue('SELECT f.name, v.value FROM s_emotion_element_value v JOIN s_library_component_field f ON f.id = v.fieldID JOIN s_emotion_element l ON l.id = v.elementID WHERE l.emotionID = ? ORDER BY f.name', [$id]);
        $before = $stored();

        $this->signInWithPrivileges(['emotion' => ['read', 'update']]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $send = ['changed' => $emotion['changed'], 'settings' => $emotion['settings'], 'autofill' => $emotion['autofill'], 'elements' => $emotion['elements']];
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, $send);
        static::assertSame($before, $stored());
        foreach ($send['elements'][0]['values'] as &$value) {
            $value['value'] = $value['name'] === 'article_slider_title' ? 'New' : $value['value'];
        }
        unset($value);
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['force' => true] + $send);
        static::assertEquals(['article_slider_title' => 'New'] + $before, $stored());
        static::assertSame($streamId, $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['autofill']['sources'][0]['streamId']);
    }

    public function testSourcesOfFreeAreasCannotBeDeleted(): void
    {
        $this->signIn();
        $streamId = $this->stream();
        $this->connection->insert('s_search_custom_sorting', [
            'label' => 'N5', 'active' => 1, 'display_in_categories' => 0, 'position' => 9999, 'sortings' => json_encode([ProductNameSorting::class => ['direction' => 'ASC']], \JSON_THROW_ON_ERROR),
        ]);
        $sortingId = (int) $this->connection->lastInsertId();
        $sources = [['type' => 'stream', 'streamId' => $streamId], ['type' => 'category', 'categoryId' => $this->categoryId, 'sortingId' => $sortingId]];
        $stored = AutofillConfig::fromArray(self::autofill($sources))->toJson();
        $id = $this->emotion(['name' => 'N5 Filled', 'autofill' => $stored]);
        // Also shows the stream in a slider: counted once
        $this->element($id, 'emotion-components-article-slider', [1, 1, 1, 4], ['article_slider_stream' => (string) $streamId]);
        $this->emotion(['preview_id' => $id, 'autofill' => $stored]);
        // Longer numbers are other records
        $this->emotion(['autofill' => AutofillConfig::fromArray(self::autofill([['type' => 'stream', 'streamId' => $streamId * 10], ['type' => 'category', 'categoryId' => $this->categoryId * 10, 'sortingId' => $sortingId * 10]]))->toJson()]);

        $parentId = (int) $this->connection->fetchOne('SELECT parent FROM s_categories WHERE id = ?', [$this->categoryId]);
        foreach (['product-stream' => $streamId, 'category' => $this->categoryId, 'sorting' => $sortingId] as $type => $recordId) {
            static::assertSame([[1, [$id]]], $this->blockingEmotions($type, $recordId), $type);
        }
        static::assertSame([[1, [$id]]], $this->blockingEmotions('category', $parentId));
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/product-streams/' . $streamId . '?force=1')['code']);
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/search-sortings/' . $sortingId . '?force=1')['code']);
    }

    public function testRenewsThePagesOfTheShop(): void
    {
        $this->signIn();
        $streamId = $this->stream();
        $filled = $this->emotion(['autofill' => AutofillConfig::fromArray(self::autofill([['type' => 'stream', 'streamId' => $streamId]]))->toJson()]);
        $slider = $this->emotion([]);
        $element = $this->element($slider, 'emotion-components-article-slider', [1, 1, 1, 4], ['article_slider_stream' => (string) $streamId]);
        // As the Ext JS module leaves its copies
        $this->connection->update('s_emotion_element_value', ['emotionID' => 987], ['elementID' => $element]);
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PUT', '/v1/product-streams/' . $streamId, ['changed' => null, 'force' => true, 'name' => 'N5 renamed']));
        static::assertSame([], array_diff(['e' . $filled, 'e' . $slider], $renewed));
        static::assertNotContains('e987', $renewed);

        $master = $this->emotion(['is_landingpage' => 1]);
        $child = $this->emotion(['is_landingpage' => 1, 'parent_id' => $master]);
        $path = '/v1/emotions/' . $child . '/elements/' . $this->element($child, self::TEXT, [1, 1, 1, 4], ['text' => 'x']) . '/translations/2';
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PUT', $path, ['changed' => null, 'values' => ['text' => 'y']]));
        static::assertEqualsCanonicalizing(['e' . $child, 'e' . $master], $renewed);
    }

    public function testAnEmptyListOfStreamsIsNamedAndCanBeRemoved(): void
    {
        $this->signIn();
        $id = $this->emotion(['customer_stream_ids' => '']);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        // Known before anyone saves
        static::assertContains(['code' => 'stream_list_empty'], $emotion['warnings']);
        $saved = $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['changed' => $emotion['changed'], 'settings' => ['customerStreamIds' => []]]);
        static::assertContains(['code' => 'stream_list_empty'], $saved['warnings']);
        static::assertNotContains(['code' => 'stream_missing'], $saved['warnings']);
        static::assertSame('', $this->row($id)['customer_stream_ids']);
        $saved = $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['changed' => $saved['changed'], 'settings' => ['customerStreamIds' => null]]);
        static::assertNotContains(['code' => 'stream_list_empty'], $saved['warnings']);
        static::assertNull($this->row($id)['customer_stream_ids']);
        static::assertSame($saved['warnings'], $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['warnings']);

        $this->connection->update('s_emotion', ['customer_stream_ids' => '|987654|'], ['id' => $id]);
        static::assertContains(['code' => 'stream_missing'], $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['changed' => null, 'force' => true])['warnings']);
    }

    /**
     * @return list<array{int, list<int>}> number and examples of the shopping worlds that prevent deleting
     */
    private function blockingEmotions(string $type, int $id): array
    {
        $found = [];
        foreach ($this->requestJson(200, 'GET', '/v1/usages/' . $type . '?ids[]=' . $id)['data'][0]['usages'] as $usage) {
            if ($usage['type'] === 'emotion' && $usage['effect'] === 'blocks') {
                $found[] = [$usage['count'], array_map(intval(...), array_column($usage['examples'], 'id'))];
            }
        }

        return $found;
    }

    private function stream(): int
    {
        $this->connection->insert('s_product_streams', ['name' => 'N5', 'type' => 2]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @param list<array<string, mixed>> $sources
     *
     * @return array<string, mixed>
     */
    private static function autofill(array $sources): array
    {
        return [
            'active' => true, 'rows' => 3, 'tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]), 'sources' => $sources,
            'onlyAvailable' => false, 'imageOnly' => false, 'noBorder' => false, 'loadMore' => false,
        ];
    }
}
