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
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition as C;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\Sorting\ManufacturerSorting;
use Shopware\Components\ProductStream\Repository;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Product streams through the Admin API (docs/admin-api/product-streams.md).
 */
class ProductStreamApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testEveryRouteNeedsAPrivilege(): void
    {
        $this->assertRoutesNeedPrivileges('product-streams');
    }

    public function testPrivilegesAreSeparate(): void
    {
        $this->signInWithPrivileges(['productstream' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/product-streams');
        $this->requestJson(403, 'POST', '/v1/product-streams', []);
        $this->requestJson(403, 'DELETE', '/v1/product-streams/1');
        $this->signInWithPrivileges(['productstream' => ['read', 'create']]);
        $stream = $this->createStream(['type' => 'selection']);
        $this->requestJson(403, 'PUT', '/v1/product-streams/' . $stream['id'], []);
        $this->requestJson(403, 'POST', '/v1/product-streams/' . $stream['id'] . '/products', []);
    }

    public function testSortingByManufacturerAndDeliveryTime(): void
    {
        $this->signIn();
        $sorting = $this->requestJson(201, 'POST', '/v1/search-sortings', ['label' => 'N5 delivery', 'criteria' => [['type' => 'deliveryTime', 'direction' => 'ASC'], ['type' => 'manufacturer', 'direction' => 'DESC']]]);
        $stream = $this->createStream(['sortingId' => $sorting['id'], 'conditions' => [['type' => 'price', 'minPrice' => 1]]]);
        $criteria = new Criteria();
        $this->getContainer()->get(Repository::class)->prepareCriteria($criteria, $stream['id']);
        static::assertCount(2, $criteria->getSortings());
        [$first, $second] = array_values($criteria->getSortings());
        static::assertInstanceOf(DeliveryTimeSorting::class, $first);
        static::assertInstanceOf(ManufacturerSorting::class, $second);
        static::assertSame(['ASC', 'DESC'], [$first->getDirection(), $second->getDirection()]);
    }

    public function testCreateListAndChange(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/product-streams/form-options');
        static::assertContains('price', array_column($options['conditions']['types'], 'type'));
        static::assertNotEmpty($options['sortings']);
        static::assertSame('EK', $options['customerGroups'][0]['key']);
        static::assertTrue($options['currencies'][0]['standard']);

        $errors = $this->requestJson(422, 'POST', '/v1/product-streams', ['type' => 'condition', 'name' => '<b>x</b>', 'password' => 'x'])['errors'];
        static::assertEqualsCanonicalizing([
            ['field' => 'password', 'code' => 'unknown'],
            ['field' => 'name', 'code' => 'html'],
            ['field' => 'sortingId', 'code' => 'required'],
            ['field' => 'conditions', 'code' => 'required'],
        ], $errors);
        static::assertSame('type', $this->requestJson(422, 'POST', '/v1/product-streams', [])['errors'][0]['field']);

        $sorting = $options['sortings'][0]['id'];
        $manufacturer = $this->manufacturer();
        $stream = $this->createStream(['conditions' => [['type' => 'manufacturer', 'manufacturerIds' => [$manufacturer]], ['type' => 'price', 'minPrice' => 5]]]);
        static::assertSame(['condition', $sorting], [$stream['type'], $stream['sortingId']]);
        static::assertSame(['type' => 'price', 'minPrice' => 5.0, 'maxPrice' => null], $stream['conditions'][1]);
        $row = $this->stored($stream['id']);
        static::assertSame([C\ManufacturerCondition::class => ['manufacturerIds' => [$manufacturer]], C\PriceCondition::class => ['minPrice' => 5, 'maxPrice' => null]], json_decode((string) $row['conditions'], true));
        static::assertSame($this->connection->fetchOne('SELECT sortings FROM s_search_custom_sorting WHERE id = ?', [$sorting]), $row['sorting']);

        // The shop reads what was stored
        $criteria = new Criteria();
        $this->getContainer()->get(Repository::class)->prepareCriteria($criteria, $stream['id']);
        static::assertTrue($criteria->hasCondition('manufacturer'));
        static::assertTrue($criteria->hasCondition('price'));
        static::assertNotEmpty($criteria->getSortings());

        $list = $this->requestJson(200, 'GET', '/v1/product-streams?q=' . $stream['name'] . '&filter[type][eq]=condition');
        static::assertSame([['id' => $stream['id'], 'name' => $stream['name'], 'description' => '', 'type' => 'condition', 'sorting' => $options['sortings'][0]['name'], 'productCount' => null, 'categoryCount' => 0]], $list['data']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/product-streams?q=' . $stream['name'] . '&filter[type][eq]=selection')['data']);

        $path = '/v1/product-streams/' . $stream['id'];
        $this->requestJson(400, 'PUT', $path, ['name' => 'x']);
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $stream['changed'], 'description' => 'Nur für <Kategorie> A']);
        static::assertSame('Nur für <Kategorie> A', $changed['description']);
        static::assertSame($stream['conditions'], $changed['conditions']);
        static::assertNotSame($stream['changed'], $changed['changed']);
        $conflict = $this->requestJson(409, 'PUT', $path, ['changed' => $stream['changed'], 'name' => 'Other']);
        static::assertSame(['changed', $changed['changed']], [$conflict['code'], $conflict['changed']]);
        $this->requestJson(200, 'PUT', $path, ['changed' => $stream['changed'], 'force' => true, 'conditions' => [['type' => 'isNew']]]);
        static::assertSame([['field' => 'type', 'code' => 'readOnly']], $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'type' => 'selection'])['errors']);
        static::assertSame([['field' => 'conditions', 'code' => 'required']], $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'conditions' => []])['errors']);
        $this->requestJson(404, 'GET', '/v1/product-streams/99999999');
    }

    public function testKeepsWhatItDoesNotKnow(): void
    {
        $this->signIn();
        $stream = $this->createStream([]);
        $gone = 98765432;
        $stored = [
            C\ShippingFreeCondition::class => 1,
            'Acme\VipCondition' => ['level' => 3],
            C\ManufacturerCondition::class => ['manufacturerIds' => [$gone]],
        ];
        $sorting = '{"Shopware\\\\Bundle\\\\SearchBundle\\\\Sorting\\\\PriceSorting":{"direction":"ASC"}}';
        $this->connection->update('s_product_streams', ['conditions' => (string) json_encode($stored), 'sorting' => $sorting, 'sorting_id' => null], ['id' => (int) $stream['id']]);
        $path = '/v1/product-streams/' . $stream['id'];

        $read = $this->requestJson(200, 'GET', $path);
        static::assertSame([C\ShippingFreeCondition::class, 'Acme\VipCondition'], $read['unsupportedConditions']);
        static::assertNull($read['sortingId']);

        // A manufacturer that is gone stays valid, a new unknown one is refused
        $manufacturers = static fn (int ...$ids): array => [['type' => 'manufacturer', 'manufacturerIds' => $ids]];
        static::assertSame(
            [['field' => 'conditions.0.manufacturerIds', 'code' => 'not_found']],
            $this->requestJson(422, 'PUT', $path, ['changed' => $read['changed'], 'conditions' => $manufacturers($gone, $gone + 1)])['errors']
        );
        $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $read['changed'], 'conditions' => $manufacturers($gone, $this->manufacturer())]);
        $row = $this->stored($stream['id']);
        static::assertSame(['level' => 3], json_decode((string) $row['conditions'], true)['Acme\VipCondition']);
        static::assertSame([$sorting, null], [$row['sorting'], $row['sorting_id']]);

        static::assertSame([['field' => 'unsupportedConditions', 'code' => 'option']], $this->requestJson(422, 'PUT', $path, ['changed' => $saved['changed'], 'unsupportedConditions' => ['Acme\Other']])['errors']);
        $removed = $this->requestJson(200, 'PUT', $path, ['changed' => $saved['changed'], 'unsupportedConditions' => [C\ShippingFreeCondition::class]]);
        static::assertSame([C\ShippingFreeCondition::class], $removed['unsupportedConditions']);
        static::assertSame($saved['conditions'], $removed['conditions']);
    }

    public function testPreview(): void
    {
        $this->signIn();
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $manufacturer = $this->manufacturer();
        $body = ['shopId' => $shopId, 'limit' => 5, 'conditions' => [['type' => 'manufacturer', 'manufacturerIds' => [$manufacturer]]]];
        $found = $this->requestJson(200, 'POST', '/v1/product-streams/preview', $body);
        static::assertGreaterThan(0, $found['total']);
        static::assertLessThanOrEqual(5, \count($found['items']));
        static::assertSame($manufacturer, (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE id = ?', [$found['items'][0]['id']]));
        static::assertIsNumeric($found['items'][0]['price']);

        // Free text field, sorting, customer group and currency
        $articleId = $found['items'][0]['id'];
        $this->connection->executeStatement('UPDATE s_articles_attributes SET attr1 = ? WHERE articledetailsID = (SELECT main_detail_id FROM s_articles WHERE id = ?)', ['n5-preview', $articleId]);
        $sorting = $this->requestJson(200, 'GET', '/v1/product-streams/form-options')['sortings'][0]['id'];
        $only = $this->requestJson(200, 'POST', '/v1/product-streams/preview', [
            'shopId' => $shopId, 'currencyId' => (int) $this->connection->fetchOne('SELECT id FROM s_core_currencies ORDER BY standard DESC'), 'customerGroupKey' => 'EK', 'sortingId' => $sorting,
            'conditions' => [['type' => 'productAttribute', 'field' => 'attr1', 'operator' => 'STARTS_WITH', 'value' => 'n5-prev']],
        ]);
        static::assertSame([$articleId], array_column($only['items'], 'id'));

        // Conditions of the stream the API does not know apply as well
        $stream = $this->createStream([]);
        $this->connection->update('s_product_streams', ['conditions' => (string) json_encode([C\ProductIdCondition::class => ['productIds' => [$articleId]]])], ['id' => (int) $stream['id']]);
        $withStream = ['streamId' => $stream['id'], 'conditions' => []] + $body;
        static::assertSame([$articleId], array_column($this->requestJson(200, 'POST', '/v1/product-streams/preview', $withStream)['items'], 'id'));
        static::assertGreaterThan(1, $this->requestJson(200, 'POST', '/v1/product-streams/preview', $withStream + ['unsupportedConditions' => []])['total']);

        $errors = $this->requestJson(422, 'POST', '/v1/product-streams/preview', ['shopId' => 999999, 'currencyId' => 999999, 'customerGroupKey' => 'nope', 'conditions' => []])['errors'];
        static::assertSame(['shopId', 'currencyId', 'customerGroupKey'], array_column($errors, 'field'));
        $this->requestJson(400, 'POST', '/v1/product-streams/preview', ['limit' => 1000] + $body);
    }

    /**
     * Each type runs through the search of the shop without an error.
     */
    public function testPreviewOfEveryType(): void
    {
        $this->signIn();
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
        $value = $this->connection->fetchAssociative('SELECT id, optionID FROM s_filter_values LIMIT 1');
        static::assertIsArray($value);
        foreach ([
            ['type' => 'price', 'maxPrice' => 100],
            ['type' => 'hasPseudoPrice'],
            ['type' => 'category', 'categoryIds' => [(int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent IS NOT NULL LIMIT 1')]],
            ['type' => 'property', 'groupId' => (int) $value['optionID'], 'valueIds' => [(int) $value['id']]],
            ['type' => 'searchTerm', 'term' => 'shirt'],
            ['type' => 'immediateDelivery'],
            ['type' => 'closeout'],
            ['type' => 'isNew'],
            ['type' => 'createDate', 'days' => 30],
            ['type' => 'releaseDate', 'direction' => 'past', 'days' => 30],
            ['type' => 'sales', 'minSales' => 1],
            ['type' => 'voteAverage', 'average' => 3.5],
            ['type' => 'weight', 'minWeight' => 1],
            ['type' => 'height', 'maxHeight' => 1.5],
            ['type' => 'width', 'minWidth' => 1, 'maxWidth' => 2],
            ['type' => 'length', 'minLength' => 1],
        ] as $condition) {
            $this->requestJson(200, 'POST', '/v1/product-streams/preview', ['shopId' => $shopId, 'conditions' => [$condition]]);
        }
    }

    public function testArticlesAndDuplicate(): void
    {
        $this->signIn();
        [$first, $second] = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles WHERE main_detail_id IS NOT NULL ORDER BY id LIMIT 2'));
        $stream = $this->createStream(['type' => 'selection', 'description' => 'Handverlesen']);
        $path = '/v1/product-streams/' . $stream['id'];
        static::assertSame([['field' => 'conditions', 'code' => 'unknown']], $this->requestJson(422, 'PUT', $path, ['changed' => $stream['changed'], 'conditions' => [['type' => 'isNew']]])['errors']);

        static::assertSame(['added' => 2], $this->requestJson(200, 'POST', $path . '/products', ['articleIds' => [$first, $second]]));
        static::assertSame(['added' => 0], $this->requestJson(200, 'POST', $path . '/products', ['articleIds' => [$first]]));
        static::assertSame([['field' => 'articleIds.1', 'code' => 'not_found']], $this->requestJson(422, 'POST', $path . '/products', ['articleIds' => [$first, 99999999]])['errors']);
        $this->requestJson(422, 'POST', $path . '/products', ['articleIds' => []]);
        static::assertEqualsCanonicalizing([$first, $second], array_column($this->requestJson(200, 'GET', $path . '/products')['data'], 'id'));
        $number = (string) $this->connection->fetchOne('SELECT d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?', [$second]);
        static::assertSame([$number], array_column($this->requestJson(200, 'GET', $path . '/products?filter[number][eq]=' . urlencode($number))['data'], 'number'));
        static::assertSame('name', $this->requestJson(200, 'GET', $path . '/products/schema')['defaultSort']);

        $copy = $this->requestJson(201, 'POST', $path . '/duplicate', ['name' => $stream['name'] . ' 2']);
        static::assertSame(['selection', 'Handverlesen', $stream['sortingId']], [$copy['type'], $copy['description'], $copy['sortingId']]);
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/product-streams/' . $copy['id'] . '/products')['meta']['total']);
        static::assertSame([['field' => 'name', 'code' => 'required']], $this->requestJson(422, 'POST', $path . '/duplicate', [])['errors']);

        $this->requestJson(204, 'DELETE', $path . '/products/' . $first);
        $this->requestJson(404, 'DELETE', $path . '/products/' . $first);
        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/product-streams?q=' . $stream['name'] . '&sort=id')['data'][0]['productCount']);
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/product-streams/' . $copy['id'] . '/products')['meta']['total']);

        $byCondition = $this->createStream([]);
        static::assertSame('not_selection', $this->requestJson(409, 'POST', '/v1/product-streams/' . $byCondition['id'] . '/products', ['articleIds' => [$first]])['code']);
        $copied = $this->requestJson(201, 'POST', '/v1/product-streams/' . $byCondition['id'] . '/duplicate', ['name' => 'Kopie']);
        static::assertSame($byCondition['conditions'], $copied['conditions']);
    }

    public function testDelete(): void
    {
        $this->signIn();
        $stream = $this->createStream([]);
        $path = '/v1/product-streams/' . $stream['id'];
        $categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent IS NOT NULL ORDER BY id DESC LIMIT 1');
        $before = $this->connection->fetchOne('SELECT stream_id FROM s_categories WHERE id = ?', [$categoryId]);
        $this->connection->update('s_categories', ['stream_id' => (int) $stream['id']], ['id' => $categoryId]);
        $blocked = $this->requestJson(409, 'DELETE', $path . '?force=1');
        static::assertSame(['in_use', false, 'category'], [$blocked['code'], $blocked['forceable'], $blocked['usages'][0]['type']]);

        $this->connection->update('s_categories', ['stream_id' => is_numeric($before) ? (int) $before : null], ['id' => $categoryId]);
        $this->connection->insert('s_product_streams_articles', ['stream_id' => (int) $stream['id'], 'article_id' => (int) $this->connection->fetchOne('SELECT id FROM s_articles LIMIT 1')]);
        static::assertTrue($this->requestJson(409, 'DELETE', $path)['forceable']);
        $this->requestJson(400, 'DELETE', $path . '?force=yes');
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        $this->requestJson(404, 'DELETE', $path);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_product_streams_articles WHERE stream_id = ?', [$stream['id']]));
    }

    /**
     * A category can have another stream in one language only.
     */
    public function testCategoryWithTheStreamInATranslation(): void
    {
        $this->signIn();
        $categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent IS NOT NULL ORDER BY id DESC LIMIT 1');
        $stream = $this->createStream([]);
        $path = '/v1/product-streams/' . $stream['id'];
        $this->connection->delete('s_core_translations', ['objecttype' => 'category', 'objectkey' => $categoryId]);
        foreach ([(int) $stream['id'], (string) $stream['id']] as $language => $streamId) {
            $this->connection->insert('s_core_translations', [
                'objecttype' => 'category', 'objectkey' => $categoryId, 'objectlanguage' => '90' . $language, 'dirty' => 1,
                'objectdata' => serialize(['description' => 'Sale', 'streamId' => $streamId]),
            ]);
            $blocked = $this->requestJson(409, 'DELETE', $path . '?force=1');
            static::assertSame([false, 'category', 1], [$blocked['forceable'], $blocked['usages'][0]['type'], $blocked['usages'][0]['count']]);
            static::assertSame(1, $this->requestJson(200, 'GET', '/v1/product-streams?sort=-categoryCount&q=' . $stream['name'])['data'][0]['categoryCount']);
            $cacheIds = $this->cacheIds(fn () => $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'description' => 'v' . $language]));
            static::assertEqualsCanonicalizing(['ps' . $stream['id'], 'c' . $categoryId], $cacheIds);
            $this->connection->delete('s_core_translations', ['objecttype' => 'category', 'objectkey' => $categoryId]);
        }
        $this->requestJson(204, 'DELETE', $path);
    }

    public function testRenewsTheCacheWhenArticlesChange(): void
    {
        $this->signIn();
        $articleId = (int) $this->connection->fetchOne('SELECT id FROM s_articles WHERE main_detail_id IS NOT NULL LIMIT 1');
        $stream = $this->createStream(['type' => 'selection']);
        $path = '/v1/product-streams/' . $stream['id'];
        $this->connection->insert('s_product_streams_articles', ['stream_id' => (int) $stream['id'], 'article_id' => $articleId]);
        $only = ['ps' . $stream['id']];
        static::assertSame($only, $this->cacheIds(fn () => $this->requestJson(200, 'POST', $path . '/products', ['articleIds' => [$articleId]])));
        static::assertSame($only, $this->cacheIds(fn () => $this->requestJson(204, 'DELETE', $path . '/products/' . $articleId)));
        // Article pages show the name
        static::assertSame([...$only, 'a' . $articleId], $this->cacheIds(fn () => $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'name' => $stream['name'] . 'x'])));
    }

    public function testReferenceOfAPluginPreventsDeleting(): void
    {
        $this->signIn();
        $stream = $this->createStream([]);
        $listener = new class() {
            public function preRemove(): void
            {
                throw new ForeignKeyConstraintViolationException(new class('foreign key') extends AbstractException {}, null);
            }
        };
        $events = $this->getContainer()->get('models')->getEventManager();
        $events->addEventListener(['preRemove'], $listener);
        try {
            $problem = $this->requestJson(409, 'DELETE', '/v1/product-streams/' . $stream['id']);
        } finally {
            $events->removeEventListener(['preRemove'], $listener);
        }
        static::assertSame('in_use', $problem['code']);
        $this->requestJson(200, 'GET', '/v1/product-streams/' . $stream['id']);
    }

    public function testFreeTextFields(): void
    {
        $this->signIn();
        $stream = $this->createStream([]);
        static::assertSame(
            [['field' => 'attributes.nope', 'code' => 'unknown']],
            $this->requestJson(422, 'PUT', '/v1/product-streams/' . $stream['id'], ['changed' => $stream['changed'], 'attributes' => ['nope' => 1]])['errors']
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function createStream(array $data): array
    {
        $data += ['type' => 'condition', 'name' => 'n5' . bin2hex(random_bytes(5)), 'sortingId' => $this->requestJson(200, 'GET', '/v1/product-streams/form-options')['sortings'][0]['id']];

        return $this->requestJson(201, 'POST', '/v1/product-streams', $data + ($data['type'] === 'condition' ? ['conditions' => [['type' => 'closeout']]] : []));
    }

    /**
     * Cache ids the shop renews during a request.
     *
     * @param callable(): mixed $request
     *
     * @return list<string>
     */
    private function cacheIds(callable $request): array
    {
        $cacheIds = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$cacheIds): void {
            $cacheIds[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $events->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        try {
            $request();
        } finally {
            $events->removeListener(new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener));
        }

        return $cacheIds;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT conditions, sorting, sorting_id FROM s_product_streams WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * Manufacturer of most active articles.
     */
    private function manufacturer(): int
    {
        return (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE active = 1 GROUP BY supplierID ORDER BY COUNT(*) DESC LIMIT 1');
    }
}
