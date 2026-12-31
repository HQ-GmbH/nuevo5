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
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Creating and saving whole shopping worlds: what is not changed stays as it is, row by row (docs/backend/emotions.md).
 */
class EmotionSaveApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;

    private const BANNER = 'emotion-components-banner';
    private const TEXT = 'emotion-components-html-element';
    private const SLIDER = 'emotion-components-banner-slider';

    private int $categoryId;

    private int $otherCategoryId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        [$this->categoryId, $this->otherCategoryId] = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE parent IS NOT NULL ORDER BY id LIMIT 2'));
    }

    protected function tearDown(): void
    {
        // Writing SEO addresses registers other shops
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testSavingWithoutAChangeLeavesEveryRow(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $rows = $this->rows($id);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);

        $saved = $this->save($emotion);
        static::assertSame($rows, $this->rows($id));
        static::assertSame($emotion['changed'], $saved['changed']);
        static::assertNotSame($emotion['modifiedAt'], $saved['modifiedAt']);
        static::assertSame([], $saved['created']);

        // Blocks that are not sent stay as well
        $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['changed' => $emotion['changed']]);
        static::assertSame($rows, $this->rows($id));
    }

    public function testOneValueChangesOneRow(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $rows = $this->rows($id);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $text = $this->indexOf($emotion, self::TEXT);
        $emotion['elements'][$text]['values'] = $this->withValue($emotion['elements'][$text]['values'], 'text', '<p>New</p>');

        $saved = $this->save($emotion);
        static::assertNotSame($emotion['changed'], $saved['changed']);
        $after = $this->rows($id);
        $changed = array_filter($after['values'], static fn (array $row): bool => !\in_array($row, $rows['values'], true));
        static::assertSame(['<p>New</p>'], array_column($changed, 'value'));
        static::assertSame(array_column($rows['values'], 'id'), array_column($after['values'], 'id'));
        foreach (['elements', 'viewports', 'categories', 'translations'] as $table) {
            static::assertSame($rows[$table], $after[$table], $table);
        }
        static::assertSame((int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'"), (int) $after['emotion']['userID']);
    }

    /**
     * The Ext JS module writes viewports of a copy with the number of the original.
     */
    public function testACopyOfTheExtJsModuleSurvivesChangesOfTheOriginal(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $copy = $this->emotion(['name' => 'N5 Copy']);
        $element = $this->element($copy, self::TEXT, [1, 1, 1, 1], ['text' => 'Copy'], ['xs' => 1, 'xl' => 1]);
        $this->connection->update('s_emotion_element_viewports', ['emotionID' => $id], ['elementID' => $element]);
        $rows = $this->rows($copy);

        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $this->save(['elements' => []] + $emotion);
        static::assertSame($rows, $this->rows($copy));
        static::assertSame([[], [], [], []], array_map(fn (string $table): array => $this->rows($id)[$table], ['elements', 'viewports', 'values', 'translations']));
    }

    public function testUnknownElementsAreNeverCreatedAgain(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $other = $this->element($this->emotion(['name' => 'N5 Other']), self::TEXT, [1, 1, 1, 1], ['text' => 'x']);
        $rows = $this->rows($id);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $emotion['elements'][0]['id'] = $other;
        static::assertSame([['field' => 'elements.0.id', 'code' => 'unknown']], $this->errors($emotion));
        static::assertSame($rows, $this->rows($id));
    }

    public function testNamesWhoChangedItLastOnlyToThoseWhoMaySeeUsers(): void
    {
        $demo = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        $this->connection->update('s_core_auth', ['name' => 'Demo Person'], ['id' => $demo]);
        $this->signIn();
        $id = $this->emotion([]);
        $path = '/v1/emotions/' . $id;
        static::assertNull($this->requestJson(200, 'GET', $path)['modifiedBy'], 'Old rows without a user');
        $changed = $this->requestJson(200, 'GET', '/v1/emotions?filter[id]=' . $id)['data'][0]['statusChanged'];
        $this->requestJson(200, 'PATCH', $path . '/status', ['changed' => $changed, 'position' => 7]);
        static::assertSame(['name' => 'Demo Person', 'self' => true], $this->requestJson(200, 'GET', $path)['modifiedBy']);

        $this->signInWithPrivileges(['emotion' => ['read', 'update']]);
        static::assertNull($this->requestJson(200, 'GET', $path)['modifiedBy']);
        foreach (['usermanager', 'log'] as $resource) {
            $this->signInWithPrivileges(['emotion' => ['read', 'update'], $resource => ['read']]);
            static::assertSame(['name' => 'Demo Person', 'self' => false], $this->requestJson(200, 'GET', $path)['modifiedBy']);
        }

        $emotion = $this->requestJson(200, 'GET', $path);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $emotion['changed'], 'settings' => ['name' => 'N5 changed']]);
        static::assertTrue($saved['modifiedBy']['self']);
        $this->connection->update('s_emotion', ['userID' => 987654], ['id' => $id]);
        static::assertNull($this->requestJson(200, 'GET', $path)['modifiedBy'], 'Deleted user');
    }

    public function testConflict(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $this->connection->update('s_emotion', ['cell_height' => 200], ['id' => $id]);
        $body = ['changed' => $emotion['changed'], 'settings' => ['name' => 'Mine']];
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/emotions/' . $id, $body)['code']);
        $saved = $this->requestJson(200, 'PUT', '/v1/emotions/' . $id, ['force' => true] + $body);
        static::assertSame(['Mine', 200], [$saved['settings']['name'], $saved['settings']['cellHeight']]);
        $this->requestJson(400, 'PUT', '/v1/emotions/' . $id, ['settings' => []]);
        $this->requestJson(404, 'PUT', '/v1/emotions/987654321', ['changed' => null]);
        $this->requestJson(404, 'PUT', '/v1/emotions/' . $this->emotion(['preview_id' => $id]), ['changed' => null]);
    }

    public function testAnErrorInTheLastElementWritesNothing(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $rows = $this->rows($id);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $emotion['settings']['name'] = 'New';
        $emotion['elements'][] = $this->newElement(self::TEXT, [30, 1, 30, 1], ['text' => str_repeat('ä', 32768)]);
        $last = \count($emotion['elements']) - 1;
        static::assertSame([
            ['field' => 'elements.' . $last . '.values.text', 'code' => 'length'],
            ['field' => 'elements.' . $last . '.position', 'code' => 'outside'],
        ], $this->errors($emotion));
        static::assertSame($rows, $this->rows($id));
        static::assertSame([['field' => 'autofill', 'code' => 'type']], $this->errors(['autofill' => [1], 'elements' => null] + $emotion, ['elements', 'settings']));
    }

    public function testCreate(): void
    {
        $this->signIn();
        static::assertSame(
            [['field' => 'settings.name', 'code' => 'required'], ['field' => 'settings.categoryIds', 'code' => 'required']],
            $this->requestJson(422, 'POST', '/v1/emotions', [])['errors']
        );
        // Without categories there are no articles "of the shopping world"
        $autofill = [
            'active' => true, 'rows' => 2, 'tiles' => array_fill_keys(['xl', 'l', 'm', 's', 'xs'], ['cols' => 1, 'rows' => 1]), 'sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => null]],
            'onlyAvailable' => false, 'imageOnly' => false, 'noBorder' => false, 'loadMore' => false,
        ];
        static::assertEqualsCanonicalizing(
            [['field' => 'settings.categoryIds', 'code' => 'required'], ['field' => 'autofill.sources.0.categoryId', 'code' => 'required']],
            $this->requestJson(422, 'POST', '/v1/emotions', ['settings' => ['name' => 'N5 New'], 'autofill' => $autofill])['errors']
        );
        $created = $this->requestJson(201, 'POST', '/v1/emotions', [
            'settings' => ['name' => 'N5 New', 'categoryIds' => [$this->categoryId], 'validTo' => '2027-01-31'],
            'elements' => [
                ['viewports' => ['xl' => self::view([2, 1, 2, 4]), 'xs' => self::view([1, 1, 1, 4])]] + $this->newElement(self::TEXT, [1, 1, 1, 4], ['text' => 'A'], 'one'),
                $this->newElement('emotion-components-manufacturer-slider', [3, 1, 3, 4], ['manufacturer_type' => 'manufacturers_by_cat', 'manufacturer_category' => (string) $this->categoryId, 'manufacturer_slider_scrollspeed' => '500'], 'two'),
                $this->newElement('emotion-components-youtube', [4, 1, 4, 4], ['video_id' => 'abcdefghijk'], 'three'),
            ],
        ]);
        static::assertSame(['one', 'two', 'three'], array_keys($created['created']));
        static::assertSame(array_column($created['elements'], 'id'), array_values($created['created']));
        static::assertSame([false, 4, 20, 'fluid', 1], array_map(static fn (string $name): mixed => $created['settings'][$name], ['active', 'cols', 'rows', 'mode', 'templateId']));
        $rows = $this->rows($created['id']);
        static::assertSame([null, null, null], [$rows['emotion']['customer_stream_ids'], $rows['emotion']['replacement'], $rows['emotion']['preview_id']]);
        static::assertSame('2027-01-31 23:59:59', $rows['emotion']['valid_to']);
        static::assertNotNull($rows['emotion']['create_date']);
        // The templates read the views in this order
        static::assertSame(['xs', 'xl'], array_column($rows['viewports'], 'alias'));
        static::assertSame([$created['id']], array_values(array_unique(array_map(intval(...), array_column($rows['values'], 'emotionID')))));
        // One row for each field, lists never empty text, no preset "0" as a picture
        $values = array_map(static fn (array $element): array => array_column($element['values'], 'value', 'name'), $created['elements']);
        static::assertSame([], $values[1]['selected_manufacturers']);
        static::assertSame('5000', $values[1]['manufacturer_slider_rotatespeed']);
        static::assertSame('', $values[2]['preview_image']);
        static::assertCount((int) $this->connection->fetchOne("SELECT COUNT(DISTINCT f.name) FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = 'emotion-components-youtube'"), $values[2]);
        static::assertSame($created['changed'], $this->save($created)['changed']);
    }

    public function testAViewThatIsAddedStandsBetweenTheOthers(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => 'A'], ['xs' => 1, 'm' => 1, 'xl' => 1]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $before = array_column($this->rows($id)['viewports'], 'id');
        $emotion['elements'][0]['viewports']['l'] = self::view([2, 1, 2, 4]);
        $emotion['elements'][0]['viewports']['s'] = self::view([3, 1, 3, 4]);
        $saved = $this->save($emotion);
        static::assertEquals($emotion['elements'][0]['viewports'], $saved['elements'][0]['viewports']);
        $rows = $this->rows($id)['viewports'];
        static::assertSame(['xs', 's', 'm', 'l', 'xl'], array_column($rows, 'alias'));
        static::assertSame($before, \array_slice(array_column($rows, 'id'), 0, 3));
        static::assertSame($saved['changed'], $this->save($saved)['changed']);
    }

    public function testCopiesOfAnElementKeepTranslationsAndUnknownValues(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $source = $emotion['elements'][$this->indexOf($emotion, self::TEXT)];
        $banner = $emotion['elements'][$this->indexOf($emotion, self::BANNER)];
        $copy = ['id' => null, 'key' => 'copy', 'copyOf' => $source['id'], 'position' => ['startRow' => 9, 'startCol' => 1, 'endRow' => 9, 'endCol' => 4], 'viewports' => []] + $source;
        $broken = ['id' => null, 'key' => 'banner', 'copyOf' => $banner['id'], 'position' => ['startRow' => 10, 'startCol' => 1, 'endRow' => 10, 'endCol' => 4], 'viewports' => []] + $banner;
        $emotion['elements'] = [...array_filter($emotion['elements'], static fn (array $element): bool => $element['id'] !== $source['id']), $copy, $broken];

        $saved = $this->save($emotion);
        $new = array_column($saved['elements'], null, 'id')[$saved['created']['copy']];
        // Fields without a row get their preset
        static::assertSame(['text' => "<p>{\$a}</p>\r\n", 'cms_title' => '', 'needsNoStyling' => '0'], array_column($new['values'], 'value', 'name'));
        static::assertSame([1, [2]], [$new['unknownValues'], $new['translatedShopIds']]);
        static::assertSame([], $this->connection->fetchFirstColumn("SELECT id FROM s_core_translations WHERE objecttype = 'emotionElement' AND objectkey = ?", [$source['id']]));
        $area = '[{"x":1,"y":2,"width":3,"height":4,"link":"javascript:alert(1)","plugin":{}}]';
        static::assertSame($area, $this->connection->fetchOne('SELECT value FROM s_emotion_element_value WHERE elementID = ? AND fieldID = 7', [$saved['created']['banner']]));
    }

    public function testElementsOfMissingAndInactivePlugins(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $pluginId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_core_plugins');
        $this->connection->update('s_core_plugins', ['active' => 0], ['id' => $pluginId]);
        $this->connection->insert('s_library_component', ['name' => 'N5 Element', 'x_type' => 'n5-element', 'description' => '', 'template' => 'n5', 'cls' => 'n5', 'pluginID' => $pluginId]);
        $componentId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_library_component_field', ['componentID' => $componentId, 'name' => 'title', 'x_type' => 'textfield', 'value_type' => '', 'field_label' => 'Title', 'support_text' => '', 'help_title' => '', 'help_text' => '', 'store' => '', 'display_field' => '', 'value_field' => '', 'default_value' => '', 'allow_blank' => 1]);
        $element = $this->element($id, 'n5-element', [1, 1, 1, 1], ['title' => 'A']);
        $missing = $this->element($id, 'n5-element', [2, 1, 2, 1], []);
        $this->connection->update('s_emotion_element', ['componentID' => 987654], ['id' => $missing]);

        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $emotion['elements'][0]['position']['endCol'] = 2;
        $emotion['elements'][1]['position']['endCol'] = 2;
        $emotion = $this->save($emotion);
        static::assertSame([2, 2], array_column(array_column($emotion['elements'], 'position'), 'endCol'));
        $emotion['elements'][0]['values'][0]['value'] = 'B';
        $emotion['elements'][] = $this->newElement('n5-element', [3, 1, 3, 1], []);
        static::assertSame([['field' => 'elements.0.values.title', 'code' => 'readOnly'], ['field' => 'elements.2.componentId', 'code' => 'option']], $this->errors($emotion));
        static::assertSame($element, $emotion['elements'][0]['id']);
    }

    public function testListsInElements(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $medium = $this->connection->fetchAssociative("SELECT id, path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        static::assertIsArray($medium);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $slider = $this->indexOf($emotion, self::SLIDER);
        $banner = $this->indexOf($emotion, self::BANNER);
        $slide = ['path' => $medium['path'], 'mediaId' => (int) $medium['id'], 'link' => '', 'title' => ''];
        $broken = $emotion;
        $broken['elements'][$slider]['values'] = $this->withValue($broken['elements'][$slider]['values'], 'banner_slider', [$slide, ['path' => 'https://example.com/a.jpg'] + $slide, ['title' => 'x']]);
        $areas = array_column($broken['elements'][$banner]['values'], 'value', 'name')['bannerMapping'];
        $broken['elements'][$banner]['values'] = $this->withValue($broken['elements'][$banner]['values'], 'bannerMapping', [...$areas, ['link' => 'javascript:alert(2)'] + $areas[0]]);
        $expected = [
            ['field' => 'elements.' . $slider . '.values.banner_slider.1.path', 'code' => 'not_found'],
            ['field' => 'elements.' . $slider . '.values.banner_slider.2.path', 'code' => 'required'],
            ['field' => 'elements.' . $banner . '.values.bannerMapping.1.link', 'code' => 'format'],
        ];
        static::assertEqualsCanonicalizing($expected, $this->errors($broken));

        $emotion['elements'][$slider]['values'] = $this->withValue($emotion['elements'][$slider]['values'], 'banner_slider', [$slide]);
        // An old link stays valid, and the empty object of a plugin stays one
        $emotion['elements'][$banner]['values'] = $this->withValue($emotion['elements'][$banner]['values'], 'bannerMapping', [['x' => 9] + $areas[0]]);
        $this->save($emotion);
        static::assertSame(
            '[{"x":9,"y":2,"width":3,"height":4,"link":"javascript:alert(1)","plugin":{}}]',
            $this->connection->fetchOne('SELECT value FROM s_emotion_element_value WHERE elementID = ? AND fieldID = 7', [$emotion['elements'][$banner]['id']])
        );
    }

    public function testLinksOfBannersAndSlides(): void
    {
        $this->signIn();
        $medium = $this->connection->fetchAssociative("SELECT id, path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        static::assertIsArray($medium);
        $slide = ['path' => $medium['path'], 'mediaId' => (int) $medium['id'], 'link' => 'angebote', 'title' => ''];
        $id = $this->emotion([]);
        $this->element($id, self::BANNER, [1, 1, 1, 4], ['file' => $medium['path'], 'link' => 'angebote', 'title' => 'A']);
        $this->element($id, self::SLIDER, [2, 1, 2, 4], ['banner_slider' => json_encode([$slide], JSON_THROW_ON_ERROR)]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $change = function (string $link, array $slides) use (&$emotion): array {
            $changed = $emotion;
            $changed['elements'][0]['values'] = $this->withValue($this->withValue($emotion['elements'][0]['values'], 'link', $link), 'title', 'B');
            $changed['elements'][1]['values'] = $this->withValue($emotion['elements'][1]['values'], 'banner_slider', $slides);

            return $changed;
        };

        static::assertEqualsCanonicalizing([
            ['field' => 'elements.0.values.link', 'code' => 'format'],
            ['field' => 'elements.1.values.banner_slider.1.link', 'code' => 'format'],
        ], $this->errors($change('other', [$slide, $slide])));

        // What was stored before stays valid while other values change
        $emotion = $this->save($change('angebote', [['link' => '/angebote'] + $slide, ['title' => 'B'] + $slide]));
        $values = array_column($emotion['elements'][0]['values'], 'value', 'name');
        static::assertSame(['angebote', 'B'], [$values['link'], $values['title']]);
        static::assertSame(['/angebote', 'angebote'], array_column(array_column($emotion['elements'][1]['values'], 'value', 'name')['banner_slider'], 'link'));
        $this->save($change('shopware.php?sViewport=cat&sCategory=3', [$slide]));
    }

    /**
     * "My version as a copy" of an old shopping world: links that are not allowed today are emptied and named.
     */
    public function testANewShoppingWorldWithEmptiedOldLinks(): void
    {
        $this->signIn();
        $medium = $this->connection->fetchAssociative("SELECT id, path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        static::assertIsArray($medium);
        $slide = ['path' => $medium['path'], 'mediaId' => (int) $medium['id'], 'link' => 'angebote', 'title' => ''];
        $area = ['x' => 1, 'y' => 2, 'width' => 3, 'height' => 4, 'title' => 'A', 'link' => 'javascript:alert(1)', 'as_tooltip' => 0];
        $elements = [
            ['key' => 'banner'] + $this->newElement(self::BANNER, [1, 1, 1, 4], ['file' => $medium['path'], 'link' => 'angebote', 'bannerMapping' => [$area, ['link' => '/new'] + $area]]),
            ['key' => 'slider'] + $this->newElement(self::SLIDER, [2, 1, 2, 4], ['banner_slider_scrollspeed' => '500', 'banner_slider_rotatespeed' => '5000', 'banner_slider' => [$slide, ['link' => '/new', 'title' => 'B'] + $slide]]),
            ['key' => 'fine'] + $this->newElement(self::BANNER, [3, 1, 3, 4], ['file' => $medium['path'], 'link' => '/new']),
        ];
        $body = ['settings' => ['name' => 'N5 (Kopie)', 'active' => false, 'categoryIds' => [$this->categoryId]], 'elements' => $elements];

        $before = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion');
        static::assertEqualsCanonicalizing(
            ['elements.0.values.link', 'elements.0.values.bannerMapping.0.link', 'elements.1.values.banner_slider.0.link'],
            array_column($this->requestJson(422, 'POST', '/v1/emotions', $body)['errors'], 'field')
        );
        static::assertSame([['field' => 'emptyOldLinks', 'code' => 'type']], $this->requestJson(422, 'POST', '/v1/emotions', ['emptyOldLinks' => 'yes'] + $body)['errors']);
        static::assertSame($before, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion'));

        $saved = $this->requestJson(201, 'POST', '/v1/emotions', ['emptyOldLinks' => true] + $body);
        static::assertSame([
            ['code' => 'link_removed', 'elementIds' => [$saved['created']['banner']], 'links' => ['angebote', 'javascript:alert(1)']],
            ['code' => 'link_removed', 'elementIds' => [$saved['created']['slider']], 'links' => ['angebote']],
        ], array_values(array_filter($saved['warnings'], static fn (array $warning): bool => $warning['code'] === 'link_removed')));
        $values = array_map(static fn (array $element): array => array_column($element['values'], 'value', 'name'), $saved['elements']);
        static::assertSame(['', ['', '/new']], [$values[0]['link'], array_column($values[0]['bannerMapping'], 'link')]);
        static::assertSame(['', '/new'], array_column($values[1]['banner_slider'], 'link'));
        static::assertSame('/new', $values[2]['link']);
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_emotion_element_value WHERE emotionID = ? AND value LIKE '%javascript%'", [$saved['id']]));

        // The option is for new ones only, and the copy can be saved as it is
        static::assertSame([['field' => 'emptyOldLinks', 'code' => 'unknown']], $this->requestJson(422, 'PUT', '/v1/emotions/' . $saved['id'], ['changed' => $saved['changed'], 'emptyOldLinks' => true])['errors']);
        $this->save($saved);
    }

    /**
     * Old versions stored other spellings of a path, also of media that are gone by now.
     */
    public function testUnchangedPicturesOfASliderKeepTheirPath(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $this->element($id, self::SLIDER, [1, 1, 1, 4], ['banner_slider' => '[{"path":"\/media\/image\/ab\/gone-n5.jpg","mediaId":987654,"link":"","title":""}]']);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $slides = array_column($emotion['elements'][0]['values'], 'value', 'name')['banner_slider'];
        $emotion['elements'][0]['values'] = $this->withValue($emotion['elements'][0]['values'], 'banner_slider', [['title' => 'New'] + $slides[0]]);
        $saved = array_column($this->save($emotion)['elements'][0]['values'], 'value', 'name')['banner_slider'];
        static::assertSame([['/media/image/ab/gone-n5.jpg', 'New']], array_map(static fn (array $slide): array => [$slide['path'], $slide['title']], $saved));
    }

    public function testThePresetOfAPictureIsNone(): void
    {
        $this->signIn();
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $this->emotion([]));
        $emotion['elements'] = [$this->newElement('emotion-components-youtube', [1, 1, 1, 4], ['video_id' => 'abcdefghijk', 'preview_image' => '0'])];
        static::assertSame('', array_column($this->save($emotion)['elements'][0]['values'], 'value', 'name')['preview_image']);
    }

    public function testACopyKeepsTheViewsOfPlugins(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => 'A'], ['xs' => 1, 'n5-wide' => 1]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $source = $emotion['elements'][0];
        $views = array_map(static fn (array $view): array => ['startRow' => 2, 'endRow' => 2] + $view, $source['viewports']);
        $emotion['elements'][] = ['id' => null, 'key' => 'copy', 'copyOf' => $source['id'], 'viewports' => $views, 'position' => ['startRow' => 2, 'endRow' => 2] + $source['position']] + $source;
        $saved = $this->save($emotion);
        static::assertEquals($views, array_column($saved['elements'], null, 'id')[$saved['created']['copy']]['viewports']);
        $emotion = $saved;
        $emotion['elements'][] = ['viewports' => $views] + $this->newElement(self::TEXT, [3, 1, 3, 4], ['text' => 'B'], 'other');
        static::assertContains(['field' => 'elements.2.viewports.n5-wide', 'code' => 'unknown'], $this->errors($emotion));
    }

    public function testSettingsAndAssignments(): void
    {
        $this->signIn();
        $id = $this->emotion(['customer_stream_ids' => '|987|', 'replacement' => '|988|', 'autofill' => '{"version":1}']);
        // Of a deleted category
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => 987654]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $kept = (int) $this->connection->lastInsertId();
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $saved = $this->save(['settings' => ['categoryIds' => [987654, $this->categoryId, $this->otherCategoryId], 'customerStreamIds' => [], 'replacementIds' => []]] + $emotion);
        static::assertSame([null, null, '{"version":1}'], array_values((array) $this->connection->fetchAssociative('SELECT customer_stream_ids, replacement, autofill FROM s_emotion WHERE id = ?', [$id])));
        static::assertSame([987654, $this->categoryId, $this->otherCategoryId], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT category_id FROM s_emotion_categories WHERE emotion_id = ? ORDER BY id', [$id])));
        $saved = $this->save(['settings' => ['categoryIds' => [$this->categoryId]]] + $saved);
        static::assertSame([$kept], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion_categories WHERE emotion_id = ?', [$id])));
        static::assertSame([['field' => 'settings.replacementIds', 'code' => 'not_found'], ['field' => 'settings.categoryIds', 'code' => 'required']], $this->errors(['settings' => ['categoryIds' => [], 'replacementIds' => [$id]]] + $saved));
    }

    public function testASmallerGridAloneIsChecked(): void
    {
        $this->signIn();
        $id = $this->oldWorld();
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        static::assertSame([['field' => 'settings.cols', 'code' => 'outside']], $this->errors(['settings' => ['cols' => 3]] + $emotion, ['settings']));
        static::assertSame([['field' => 'settings.rows', 'code' => 'outside']], $this->errors(['settings' => ['rows' => 2]] + $emotion, ['settings']));
    }

    public function testTheLandingPageSwitchLosesNothing(): void
    {
        $this->signIn();
        $id = $this->emotion(['active' => 0, 'customer_stream_ids' => '|987|', 'replacement' => '|988|']);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $before = $this->rows($id);
        $saved = $this->save(['settings' => ['landingPage' => true]] + $this->requestJson(200, 'GET', '/v1/emotions/' . $id));
        static::assertContains(['code' => 'no_shop'], $saved['warnings']);
        $this->save(['settings' => ['landingPage' => false]] + $saved);
        $after = $this->rows($id);
        unset($before['emotion']['userID'], $after['emotion']['userID']);
        static::assertSame($before, $after);
    }

    public function testLandingPages(): void
    {
        $this->signIn();
        $master = $this->requestJson(201, 'POST', '/v1/emotions', ['settings' => ['name' => 'N5 Master', 'landingPage' => true]]);
        static::assertSame([['field' => 'settings.shopIds', 'code' => 'required']], $this->errors(['settings' => ['active' => true]] + $master));
        $master = $this->save(['settings' => ['active' => true, 'shopIds' => [1]]] + $master);
        static::assertSame([1], array_column($master['addresses'], 'shopId'));
        static::assertTrue($master['addresses'][0]['seo']);
        $path = $this->campaignPath($master['id']);
        static::assertNotNull($path);

        $child = $this->requestJson(201, 'POST', '/v1/emotions', ['settings' => ['name' => 'N5 Child', 'landingPage' => true, 'active' => true, 'devices' => [4], 'parentId' => $master['id']]]);
        static::assertSame($master['id'], $child['settings']['parentId']);
        static::assertNull($this->campaignPath($child['id']));
        $other = $this->requestJson(201, 'POST', '/v1/emotions', ['settings' => ['name' => 'N5 Other', 'landingPage' => true]]);
        foreach ([[$other, $child['id'], 'option'], [$other, $other['id'], 'option'], [$other, 987654, 'not_found'], [$master, $other['id'], 'has_children']] as [$emotion, $parentId, $code]) {
            static::assertSame([['field' => 'settings.parentId', 'code' => $code]], $this->errors(['settings' => ['parentId' => $parentId]] + $emotion), $code);
        }
        static::assertSame([['field' => 'settings.landingPage', 'code' => 'has_children']], $this->errors(['settings' => ['landingPage' => false, 'categoryIds' => [$this->categoryId]]] + $master));

        // The former address stays as a redirect
        $this->save(['settings' => ['name' => 'N5 Renamed']] + $master);
        static::assertNotSame($path, $this->campaignPath($master['id']));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT main FROM s_core_rewrite_urls WHERE subshopID = 1 AND path = ?', [$path]));
    }

    public function testRenewsThePagesThatShowIt(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $renewed = $this->renewedBy(function () use (&$emotion): void {
            $emotion = $this->save(['settings' => ['cellSpacing' => 12]] + $emotion);
        });
        static::assertContains('e' . $id, $renewed);
        static::assertNotContains('c' . $this->categoryId, $renewed);
        // The page of the category shows its link to the articles differently
        $renewed = $this->renewedBy(function () use (&$emotion): void {
            $emotion = $this->save(['settings' => ['fullscreen' => true]] + $emotion);
        });
        static::assertContains('c' . $this->categoryId, $renewed);
        $renewed = $this->renewedBy(function () use (&$emotion): void {
            $emotion = $this->save(['settings' => ['categoryIds' => [$this->otherCategoryId]]] + $emotion);
        });
        static::assertSame([], array_diff(['e' . $id, 'c' . $this->categoryId, 'c' . $this->otherCategoryId], $renewed));

        $masters = [$this->emotion(['is_landingpage' => 1]), $this->emotion(['is_landingpage' => 1])];
        $child = $this->requestJson(200, 'GET', '/v1/emotions/' . $this->emotion(['is_landingpage' => 1, 'parent_id' => $masters[0]]));
        $renewed = $this->renewedBy(fn () => $this->save(['settings' => ['parentId' => $masters[1]]] + $child));
        static::assertSame([], array_diff(['e' . $child['id'], 'e' . $masters[0], 'e' . $masters[1]], $renewed));
    }

    public function testWarnings(): void
    {
        $this->signIn();
        $other = $this->emotion(['name' => 'N5 First', 'device' => '0']);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $other, 'category_id' => $this->categoryId]);
        $id = $this->emotion(['device' => '0,1', 'replacement' => '|' . $other . '|']);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $outside = $this->element($id, self::TEXT, [1, 1, 1, 9], ['text' => 'x']);
        $empty = $this->element($id, self::TEXT, [2, 1, 2, 1], ['text' => '']);
        $warnings = array_column($this->save($this->requestJson(200, 'GET', '/v1/emotions/' . $id))['warnings'], null, 'code');
        static::assertContains(['id' => $other, 'name' => 'N5 First'], $warnings['same_category_device']['emotions']);
        static::assertArrayHasKey('replacement_without_streams', $warnings);
        static::assertSame([$outside], $warnings['outside_grid']['elementIds']);
        static::assertSame([[$empty], ['text']], [$warnings['value_missing']['elementIds'], $warnings['value_missing']['fields']]);
    }

    public function testBodyMayBeLargerThanOthers(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $elements = [];
        for ($row = 1; $row <= 20; ++$row) {
            $elements[] = $this->newElement(self::TEXT, [$row, 1, $row, 4], ['text' => str_repeat('x', 65535)], 'n' . $row);
        }
        static::assertCount(20, $this->save(['elements' => $elements] + $emotion)['created']);
        $this->requestJson(413, 'PUT', '/v1/emotions/' . $id, ['changed' => null, 'settings' => ['name' => str_repeat('x', 8388608)]]);
    }

    /**
     * Shopping world with everything old versions leave behind.
     */
    private function oldWorld(): int
    {
        $id = $this->emotion(['name' => 'N5 Old', 'userID' => 987, 'customer_stream_ids' => '', 'device' => '0,4,1', 'autofill' => '{"version":1}', 'create_date' => null]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => 987654]);
        $this->element($id, self::BANNER, [1, 1, 2, 4], ['file' => 'media/image/missing-n5.jpg', 'bannerMapping' => '[{"x":1,"y":2,"width":3,"height":4,"link":"javascript:alert(1)","plugin":{}}]'], ['xl' => 1, 'xs' => 0]);
        $text = $this->element($id, self::TEXT, [3, 1, 3, 4], ['text' => "<p>{\$a}</p>\r\n", 'cms_title' => null], ['xs' => 1, 's' => 1, 'm' => 1, 'l' => 1, 'xl' => 1]);
        $this->connection->update('s_emotion_element_viewports', ['emotionID' => 987], ['elementID' => $text]);
        $this->connection->insert('s_emotion_element_value', ['emotionID' => $id, 'elementID' => $text, 'componentID' => 2, 'fieldID' => 987654, 'value' => 'x']);
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $text, ['cms_title' => 'Title']);
        $this->element($id, self::SLIDER, [4, 1, 4, 4], ['banner_slider' => 'null', 'banner_slider_title' => ' spaces ', 'banner_slider_scrollspeed' => '500']);
        $this->element($id, 'emotion-components-manufacturer-slider', [5, 1, 5, 4], ['selected_manufacturers' => '[ {"supplierId": "987654", "extra": {}} ]', 'manufacturer_type' => 'selected_manufacturers']);

        return $id;
    }

    /**
     * All stored rows without the time of the change.
     *
     * @return array{emotion: array<string, mixed>, elements: list<array<string, mixed>>, viewports: list<array<string, mixed>>, values: list<array<string, mixed>>, categories: list<array<string, mixed>>, shops: list<array<string, mixed>>, attributes: list<array<string, mixed>>, translations: list<array<string, mixed>>}
     */
    private function rows(int $id): array
    {
        $children = fn (string $table): array => $this->connection->fetchAllAssociative('SELECT * FROM ' . $table . ' WHERE elementID IN (SELECT id FROM s_emotion_element WHERE emotionID = ?) ORDER BY id', [$id]);
        $emotion = $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$id]);
        static::assertIsArray($emotion);
        unset($emotion['modified']);

        return [
            'emotion' => $emotion,
            'elements' => $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element WHERE emotionID = ? ORDER BY id', [$id]),
            'viewports' => $children('s_emotion_element_viewports'),
            'values' => $children('s_emotion_element_value'),
            'categories' => $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_categories WHERE emotion_id = ? ORDER BY id', [$id]),
            'shops' => $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_shops WHERE emotion_id = ? ORDER BY id', [$id]),
            'attributes' => $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_attributes WHERE emotionID = ?', [$id]),
            'translations' => $this->connection->fetchAllAssociative("SELECT * FROM s_core_translations WHERE objecttype = 'emotionElement' AND objectkey IN (SELECT id FROM s_emotion_element WHERE emotionID = ?) ORDER BY id", [$id]),
        ];
    }

    /**
     * Sends a shopping world as it was read.
     *
     * @param array<string, mixed> $emotion
     *
     * @return array<string, mixed>
     */
    private function save(array $emotion): array
    {
        return $this->requestJson(200, 'PUT', '/v1/emotions/' . $emotion['id'], self::body($emotion));
    }

    /**
     * @param array<string, mixed> $emotion
     * @param list<string>         $blocks
     *
     * @return list<array{field: string, code: string}>
     */
    private function errors(array $emotion, array $blocks = ['settings', 'autofill', 'attributes', 'elements']): array
    {
        return $this->requestJson(422, 'PUT', '/v1/emotions/' . $emotion['id'], self::body($emotion, $blocks) + array_intersect_key($emotion, ['autofill' => true]))['errors'];
    }

    /**
     * @param array<string, mixed> $emotion
     * @param list<string>         $blocks
     *
     * @return array<string, mixed>
     */
    private static function body(array $emotion, array $blocks = ['settings', 'autofill', 'attributes', 'elements']): array
    {
        return array_filter(array_intersect_key($emotion, array_flip(['changed', ...$blocks])), static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param array<string, mixed> $emotion
     */
    private function indexOf(array $emotion, string $xType): int
    {
        $index = array_search($xType, array_column($emotion['elements'], 'xType'), true);
        static::assertIsInt($index);

        return $index;
    }

    /**
     * @param list<array<string, mixed>> $values
     *
     * @return list<array<string, mixed>>
     */
    private function withValue(array $values, string $name, mixed $value): array
    {
        return array_map(static fn (array $entry): array => $entry['name'] === $name ? ['value' => $value] + $entry : $entry, $values);
    }

    /**
     * @param array{int, int, int, int} $place
     * @param array<string, mixed>      $values by field name
     *
     * @return array<string, mixed>
     */
    private function newElement(string $xType, array $place, array $values, string $key = 'new'): array
    {
        $componentId = (int) $this->connection->fetchOne('SELECT id FROM s_library_component WHERE x_type = ?', [$xType]);
        $sent = [];
        foreach ($values as $name => $value) {
            $sent[] = ['fieldId' => (int) $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]), 'name' => $name, 'value' => $value];
        }

        return ['id' => null, 'key' => $key, 'componentId' => $componentId, 'position' => array_combine(['startRow', 'startCol', 'endRow', 'endCol'], $place), 'values' => $sent];
    }

    /**
     * @param array{int, int, int, int} $place
     *
     * @return array<string, bool|int>
     */
    private static function view(array $place): array
    {
        return array_combine(['startRow', 'startCol', 'endRow', 'endCol'], $place) + ['visible' => true];
    }

    private function campaignPath(int $id): ?string
    {
        $path = $this->connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE subshopID = 1 AND main = 1 AND org_path = ?', ['sViewport=campaign&emotionId=' . $id]);

        return $path !== false ? (string) $path : null;
    }
}
