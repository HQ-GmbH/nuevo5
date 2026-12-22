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
use Nuevo5\AdminApi\SearchSettings\SearchIndexRuns;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Condition as C;
use Shopware\Bundle\SearchBundle\Facet as F;
use Shopware\Bundle\SearchBundle\Sorting as S;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CustomFacetServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CustomSortingServiceInterface;
use Shopware\Components\DependencyInjection\Bridge\Db;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Search fields and index, filters and sortings through the Admin API (docs/admin-api/search-settings.md).
 */
class SearchSettingsApiTest extends TestCase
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
        $this->assertRoutesNeedPrivileges('search-settings');
    }

    public function testPrivilegesAreSeparate(): void
    {
        $this->signInWithPrivileges(['config' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/search-facets');
        $this->requestJson(403, 'POST', '/v1/search-facets', []);
        $this->requestJson(403, 'PUT', '/v1/search-sortings/order', ['ids' => []]);
        $this->requestJson(403, 'DELETE', '/v1/search-fields/1');
        $this->requestJson(403, 'POST', '/v1/search-index/rebuild');
        $this->signInWithPrivileges(['config' => ['read', 'update']]);
        $this->requestJson(403, 'POST', '/v1/search-index/rebuild');
    }

    public function testSearchFields(): void
    {
        $this->signIn();
        $tables = array_column($this->requestJson(200, 'GET', '/v1/search-fields/form-options')['tables'], null, 'table');
        static::assertContains('name', array_column($tables['s_articles']['columns'], 'name'));
        static::assertNotContains('id', array_column($tables['s_articles']['columns'], 'name'));
        $attributes = $tables['s_articles_attributes']['id'];

        $errors = $this->requestJson(422, 'POST', '/v1/search-fields', ['name' => '<b>x</b>', 'relevance' => -1, 'tableId' => $attributes, 'field' => 'attr1 FROM s_core_auth; --', 'password' => 'x'])['errors'];
        static::assertEqualsCanonicalizing([
            ['field' => 'password', 'code' => 'unknown'],
            ['field' => 'name', 'code' => 'html'],
            ['field' => 'relevance', 'code' => 'min'],
            ['field' => 'field', 'code' => 'option'],
        ], $errors);
        static::assertSame([['field' => 'tableId', 'code' => 'option']], $this->requestJson(422, 'POST', '/v1/search-fields', ['name' => 'x', 'relevance' => 1, 'tableId' => 99999, 'field' => 'attr1'])['errors']);

        $field = $this->requestJson(201, 'POST', '/v1/search-fields', ['name' => 'N5 field', 'relevance' => 12, 'tableId' => $attributes, 'field' => 'ATTR20']);
        static::assertSame(['attr20', 's_articles_attributes', false, true], [$field['field'], $field['table'], $field['doNotSplit'], $field['rebuildNeeded']]);
        static::assertSame([['field' => 'field', 'code' => 'taken']], $this->requestJson(422, 'POST', '/v1/search-fields', ['name' => 'Again', 'relevance' => 1, 'tableId' => $attributes, 'field' => 'attr20'])['errors']);

        $path = '/v1/search-fields/' . $field['id'];
        $this->requestJson(400, 'PUT', $path, ['relevance' => 5]);
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $field['changed'], 'relevance' => 50]);
        static::assertSame([50, false], [$changed['relevance'], $changed['rebuildNeeded']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $field['changed'], 'relevance' => 5])['code']);
        static::assertTrue($this->requestJson(200, 'PUT', $path, ['changed' => $changed['changed'], 'doNotSplit' => true])['rebuildNeeded']);

        $list = $this->requestJson(200, 'GET', '/v1/search-fields?q=N5%20field&filter[relevance][eq]=50')['data'];
        static::assertSame([$field['id']], array_column($list, 'id'));
        static::assertSame('-relevance', $this->requestJson(200, 'GET', '/v1/search-fields/schema')['defaultSort']);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testRebuildOfTheIndex(): void
    {
        $this->signIn();
        $run = $this->requestJson(202, 'POST', '/v1/search-index/rebuild')['runId'];
        static::assertSame($run, $this->requestJson(202, 'POST', '/v1/search-index/rebuild')['runId']);
        static::assertSame($run, $this->requestJson(200, 'GET', '/v1/search-index')['runId']);

        $handler = $this->getContainer()->get(SearchIndexRuns::class);
        static::assertInstanceOf(SearchIndexRuns::class, $handler);
        static::assertContains(['id' => $run, 'status' => 'open'], $handler->pendingRuns(100));
        $progress = $this->requestJson(200, 'GET', '/v1/background-runs/' . SearchIndexRuns::TYPE . '/' . $run);
        static::assertFalse($progress['finished']);
        $handler->workStep($run, 'open');
        static::assertSame('done', $handler->runStatus($run));

        $status = $this->requestJson(200, 'GET', '/v1/search-index');
        static::assertNull($status['runId']);
        static::assertNotNull($status['lastUpdate']);
        static::assertGreaterThan(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_search_index'));
    }

    /**
     * Free text fields are empty (NULL) for most articles; "find as a whole" passes the value on unchanged.
     */
    public function testRebuildWithEmptyValuesOfAWholeField(): void
    {
        $this->signIn();
        $table = (int) $this->connection->fetchOne("SELECT id FROM s_search_tables WHERE `table` = 's_articles_attributes'");
        $this->connection->executeStatement('UPDATE s_articles_attributes SET attr20 = NULL');
        $article = $this->connection->fetchAssociative('SELECT d.id, d.articleID FROM s_articles_details d INNER JOIN s_articles_attributes a ON a.articledetailsID = d.id WHERE d.kind = 1 ORDER BY d.id');
        static::assertIsArray($article);
        $this->connection->update('s_articles_attributes', ['attr20' => 'N5-WHOLE 12'], ['articledetailsID' => (int) $article['id']]);
        $field = $this->requestJson(201, 'POST', '/v1/search-fields', ['name' => 'N5 whole', 'relevance' => 10, 'tableId' => $table, 'field' => 'attr20', 'doNotSplit' => true]);

        $handler = $this->getContainer()->get(SearchIndexRuns::class);
        static::assertInstanceOf(SearchIndexRuns::class, $handler);
        $handler->workStep($handler->create(), 'open');
        static::assertSame(
            [['keyword' => 'N5-WHOLE 12', 'elementID' => (int) $article['articleID']]],
            array_map(
                static fn (array $row): array => ['keyword' => $row['keyword'], 'elementID' => (int) $row['elementID']],
                $this->connection->fetchAllAssociative('SELECT k.keyword, i.elementID FROM s_search_index i INNER JOIN s_search_keywords k ON k.id = i.keywordID WHERE i.fieldID = ?', [$field['id']])
            )
        );
    }

    /**
     * A run at work has perhaps read the search fields already, so a request in the meantime needs a run of its own.
     */
    public function testRebuildWhileAnotherOneIsAtWork(): void
    {
        $handler = $this->getContainer()->get(SearchIndexRuns::class);
        static::assertInstanceOf(SearchIndexRuns::class, $handler);
        $first = $handler->create();
        static::assertSame($first, $handler->create());

        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $worker = Db::createPDO($config);
        $lock = $worker->prepare('SELECT GET_LOCK(' . sprintf(ShopLock::NAME, '?') . ', 0)');
        $lock->execute(['nuevo5_search_index']);
        static::assertSame(1, (int) $lock->fetchColumn());
        $lock->closeCursor();
        $second = $handler->create();
        static::assertNotSame($first, $second);
        static::assertSame($second, $handler->create(), 'one waiting run is enough');
        static::assertSame($second, $handler->openRun());

        $release = $worker->prepare('SELECT RELEASE_LOCK(' . sprintf(ShopLock::NAME, '?') . ')');
        $release->execute(['nuevo5_search_index']);
        $release->closeCursor();
    }

    /**
     * The gateways of the shop read what was saved, and nothing of a deleted record is left.
     */
    public function testShopReadsSavedElementsAndTranslationsGoWithThem(): void
    {
        $this->signIn();
        $facet = $this->requestJson(201, 'POST', '/v1/search-facets', ['type' => 'attribute', 'name' => 'N5', 'settings' => ['label' => 'Material', 'field' => 'attr1', 'mode' => 'radio', 'parameter' => 'n5_shop']]);
        $sorting = $this->requestJson(201, 'POST', '/v1/search-sortings', ['label' => 'N5', 'criteria' => [['type' => 'attribute', 'field' => 'attr1', 'direction' => 'DESC'], ['type' => 'price', 'direction' => 'ASC']]]);
        $shop = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 0 ORDER BY id');
        $this->requestJson(200, 'PUT', '/v1/translations/facet/' . $facet['id'] . '/' . $shop, ['changed' => null, 'values' => ['label' => 'Fabric']]);
        $this->requestJson(200, 'PUT', '/v1/translations/sorting/' . $sorting['id'] . '/' . $shop, ['changed' => null, 'values' => ['label' => 'By fabric']]);

        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext($shop);
        $custom = $this->getContainer()->get(CustomFacetServiceInterface::class)->getList([$facet['id']], $context)[$facet['id']];
        $shopFacet = $custom->getFacet();
        static::assertInstanceOf(F\ProductAttributeFacet::class, $shopFacet);
        static::assertSame(['attr1', 'radio', 'n5_shop'], [$shopFacet->getField(), $shopFacet->getMode(), $shopFacet->getFormFieldName()]);
        $shopSorting = $this->getContainer()->get(CustomSortingServiceInterface::class)->getList([$sorting['id']], $context)[$sorting['id']];
        static::assertSame([S\ProductAttributeSorting::class, S\PriceSorting::class], array_map(static fn (object $item): string => $item::class, $shopSorting->getSortings()));
        static::assertSame('By fabric', $shopSorting->getLabel());

        $this->requestJson(204, 'DELETE', '/v1/search-facets/' . $facet['id']);
        $this->requestJson(204, 'DELETE', '/v1/search-sortings/' . $sorting['id']);
        foreach (['custom_facet' => $facet['id'], 'custom_sorting' => $sorting['id']] as $type => $id) {
            foreach ($this->connection->fetchFirstColumn('SELECT objectdata FROM s_core_translations WHERE objecttype = ?', [$type]) as $data) {
                $row = unserialize((string) $data, ['allowed_classes' => false]);
                static::assertIsArray($row);
                static::assertArrayNotHasKey($id, $row);
            }
        }
    }

    public function testCreateChangeAndDeleteFilter(): void
    {
        $this->signIn();
        static::assertSame([['field' => 'type', 'code' => 'option']], $this->requestJson(422, 'POST', '/v1/search-facets', ['type' => 'price', 'name' => 'x'])['errors']);
        $errors = $this->requestJson(422, 'POST', '/v1/search-facets', ['type' => 'attribute', 'name' => '', 'settings' => ['label' => '<i>', 'field' => 'attr1) OR (1', 'mode' => 'x', 'parameter' => 'p', 'template' => '../../config.tpl']])['errors'];
        static::assertEqualsCanonicalizing([
            ['field' => 'name', 'code' => 'required'],
            ['field' => 'settings.label', 'code' => 'html'],
            ['field' => 'settings.field', 'code' => 'option'],
            ['field' => 'settings.mode', 'code' => 'option'],
            ['field' => 'settings.parameter', 'code' => 'parameter'],
            ['field' => 'settings.template', 'code' => 'template'],
        ], $errors);

        $settings = ['label' => 'Material', 'field' => 'attr1', 'mode' => 'value_list', 'parameter' => 'n5_material'];
        static::assertSame([['field' => 'settings.parameter', 'code' => 'reserved']], $this->requestJson(422, 'POST', '/v1/search-facets', ['type' => 'attribute', 'name' => 'x', 'settings' => ['parameter' => 'price'] + $settings])['errors']);
        $facet = $this->requestJson(201, 'POST', '/v1/search-facets', ['type' => 'attribute', 'name' => 'N5 material', 'settings' => $settings]);
        static::assertSame([true, true, true, 'attribute'], [$facet['active'], $facet['displayInCategories'], $facet['deletable'], $facet['type']]);
        static::assertSame([['field' => 'settings.parameter', 'code' => 'taken']], $this->requestJson(422, 'POST', '/v1/search-facets', ['type' => 'attribute', 'name' => 'x', 'settings' => $settings])['errors']);

        $rows = $this->requestJson(200, 'GET', '/v1/search-facets')['data'];
        static::assertSame($facet['id'], $rows[array_key_last($rows)]['id']);
        static::assertFalse($rows[array_key_last($rows)]['inSearch']);

        $path = '/v1/search-facets/' . $facet['id'];
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $facet['changed'], 'active' => false, 'settings' => ['label' => 'Stoff']]);
        static::assertSame([false, 'Stoff', 'attr1'], [$changed['active'], $changed['settings']['label'], $changed['settings']['field']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $facet['changed'], 'name' => 'Other'])['code']);

        // A category that chose the filter
        $category = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent IS NOT NULL ORDER BY id DESC');
        $this->connection->update('s_categories', ['facet_ids' => '|1|' . $facet['id'] . '|'], ['id' => $category]);
        $conflict = $this->requestJson(409, 'DELETE', $path);
        static::assertSame(['in_use', true], [$conflict['code'], $conflict['forceable']]);
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        static::assertSame('|1|', $this->connection->fetchOne('SELECT facet_ids FROM s_categories WHERE id = ?', [$category]));
        $this->requestJson(404, 'GET', $path);
    }

    public function testDeliveredFilterCannotBeDeleted(): void
    {
        $this->signIn();
        $id = $this->facetId(F\PriceFacet::class);
        static::assertSame('not_deletable', $this->requestJson(409, 'DELETE', '/v1/search-facets/' . $id . '?force=1')['code']);
        static::assertNotNull($this->requestJson(200, 'GET', '/v1/search-facets/' . $id)['defaultLabel']);
    }

    public function testFilterOfAPluginKeepsItsDefinition(): void
    {
        $this->signIn();
        $json = '{"Acme\\\\ColourFacet":{"label":"Colour","levels":[1,2]}}';
        $this->connection->insert('s_search_custom_facet', ['active' => 1, 'display_in_categories' => 1, 'deletable' => 1, 'position' => 900, 'name' => 'Colour', 'facet' => $json]);
        $id = (int) $this->connection->lastInsertId();
        $path = '/v1/search-facets/' . $id;
        $facet = $this->requestJson(200, 'GET', $path);
        static::assertSame(['unknown', 'Acme\ColourFacet', []], [$facet['type'], $facet['className'], $facet['settings']]);
        static::assertSame('Farbe', $this->requestJson(200, 'PUT', $path, ['changed' => $facet['changed'], 'name' => 'Farbe', 'active' => false])['name']);
        static::assertSame($json, $this->connection->fetchOne('SELECT facet FROM s_search_custom_facet WHERE id = ?', [$id]));
        static::assertSame([['field' => 'settings.label', 'code' => 'unknown']], $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'settings' => ['label' => 'x']])['errors']);
        static::assertFalse($this->requestJson(200, 'POST', '/v1/search-facets/preview', ['id' => $id, 'shopId' => $this->shopId()])['available']);
    }

    public function testCombinedFilter(): void
    {
        $this->signIn();
        $manufacturer = (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE active = 1 AND main_detail_id IS NOT NULL ORDER BY id');
        $conditions = [['type' => 'manufacturer', 'manufacturerIds' => [$manufacturer]]];
        static::assertSame([['field' => 'settings.conditions', 'code' => 'required']], $this->requestJson(422, 'POST', '/v1/search-facets', ['type' => 'combined', 'name' => 'x', 'settings' => ['label' => 'x', 'parameter' => 'n5_combined']])['errors']);
        $facet = $this->requestJson(201, 'POST', '/v1/search-facets', ['type' => 'combined', 'name' => 'N5 combined', 'settings' => ['label' => 'Our brand', 'parameter' => 'n5_combined', 'conditions' => $conditions]]);
        static::assertSame($conditions, $facet['settings']['conditions']);
        $path = '/v1/search-facets/' . $facet['id'];

        // The shop reads the conditions as JSON within the JSON
        $stored = json_decode((string) $this->connection->fetchOne('SELECT facet FROM s_search_custom_facet WHERE id = ?', [$facet['id']]), true)[F\CombinedConditionFacet::class];
        static::assertSame([C\ManufacturerCondition::class => ['manufacturerIds' => [$manufacturer]]], json_decode($stored['conditions'], true));
        static::assertSame('n5_combined', $stored['requestParameter']);

        $preview = $this->requestJson(200, 'POST', '/v1/search-facets/preview', ['id' => $facet['id'], 'shopId' => $this->shopId()]);
        static::assertTrue($preview['available']);
        static::assertSame([['checkbox', 'Our brand']], array_map(static fn (array $view): array => [$view['kind'], $view['label']], $preview['facets']));
        static::assertGreaterThan(0, $preview['articles']['total']);

        // The manufacturer is used by the filter, and so is the stream chosen instead
        static::assertContains('facet', array_column($this->requestJson(409, 'DELETE', '/v1/manufacturers/' . $manufacturer)['usages'], 'type'));
        $sorting = (int) $this->connection->fetchOne('SELECT id FROM s_search_custom_sorting ORDER BY id');
        $stream = $this->requestJson(201, 'POST', '/v1/product-streams', ['type' => 'condition', 'name' => 'N5 stream', 'sortingId' => $sorting, 'conditions' => $conditions]);
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $facet['changed'], 'settings' => ['streamId' => $stream['id']]]);
        static::assertSame([$stream['id'], []], [$changed['settings']['streamId'], $changed['settings']['conditions']]);
        $conflict = $this->requestJson(409, 'DELETE', '/v1/product-streams/' . $stream['id'] . '?force=1');
        static::assertSame(['facet'], array_column($conflict['usages'], 'type'));
        static::assertTrue($this->requestJson(200, 'POST', '/v1/search-facets/preview', ['id' => $facet['id'], 'shopId' => $this->shopId()])['available']);
    }

    /**
     * Every delivered filter can be shown.
     */
    public function testPreviewOfDeliveredFilters(): void
    {
        $this->signIn();
        $kinds = [];
        foreach ($this->requestJson(200, 'GET', '/v1/search-facets')['data'] as $facet) {
            $preview = $this->requestJson(200, 'POST', '/v1/search-facets/preview', ['id' => $facet['id'], 'shopId' => $this->shopId()]);
            static::assertTrue($preview['available'], $facet['name']);
            $kinds[$facet['type']] = $preview['facets'][0]['kind'] ?? null;
        }
        static::assertSame(['tree', 'range', 'list'], [$kinds['category'], $kinds['price'], $kinds['manufacturer']]);

        $this->connection->executeStatement("UPDATE s_articles_attributes SET attr1 = 'n5 value'");
        $new = $this->requestJson(200, 'POST', '/v1/search-facets/preview', ['type' => 'attribute', 'shopId' => $this->shopId(), 'settings' => ['field' => 'attr1', 'mode' => 'value_list']]);
        static::assertSame([['n5 value']], array_column($new['facets'], 'values'));
        $this->requestJson(422, 'POST', '/v1/search-facets/preview', ['type' => 'attribute', 'shopId' => 999999, 'settings' => ['field' => 'attr1', 'mode' => 'value_list']]);
    }

    public function testSortings(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/search-sortings/form-options');
        static::assertContains('price', array_column($options['criteria'], 'type'));
        static::assertSame([['field' => 'label', 'code' => 'html']], $this->requestJson(422, 'POST', '/v1/search-sortings', ['label' => 'a <script>', 'criteria' => [['type' => 'name', 'direction' => 'ASC']]])['errors']);
        $sorting = $this->requestJson(201, 'POST', '/v1/search-sortings', ['label' => 'N5 sorting', 'criteria' => [['type' => 'stock', 'direction' => 'DESC'], ['type' => 'attribute', 'field' => 'ATTR1', 'direction' => 'ASC']]]);
        static::assertSame('attr1', $sorting['criteria'][1]['field']);
        $path = '/v1/search-sortings/' . $sorting['id'];
        $stored = json_decode((string) $this->connection->fetchOne('SELECT sortings FROM s_search_custom_sorting WHERE id = ?', [$sorting['id']]), true);
        static::assertSame([S\ProductStockSorting::class, S\ProductAttributeSorting::class . '|attr1'], array_keys($stored));

        $preview = $this->requestJson(200, 'POST', '/v1/search-sortings/preview', ['shopId' => $this->shopId(), 'criteria' => [['type' => 'price', 'direction' => 'ASC']]]);
        $prices = array_column($preview['items'], 'price');
        static::assertNotEmpty($prices);
        $sorted = $prices;
        sort($sorted);
        static::assertSame($sorted, $prices);
        foreach ($options['criteria'] as $criterion) {
            if ($criterion['type'] !== 'attribute') {
                $this->requestJson(200, 'POST', '/v1/search-sortings/preview', ['shopId' => $this->shopId(), 'criteria' => [['type' => $criterion['type'], 'direction' => 'DESC']], 'term' => 'shirt']);
            }
        }

        // Product streams keep the order when their sorting goes
        $stream = $this->requestJson(201, 'POST', '/v1/product-streams', ['type' => 'selection', 'name' => 'N5 stream', 'sortingId' => $sorting['id']]);
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $sorting['changed'], 'criteria' => [['type' => 'name', 'direction' => 'ASC']]]);
        static::assertSame(1, $changed['streamCount']);
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', $path)['code']);
        $this->requestJson(204, 'DELETE', $path . '?force=1');
        $row = $this->connection->fetchAssociative('SELECT sorting_id, sorting FROM s_product_streams WHERE id = ?', [$stream['id']]);
        static::assertIsArray($row);
        static::assertNull($row['sorting_id']);
        static::assertSame([S\ProductNameSorting::class], array_keys(json_decode((string) $row['sorting'], true)));
    }

    public function testSortingOfAllListingsCannotBeDeleted(): void
    {
        $this->signIn();
        $sorting = $this->requestJson(201, 'POST', '/v1/search-sortings', ['label' => 'N5 default', 'criteria' => [['type' => 'name', 'direction' => 'ASC']]]);
        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'defaultListingSorting'");
        $this->connection->delete('s_core_config_values', ['element_id' => $element, 'shop_id' => 1]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize($sorting['id'])]);
        $conflict = $this->requestJson(409, 'DELETE', '/v1/search-sortings/' . $sorting['id'] . '?force=1');
        static::assertSame(['in_use', false, ['setting']], [$conflict['code'], $conflict['forceable'], array_column($conflict['usages'], 'type')]);
    }

    public function testDeletedElementLeavesTheSearch(): void
    {
        $this->signIn();
        $sorting = $this->requestJson(201, 'POST', '/v1/search-sortings', ['label' => 'N5 search', 'criteria' => [['type' => 'name', 'direction' => 'ASC']]]);
        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'searchSortings'");
        $this->connection->delete('s_core_config_values', ['element_id' => $element, 'shop_id' => 1]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize('|1|' . $sorting['id'] . '|2|')]);
        $rows = array_column($this->requestJson(200, 'GET', '/v1/search-sortings')['data'], null, 'id');
        static::assertTrue($rows[$sorting['id']]['inSearch']);
        $usages = $this->requestJson(409, 'DELETE', '/v1/search-sortings/' . $sorting['id'])['usages'];
        static::assertSame([['shop', 'removes', 1]], array_map(static fn (array $usage): array => [$usage['type'], $usage['effect'], $usage['count']], $usages));
        $this->requestJson(204, 'DELETE', '/v1/search-sortings/' . $sorting['id'] . '?force=1');
        static::assertSame(serialize('|1|2|'), $this->connection->fetchOne('SELECT value FROM s_core_config_values WHERE element_id = ? AND shop_id = 1', [$element]));
    }

    public function testOrder(): void
    {
        $this->signIn();
        foreach (['/v1/search-facets', '/v1/search-sortings'] as $path) {
            $ids = array_column($this->requestJson(200, 'GET', $path)['data'], 'id');
            $this->requestJson(204, 'PUT', $path . '/order', ['ids' => array_reverse($ids)]);
            static::assertSame(array_reverse($ids), array_column($this->requestJson(200, 'GET', $path)['data'], 'id'));
            static::assertSame('changed', $this->requestJson(409, 'PUT', $path . '/order', ['ids' => \array_slice($ids, 1)])['code']);
            static::assertSame([['field' => 'ids', 'code' => 'type']], $this->requestJson(422, 'PUT', $path . '/order', ['ids' => ['1']])['errors']);
        }
    }

    public function testSettingsPages(): void
    {
        $this->signIn();
        $form = $this->requestJson(200, 'GET', '/v1/settings/forms/Search');
        static::assertContains('results', array_column($form['groups'], 'name'));
    }

    private function facetId(string $class): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_search_custom_facet WHERE facet LIKE ? ORDER BY id', ['%' . addcslashes(addcslashes($class, '\\'), '\\') . '%']);
    }

    private function shopId(): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
    }
}
