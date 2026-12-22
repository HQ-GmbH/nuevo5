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
