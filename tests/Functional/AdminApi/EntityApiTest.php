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

use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Entity\TableEntityType;
use PHPUnit\Framework\TestCase;

/**
 * Record search of the Admin API (docs/admin-api/shared-records.md).
 */
class EntityApiTest extends TestCase
{
    use AdminApiRequestTrait;

    public function testEveryTypeSearchesAndResolves(): void
    {
        $this->loginAsAdministrator();
        $types = $this->call(200, 'GET', '/v1/entities')['data'];
        static::assertGreaterThanOrEqual(37, \count($types));
        foreach ($types as $type) {
            $path = '/v1/entities/' . $type['type'];
            $page = $this->call(200, 'GET', $path . '?limit=3');
            static::assertLessThanOrEqual(3, \count($page['data']), $type['type']);
            static::assertSame(['total', 'page', 'limit'], array_keys($page['meta']));
            foreach ($page['data'] as $item) {
                static::assertSame(['id', 'value', 'label', 'description', 'active', 'image'], array_keys($item));
                static::assertNotSame('', $item['label'], $type['type']);
                static::assertSame($item['id'], $item['value']);
            }
            // Same parameters twice in one statement: search, order and every filter
            $this->call(200, 'GET', $path . '?q=e&limit=2&page=2');
            foreach ($type['filters'] as $filter) {
                $this->call(200, 'GET', $path . '?q=a&filter[' . $filter . '][eq]=1');
            }
            foreach ($type['keys'] as $key) {
                $values = array_column($this->call(200, 'GET', $path . '?limit=3&key=' . $key)['data'], 'value');
                if ($values === []) {
                    continue;
                }
                $resolved = $this->call(200, 'GET', $path . '?key=' . $key . '&' . http_build_query(['ids' => array_reverse($values)]));
                static::assertSame(array_values(array_unique(array_reverse($values))), array_column($resolved['data'], 'value'), $type['type'] . ' ' . $key);
                static::assertSame([], $resolved['missing']);
            }
        }
    }

    public function testArticleByNumberAndMissingValues(): void
    {
        $this->loginAsAdministrator();
        $found = $this->call(200, 'GET', '/v1/entities/article?q=SW10178&key=number');
        static::assertSame('SW10178', $found['data'][0]['value']);
        static::assertStringStartsWith('SW10178 · ', $found['data'][0]['description']);

        // Any variant of the article is a valid number; the asked spelling is returned
        $variant = $this->connection->fetchAssociative('SELECT ordernumber, articleID FROM s_articles_details WHERE kind = 2 ORDER BY id LIMIT 1');
        static::assertIsArray($variant);
        $number = strtolower((string) $variant['ordernumber']);
        $resolved = $this->call(200, 'GET', '/v1/entities/article?key=number&ids[]=' . urlencode($number) . '&ids[]=NIX-1&ids[]=NIX-1');
        static::assertSame([(int) $variant['articleID']], array_column($resolved['data'], 'id'));
        static::assertSame($number, $resolved['data'][0]['value']);
        static::assertSame(['NIX-1'], $resolved['missing']);
    }

    public function testWildcardsAreEscapedAndExactNumbersComeFirst(): void
    {
        $this->loginAsAdministrator();
        foreach (['100% Test', '1000 Test', 'AB_C', 'ABXC'] as $name) {
            $this->connection->insert('s_articles_supplier', ['name' => $name, 'img' => '', 'link' => '', 'changed' => '2026-01-01 00:00:00']);
        }
        static::assertSame(['100% Test'], array_column($this->call(200, 'GET', '/v1/entities/manufacturer?q=100%25')['data'], 'label'));
        static::assertSame(['AB_C'], array_column($this->call(200, 'GET', '/v1/entities/manufacturer?q=AB_C')['data'], 'label'));

        $this->connection->insert('s_core_currencies', ['currency' => 'XE', 'name' => 'Zz Test', 'standard' => 0, 'factor' => 1, 'templatechar' => 'x', 'symbol_position' => 0, 'position' => 9]);
        $this->connection->insert('s_core_currencies', ['currency' => 'XEA', 'name' => 'Aa XE Test', 'standard' => 0, 'factor' => 1, 'templatechar' => 'x', 'symbol_position' => 0, 'position' => 9]);
        static::assertSame(['Zz Test', 'Aa XE Test'], array_column($this->call(200, 'GET', '/v1/entities/currency?q=xe')['data'], 'label'));
    }

    public function testParameters(): void
    {
        $this->loginAsAdministrator();
        foreach ([
            '/v1/entities/article?ids[]=1&q=a',
            '/v1/entities/article?ids[]=1&limit=5',
            '/v1/entities/article?ids[]=abc',
            '/v1/entities/article?ids=1',
            '/v1/entities/article?ids[]=0',
            '/v1/entities/article?limit=101',
            '/v1/entities/article?page=0',
            '/v1/entities/article?key=name',
            '/v1/entities/manufacturer?key=number',
            '/v1/entities/article?filter[unknown][eq]=1',
            '/v1/entities/article?filter[active][eq]=maybe',
            '/v1/entities/article?filter[active][ne]=1',
            '/v1/entities/article?filter[active]=1',
            '/v1/entities/article?q=' . str_repeat('a', 101),
            '/v1/entities/article?q[]=1',
            '/v1/entities/article?' . http_build_query(['ids' => range(1, 101)]),
            '/v1/entities/article?unknown=1',
        ] as $path) {
            $this->call(400, 'GET', $path);
        }
        $this->call(404, 'GET', '/v1/entities/unknown');
        static::assertSame(401, $this->send('GET', '/v1/entities/article', signedIn: false)->getStatusCode());
    }

    public function testRightsPerType(): void
    {
        $this->loginWith([['article', 'read']]);
        $allowed = array_column($this->call(200, 'GET', '/v1/entities')['data'], 'type');
        static::assertContains('article', $allowed);
        $all = array_keys($this->getContainer()->get(EntityTypeRegistry::class)->all());
        foreach ($all as $type) {
            $this->call(\in_array($type, $allowed, true) ? 200 : 403, 'GET', '/v1/entities/' . $type . '?limit=1');
        }
        foreach (['customer', 'order', 'order-position', 'user', 'voucher', 'partner', 'media', 'newsletter', 'mail-template', 'product-export', 'facet', 'sorting'] as $type) {
            static::assertNotContains($type, $allowed);
        }
    }

    public function testAnswersContainOnlyDisplayFields(): void
    {
        $this->loginAsAdministrator();
        $email = (string) $this->connection->fetchOne('SELECT email FROM s_user ORDER BY id LIMIT 1');
        $found = $this->call(200, 'GET', '/v1/entities/customer?q=' . urlencode($email));
        static::assertNotEmpty($found['data']);
        static::assertStringNotContainsString($email, (string) json_encode($found, JSON_UNESCAPED_SLASHES));

        $this->connection->insert('s_emarketing_vouchers', ['description' => 'Sommeraktion', 'vouchercode' => 'GEHEIM4711', 'modus' => 0, 'numberofunits' => 1, 'value' => 5, 'minimumcharge' => 0, 'shippingfree' => 0, 'ordercode' => 'S1', 'percental' => 0, 'numorder' => 1, 'restrictarticles' => '', 'strict' => 0, 'taxconfig' => 'default']);
        $found = $this->call(200, 'GET', '/v1/entities/voucher?q=Sommeraktion');
        static::assertCount(1, $found['data']);
        static::assertSame('Allgemeiner Code', $found['data'][0]['description']);
        static::assertStringNotContainsString('GEHEIM4711', (string) json_encode($found));
        static::assertSame([], $this->call(200, 'GET', '/v1/entities/voucher?q=GEHEIM4711')['data']);
    }

    public function testCategoriesOfAShopAndTrashedMedia(): void
    {
        $this->loginAsAdministrator();
        $shop = $this->connection->fetchAssociative('SELECT id, category_id FROM s_core_shops WHERE `default` = 1');
        static::assertIsArray($shop);
        $page = $this->call(200, 'GET', '/v1/entities/category?limit=100&filter[shopId][eq]=' . $shop['id']);
        static::assertSame(
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_categories WHERE id = ? OR path LIKE CONCAT('%|', ?, '|%')", [$shop['category_id'], $shop['category_id']]),
            $page['meta']['total']
        );

        $id = (int) $this->connection->fetchOne("SELECT id FROM s_media WHERE type = 'IMAGE' AND albumID <> -13 ORDER BY id LIMIT 1");
        $this->connection->update('s_media', ['albumID' => -13, 'name' => 'nurimpapierkorb'], ['id' => $id]);
        static::assertSame(0, $this->call(200, 'GET', '/v1/entities/media?q=nurimpapierkorb')['meta']['total']);
        static::assertSame(1, $this->call(200, 'GET', '/v1/entities/media?q=nurimpapierkorb&filter[albumId][eq]=-13')['meta']['total']);
        static::assertSame([], $this->call(200, 'GET', '/v1/entities/media?ids[]=' . $id)['missing']);
    }

    public function testCoreTypesHaveModels(): void
    {
        $registry = $this->getContainer()->get(EntityTypeRegistry::class);
        foreach ($registry->all() as $type) {
            static::assertInstanceOf(TableEntityType::class, $type);
            if (!str_starts_with($type->name(), 'content-type-')) {
                static::assertNotNull($type->model());
                static::assertTrue(class_exists($type->model()), $type->model());
                static::assertSame($type, $registry->forModel('\\' . $type->model()));
            }
        }
    }
}
