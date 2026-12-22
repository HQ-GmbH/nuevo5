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

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Cache\SeoUrls;
use Nuevo5\AdminApi\Controller\PropertyGroupController;
use Nuevo5\AdminApi\Controller\PropertyValueController;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Property\PropertyWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\PropertySlider\PropertySliders;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\CacheManager;
use Shopware\Components\Thumbnail\Manager;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\Request;

/**
 * Property sets, properties and values through the Admin API (docs/admin-api/properties.md).
 */
class PropertyApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->marker = 'n5p' . bin2hex(random_bytes(4));
    }

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('properties');
    }

    public function testReadingDoesNotAllowWriting(): void
    {
        $group = $this->insertGroup('Farbe');
        $this->signInWithPrivileges(['property' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/property-groups/' . $group);
        $this->requestJson(403, 'POST', '/v1/property-groups', ['name' => 'x']);
        $this->requestJson(403, 'PUT', '/v1/property-groups/' . $group, ['name' => 'x']);
        $this->requestJson(403, 'DELETE', '/v1/property-groups/' . $group);
    }

    public function testSetWithAssignments(): void
    {
        $colour = $this->insertGroup('Farbe');
        $size = $this->insertGroup('Größe');
        $material = $this->insertGroup('Material');
        $this->insertValue($size, '10', 0);
        $this->insertValue($size, '9', 1);
        $this->signIn();

        $set = $this->requestJson(201, 'POST', '/v1/property-sets', ['name' => $this->marker . ' Kissen', 'sortMode' => 3, 'groupIds' => [$size, $colour]]);
        $id = $set['id'];
        static::assertSame([$size, $colour], array_column($set['groups'], 'id'));
        static::assertSame([['value' => '10', 'position' => 0], ['value' => '9', 'position' => 1]], $set['groups'][0]['examples']);
        static::assertSame([3, true, 0], [$set['sortMode'], $set['comparable'], $set['articleCount']]);
        static::assertSame((int) $this->connection->fetchOne('SELECT MAX(position) FROM s_filter'), $set['position'], 'at the end');
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_attributes WHERE filterID = ?', [$id]));

        // New order, one removed, one added; the kept assignment keeps its row
        $relation = $this->connection->fetchOne('SELECT id FROM s_filter_relations WHERE groupID = ? AND optionID = ?', [$id, $colour]);
        $changed = $this->requestJson(200, 'PUT', '/v1/property-sets/' . $id, ['changed' => $set['changed'], 'groupIds' => [$colour, $material]]);
        static::assertSame([$colour, $material], array_column($changed['groups'], 'id'));
        static::assertSame($set['name'], $changed['name']);
        static::assertSame($relation, $this->connection->fetchOne('SELECT id FROM s_filter_relations WHERE groupID = ? AND position = 0', [$id]));

        $this->requestJson(400, 'PUT', '/v1/property-sets/' . $id, ['name' => 'x']);
        $conflict = $this->requestJson(409, 'PUT', '/v1/property-sets/' . $id, ['changed' => $set['changed'], 'name' => 'x']);
        static::assertSame('changed', $conflict['code']);
        $this->requestJson(200, 'PUT', '/v1/property-sets/' . $id, ['changed' => $set['changed'], 'force' => true, 'position' => 3]);
        $invalid = $this->requestJson(422, 'POST', '/v1/property-sets', ['sortMode' => 2, 'groupIds' => [$colour, 99999999]]);
        static::assertSame([['name', 'required'], ['sortMode', 'option'], ['groupIds.1', 'not_found']], array_map(static fn (array $error): array => [$error['field'], $error['code']], $invalid['errors']));

        $list = $this->requestJson(200, 'GET', '/v1/property-sets?q=' . $this->marker . '&sort=-groupCount');
        static::assertSame([[$id, 2, 0]], array_map(static fn (array $row): array => [$row['id'], $row['groupCount'], $row['articleCount']], $list['data']));
        $this->requestJson(404, 'GET', '/v1/property-sets/99999999');
    }

    public function testDeletingASetAsksFirstAndReleasesTheArticles(): void
    {
        $this->signIn();
        $group = $this->insertGroup('Farbe');
        $id = (int) $this->requestJson(201, 'POST', '/v1/property-sets', ['name' => $this->marker, 'groupIds' => [$group]])['id'];
        $article = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles');
        $value = $this->insertValue($group, 'rot', 0);
        $this->connection->update('s_articles', ['filtergroupID' => $id], ['id' => $article]);
        $this->connection->insert('s_filter_articles', ['articleID' => $article, 'valueID' => $value]);
        $this->insertTranslation('propertygroup', $id);
        $this->insertTranslation('s_filter_attributes', $id);

        $detail = $this->requestJson(200, 'GET', '/v1/property-sets/' . $id);
        static::assertSame([1, 1], [$detail['articleCount'], $detail['groups'][0]['articleCount']]);
        $list = $this->requestJson(200, 'GET', '/v1/property-sets?q=' . $this->marker . '&filter[articleCount][gte]=1');
        static::assertSame([1], array_column($list['data'], 'articleCount'));

        $problem = $this->requestJson(409, 'DELETE', '/v1/property-sets/' . $id);
        static::assertSame(['in_use', true], [$problem['code'], $problem['forceable']]);
        static::assertSame([['article', 1, 'resets']], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['effect']], $problem['usages']));
        static::assertSame($id, (int) $this->connection->fetchOne('SELECT filtergroupID FROM s_articles WHERE id = ?', [$article]));

        $this->requestJson(204, 'DELETE', '/v1/property-sets/' . $id . '?force=1');
        static::assertNull($this->connection->fetchOne('SELECT filtergroupID FROM s_articles WHERE id = ?', [$article]));
        static::assertSame(0, $this->countRows('s_filter_relations', 'groupID', $id));
        static::assertSame(0, $this->countRows('s_filter_attributes', 'filterID', $id));
        static::assertSame(0, $this->countTranslations($id, ['propertygroup', 's_filter_attributes']));
        static::assertSame(1, $this->countRows('s_filter_articles', 'valueID', $value), 'the values of the article stay');
        $this->requestJson(404, 'DELETE', '/v1/property-sets/' . $id);
    }

    public function testPropertyAndItsValues(): void
    {
        $this->signIn();
        $group = $this->requestJson(201, 'POST', '/v1/property-groups', ['name' => $this->marker, 'filterable' => false]);
        $id = $group['id'];
        static::assertSame([false, 0, []], [$group['filterable'], $group['valueCount'], $group['sets']]);
        $group = $this->requestJson(200, 'PUT', '/v1/property-groups/' . $id, ['changed' => $group['changed'], 'filterable' => true]);
        static::assertTrue($group['filterable']);
        static::assertSame($this->marker, $group['name']);

        $values = [];
        foreach (['10 cm', '9 cm', 'Rot'] as $text) {
            $values[] = $this->requestJson(201, 'POST', '/v1/property-values', ['groupId' => $id, 'value' => $text]);
        }
        static::assertSame([0, 1, 2], array_column($values, 'position'), 'new values at the end');
        $taken = $this->requestJson(422, 'POST', '/v1/property-values', ['groupId' => $id, 'value' => 'ROT ']);
        static::assertSame([['field' => 'value', 'code' => 'taken']], $taken['errors']);
        $unknown = $this->requestJson(422, 'POST', '/v1/property-values', ['groupId' => 99999999, 'value' => 'x', 'mediaId' => 99999999]);
        static::assertSame([['field' => 'groupId', 'code' => 'not_found'], ['field' => 'mediaId', 'code' => 'not_found']], $unknown['errors']);

        // The own text in other letters is no duplicate
        $red = $this->requestJson(200, 'PUT', '/v1/property-values/' . $values[2]['id'], ['changed' => $values[2]['changed'], 'value' => 'rot']);
        static::assertSame('rot', $red['value']);
        $this->requestJson(422, 'PUT', '/v1/property-values/' . $red['id'], ['changed' => $red['changed'], 'value' => '9 CM']);
        $this->requestJson(409, 'PUT', '/v1/property-values/' . $red['id'], ['changed' => $values[2]['changed'], 'value' => 'blau']);

        $list = $this->requestJson(200, 'GET', '/v1/property-values?filter[groupId]=' . $id . '&sort=-position');
        static::assertSame(['rot', '9 cm', '10 cm'], array_column($list['data'], 'value'));
        static::assertSame([$this->marker], array_values(array_unique(array_column($list['data'], 'group'))));
        $row = $this->requestJson(200, 'GET', '/v1/property-groups?q=' . $this->marker)['data'][0];
        static::assertSame([3, 0], [$row['valueCount'], $row['setCount']]);
    }

    public function testImageOfAValue(): void
    {
        $image = $this->insertMedia('IMAGE', 'png');
        $video = $this->insertMedia('VIDEO', 'mp4');
        $group = $this->insertGroup('Farbe');
        $this->signIn();
        $value = $this->requestJson(201, 'POST', '/v1/property-values', ['groupId' => $group, 'value' => 'rot', 'mediaId' => $image]);
        static::assertSame([$image, $this->marker], [$value['mediaId'], $value['mediaName']]);
        $refused = $this->requestJson(422, 'PUT', '/v1/property-values/' . $value['id'], ['changed' => $value['changed'], 'mediaId' => $video]);
        static::assertSame([['field' => 'mediaId', 'code' => 'option']], $refused['errors']);
        $value = $this->requestJson(200, 'PUT', '/v1/property-values/' . $value['id'], ['changed' => $value['changed'], 'mediaId' => null]);
        static::assertNull($value['mediaId']);
    }

    public function testOrderOfTheValues(): void
    {
        $group = $this->insertGroup('Größe');
        // All at 0, as the Ext JS module creates them
        [$ten, $nine, $half] = [$this->insertValue($group, '10', 0), $this->insertValue($group, '9', 0), $this->insertValue($group, '9,5', 0)];
        $path = '/v1/property-groups/' . $group . '/values/order';
        $this->signIn();

        $order = $this->requestJson(200, 'GET', $path);
        static::assertSame([3, [$ten, $nine, $half]], [$order['total'], array_column($order['data'], 'id')]);
        $order = $this->requestJson(200, 'PUT', $path, ['changed' => $order['changed'], 'sort' => 'numeric']);
        static::assertSame([$nine, $half, $ten], array_column($order['data'], 'id'));
        $first = $order['changed'];
        $order = $this->requestJson(200, 'PUT', $path, ['changed' => $first, 'move' => ['valueId' => $ten, 'to' => 1]]);
        static::assertSame([$ten, $nine, $half], array_column($order['data'], 'id'));
        static::assertSame(['0', '1', '2'], array_map(strval(...), $this->connection->fetchFirstColumn('SELECT position FROM s_filter_values WHERE optionID = ? ORDER BY position', [$group])));
        $this->requestJson(409, 'PUT', $path, ['changed' => $first, 'valueIds' => [$ten, $half, $nine]]);
        $order = $this->requestJson(200, 'PUT', $path, ['changed' => $order['changed'], 'valueIds' => [$half, $ten, $nine]]);
        static::assertSame([$half, $ten, $nine], array_column($order['data'], 'id'));
        $this->requestJson(422, 'PUT', $path, ['changed' => $order['changed'], 'valueIds' => [$half]]);
        $this->requestJson(404, 'GET', '/v1/property-groups/99999999/values/order');
    }

    public function testPlacesOfTheValues(): void
    {
        $group = $this->insertGroup('Größe');
        $other = $this->insertGroup('Farbe');
        $this->insertValue($other, 'rot', 0);
        // Same positions as from the Ext JS module, then a gap as after deleting
        $ids = [$this->insertValue($group, 'S', 0), $this->insertValue($group, 'M', 0), $this->insertValue($group, 'L', 7)];
        $this->signIn();
        $list = $this->requestJson(200, 'GET', '/v1/property-values?filter[groupId]=' . $group);
        static::assertSame(array_combine($ids, [1, 2, 3]), array_column($list['data'], 'place', 'id'));
        // The place belongs to the property, not to the page or the hits
        $list = $this->requestJson(200, 'GET', '/v1/property-values?filter[groupId]=' . $group . '&sort=-position&limit=1');
        static::assertSame([[$ids[2], 3]], array_map(static fn (array $row): array => [$row['id'], $row['place']], $list['data']));
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/property-values/' . $ids[1])['place']);
    }

    public function testNewRecordsAfterTheLargestPosition(): void
    {
        $this->signIn();
        $first = $this->requestJson(201, 'POST', '/v1/property-sets', ['name' => $this->marker, 'position' => 2147483647]);
        static::assertSame(2147483647, $first['position']);
        static::assertSame(2147483647, $this->requestJson(201, 'POST', '/v1/property-sets', ['name' => $this->marker])['position']);
        $group = $this->insertGroup('Farbe');
        $this->insertValue($group, 'rot', 2147483647);
        static::assertSame(2147483647, $this->requestJson(201, 'POST', '/v1/property-values', ['groupId' => $group, 'value' => 'blau'])['position']);
    }

    /**
     * A value marks only its own articles; its name is in the filters of any listing, so the whole cache is cleared.
     */
    public function testSearchIndexAndCache(): void
    {
        $container = $this->getContainer();
        /** @var ArrayObject<int, array{string, array<string, int>}> $journal */
        $journal = new ArrayObject();
        $cache = static::createStub(CacheManager::class);
        $cache->method('clearHttpCache')->willReturnCallback(static function () use ($journal): void {
            $journal->append(['cache', []]);
        });
        $backlog = static::createStub(BacklogProcessorInterface::class);
        $backlog->method('add')->willReturnCallback(static function (array $entries) use ($journal): void {
            foreach ($entries as $entry) {
                static::assertInstanceOf(Backlog::class, $entry);
                $journal->append([$entry->getEvent(), $entry->getPayload()]);
            }
        });
        $refresh = new ContentRefresh(new Enlight_Event_EventManager(), $cache, $container->get(SeoUrls::class), new NullLogger());
        $writer = new PropertyWriter($container->get('models'), $this->connection, $refresh, static fn (): BacklogProcessorInterface => $backlog, true, true);
        $media = new MediaLibrary($this->connection, $container->get('models'), static fn () => $container->get(MediaServiceInterface::class), static fn () => $container->get(Manager::class), new NullLogger());
        $checker = new RecordFieldChecker($container->get(EntityTypeRegistry::class), $media);
        $form = new AttributeForm(
            $container->get('shopware_attribute.table_mapping'),
            $container->get('shopware_attribute.crud_service'),
            $container->get('snippets'),
            $container->get('shopware_attribute.data_loader'),
            $container->get('shopware_attribute.data_persister'),
            $container->get(EntityTypeRegistry::class),
            $checker
        );
        $values = new PropertyValueController($this->connection, $writer, $form, $container->get(UsageCheck::class), $media, $checker, new PropertySliders($this->connection));
        $groups = new PropertyGroupController($this->connection, $writer, $form, $container->get(UsageCheck::class), new PropertySliders($this->connection));
        $context = new AdminApiContext(null, null, $container->get('acl'));

        $group = (int) $this->decode($groups->create($this->jsonRequest(['name' => $this->marker]), $context)->getContent())['id'];
        $value = $this->decode($values->create($this->jsonRequest(['groupId' => $group, 'value' => 'rot']), $context)->getContent());
        $id = (int) $value['id'];
        static::assertSame([
            ['property_group_inserted', ['id' => $group]],
            ['property_option_inserted', ['id' => $id, 'groupId' => $group]],
        ], self::take($journal));

        $value = $values->update($this->jsonRequest(['changed' => $value['changed'], 'value' => 'blau'], $id), $context);
        static::assertSame([['property_option_updated', ['id' => $id, 'groupId' => $group]]], self::take($journal), 'no article has the value');

        $article = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles');
        $this->connection->insert('s_filter_articles', ['articleID' => $article, 'valueID' => $id]);
        $values->update($this->jsonRequest(['changed' => $value['changed'], 'value' => 'grün'], $id), $context);
        static::assertSame([['property_option_updated', ['id' => $id, 'groupId' => $group]], ['cache', []]], self::take($journal));

        $groups->saveNumbers($this->jsonRequest(['changed' => $this->decode((string) json_encode($groups->numbers($this->jsonRequest([], $group), $context)))['changed'], 'numbers' => [['valueId' => $id, 'number' => 3]]], $group), $context);
        static::assertContains(['cache', []], self::take($journal), 'the number changes the filters');

        $request = new Request(['force' => '1']);
        $request->attributes->set('id', $id);
        $values->delete($request, $context);
        static::assertSame([
            ['article_updated', ['id' => $article]],
            ['property_option_deleted', ['id' => $id, 'groupId' => $group]],
            ['cache', []],
        ], self::take($journal));
    }

    public function testSliderOfAProperty(): void
    {
        $this->signIn();
        $group = $this->requestJson(201, 'POST', '/v1/property-groups', ['name' => $this->marker]);
        $id = (int) $group['id'];
        static::assertSame([false, '', 0, null], [$group['slider'], $group['sliderUnit'], $group['sliderDigits'], $group['sliderStep']]);

        $group = $this->requestJson(200, 'PUT', '/v1/property-groups/' . $id, ['changed' => $group['changed'], 'slider' => true, 'sliderUnit' => 'cm', 'sliderDigits' => 1, 'sliderStep' => 0.5]);
        static::assertSame([true, 'cm', 1, 0.5], [$group['slider'], $group['sliderUnit'], $group['sliderDigits'], $group['sliderStep']]);
        $kept = $this->requestJson(200, 'PUT', '/v1/property-groups/' . $id, ['changed' => $group['changed'], 'filterable' => true]);
        static::assertSame(0.5, $kept['sliderStep'], 'fields left out keep their value');
        $invalid = $this->requestJson(422, 'PUT', '/v1/property-groups/' . $id, ['changed' => $kept['changed'], 'sliderStep' => 0.25]);
        static::assertSame([['sliderStep', 'decimals']], array_map(static fn (array $error): array => [$error['field'], $error['code']], $invalid['errors']));
        $list = $this->requestJson(200, 'GET', '/v1/property-groups?q=' . $this->marker . '&filter[slider]=true');
        static::assertSame([$id], array_column($list['data'], 'id'));

        // The unit has a translation of its own
        $translation = $this->requestJson(200, 'GET', '/v1/translations/property-group/' . $id);
        static::assertContains('sliderUnit', array_column($translation['fields'], 'name'));
    }

    public function testNumbersOfTheValues(): void
    {
        $this->signIn();
        $group = $this->insertGroup('Länge');
        $this->connection->update('s_filter_options', ['slider' => 1, 'slider_unit' => 'cm'], ['id' => $group]);
        $ten = $this->insertValue($group, '10 cm', 0);
        $metres = $this->insertValue($group, '2 m', 1);
        $unclear = $this->insertValue($group, '1.500 cm', 2);
        $text = $this->insertValue($group, 'nach Wunsch', 3);
        $path = '/v1/property-groups/' . $group . '/values/numbers';

        $numbers = $this->requestJson(200, 'GET', $path);
        static::assertSame([1, 3, null], [$numbers['withNumber'], $numbers['withoutNumber'], $numbers['range']]);
        static::assertEquals(
            [[$metres, 'unit', 200], [$unclear, 'ambiguous', 1500], [$text, 'none', null]],
            array_map(static fn (array $value): array => [$value['id'], $value['reason'], $value['suggestion']], self::sorted($numbers['data']))
        );

        $this->requestJson(400, 'PUT', $path, ['numbers' => [['valueId' => $metres, 'number' => 200]]]);
        $invalid = $this->requestJson(422, 'PUT', $path, ['changed' => $numbers['changed'], 'numbers' => [['valueId' => 99999999, 'number' => 1]]]);
        static::assertSame('numbers.0.valueId', $invalid['errors'][0]['field']);
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $numbers['changed'], 'numbers' => [['valueId' => $metres, 'number' => 200], ['valueId' => $unclear, 'number' => 1500.5]]]);
        static::assertSame([3, 1], [$saved['withNumber'], $saved['withoutNumber']]);
        static::assertEquals(['min' => 0, 'max' => 1520, 'step' => 20], $saved['range']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $numbers['changed'], 'numbers' => [['valueId' => $text, 'number' => 1]]])['code']);

        // The list names what the slider uses; a new text loses the number of the old one
        $rows = array_column($this->requestJson(200, 'GET', '/v1/property-values?filter[groupId]=' . $group)['data'], null, 'id');
        static::assertEquals([10, null], [$rows[$ten]['number'], $rows[$ten]['manualNumber']]);
        static::assertEquals([200, 200], [$rows[$metres]['number'], $rows[$metres]['manualNumber']]);
        static::assertSame([null, 'none'], [$rows[$text]['number'], $rows[$text]['numberReason']]);
        $value = $this->requestJson(200, 'GET', '/v1/property-values/' . $metres);
        $value = $this->requestJson(200, 'PUT', '/v1/property-values/' . $metres, ['changed' => $value['changed'], 'value' => '300 cm']);
        static::assertEquals([300, null], [$value['number'], $value['manualNumber']]);
        $value = $this->requestJson(200, 'PUT', '/v1/property-values/' . $metres, ['changed' => $value['changed'], 'manualNumber' => 0]);
        static::assertEquals([0, 0], [$value['number'], $value['manualNumber']]);
    }

    public function testDeletingAPropertyDeletesItsValues(): void
    {
        $this->signIn();
        $group = $this->requestJson(201, 'POST', '/v1/property-groups', ['name' => $this->marker])['id'];
        $red = (int) $this->requestJson(201, 'POST', '/v1/property-values', ['groupId' => $group, 'value' => 'rot'])['id'];
        $blue = $this->requestJson(201, 'POST', '/v1/property-values', ['groupId' => $group, 'value' => 'blau'])['id'];
        $set = $this->requestJson(201, 'POST', '/v1/property-sets', ['name' => $this->marker, 'groupIds' => [$group]])['id'];
        $article = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles');
        $this->connection->insert('s_filter_articles', ['articleID' => $article, 'valueID' => $red]);
        foreach (['propertyoption' => $group, 'propertyvalue' => $red, 's_filter_values_attributes' => $blue] as $type => $id) {
            $this->insertTranslation($type, $id);
        }

        // A product stream that filters by a value blocks the value and its property
        $this->connection->insert('s_product_streams', ['name' => 'Nach Eigenschaft', 'type' => 1, 'conditions' => (string) json_encode(['Shopware\\Bundle\\SearchBundle\\Condition\\PropertyCondition' => ['valueIds' => [(string) $blue]]])]);
        $stream = (int) $this->connection->lastInsertId();
        foreach (['/v1/property-groups/' . $group, '/v1/property-values/' . $blue] as $path) {
            $problem = $this->requestJson(409, 'DELETE', $path . '?force=1');
            static::assertSame([false, 'product-stream'], [$problem['forceable'], $problem['usages'][0]['type']]);
        }
        $this->connection->delete('s_product_streams', ['id' => $stream]);

        $this->requestJson(204, 'DELETE', '/v1/property-values/' . $blue);
        static::assertSame(0, $this->countTranslations($blue, ['s_filter_values_attributes']));
        $problem = $this->requestJson(409, 'DELETE', '/v1/property-groups/' . $group);
        static::assertTrue($problem['forceable']);
        static::assertEqualsCanonicalizing(['article', 'property-set', 'property-value'], array_column($problem['usages'], 'type'));
        $this->requestJson(204, 'DELETE', '/v1/property-groups/' . $group . '?force=1');
        static::assertSame([0, 0, 0, 0], [
            $this->countRows('s_filter_values', 'optionID', $group),
            $this->countRows('s_filter_articles', 'valueID', $red),
            $this->countRows('s_filter_relations', 'optionID', $group),
            $this->countRows('s_filter_options_attributes', 'optionID', $group),
        ]);
        static::assertSame(0, $this->countTranslations($group, ['propertyoption']) + $this->countTranslations($red, ['propertyvalue']));
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/property-sets/' . $set)['groups']);
    }

    /**
     * Entries since the last call.
     *
     * @param ArrayObject<int, array{string, array<string, int>}> $journal
     *
     * @return array<int, array{string, array<string, int>}>
     *
     * @phpstan-impure
     */
    private static function take(ArrayObject $journal): array
    {
        return $journal->exchangeArray([]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function jsonRequest(array $body, ?int $id = null): Request
    {
        $request = new Request([], [], $id !== null ? ['id' => (string) $id] : [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));
        $request->setMethod($id !== null ? 'PUT' : 'POST');

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string|false $content): array
    {
        $data = json_decode((string) $content, true);
        static::assertIsArray($data);

        return $data;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);

        return $rows;
    }

    private function insertGroup(string $name): int
    {
        $this->connection->insert('s_filter_options', ['name' => $this->marker . ' ' . $name, 'filterable' => 1]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertValue(int $group, string $value, int $position): int
    {
        $this->connection->insert('s_filter_values', ['optionID' => $group, 'value' => $value, 'position' => $position]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertMedia(string $type, string $extension): int
    {
        $this->connection->insert('s_media', ['albumID' => -10, 'name' => $this->marker, 'description' => '', 'path' => 'media/image/' . $this->marker . '.' . $extension, 'type' => $type, 'extension' => $extension, 'userID' => 1, 'created' => '2026-01-01', 'file_size' => 1]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertTranslation(string $type, int $id): void
    {
        $this->connection->insert('s_core_translations', ['objecttype' => $type, 'objectkey' => $id, 'objectlanguage' => '2', 'objectdata' => serialize(['x' => 'y']), 'dirty' => 1]);
    }

    private function countRows(string $table, string $column, int $id): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = ?', [$id]);
    }

    /**
     * @param list<string> $types
     */
    private function countTranslations(int $id, array $types): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_translations WHERE objectkey = ? AND objecttype IN ('" . implode("','", $types) . "')", [$id]);
    }
}
