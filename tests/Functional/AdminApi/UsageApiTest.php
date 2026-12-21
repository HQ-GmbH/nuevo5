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

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Usage\UsageCheck;
use PHPUnit\Framework\TestCase;

/**
 * Preview and check before deleting (docs/admin-api/shared-records.md).
 */
class UsageApiTest extends TestCase
{
    use AdminApiRequestTrait;

    private const TYPES = [
        'manufacturer' => 's_articles_supplier', 'category' => 's_categories', 'media' => 's_media', 'customer-group' => 's_core_customergroups', 'tax' => 's_core_tax',
        'country' => 's_core_countries', 'currency' => 's_core_currencies', 'locale' => 's_core_locales', 'unit' => 's_core_units', 'payment-method' => 's_core_paymentmeans',
        'shipping-method' => 's_premium_dispatch', 'product-stream' => 's_product_streams', 'property-set' => 's_filter', 'property-group' => 's_filter_options',
        'property-value' => 's_filter_values', 'shop' => 's_core_shops',
    ];

    public function testEveryProviderAnswers(): void
    {
        $check = $this->getContainer()->get(UsageCheck::class);
        foreach (self::TYPES as $type => $table) {
            static::assertTrue($check->supports($type), $type);
            $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM ' . $table . ' ORDER BY id LIMIT 100'));
            static::assertSame($ids === [] ? [] : $ids, array_keys($ids === [] ? [] : $check->describe($type, $ids, null)), $type);
        }
    }

    public function testManufacturerWithArticlesAndStream(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles GROUP BY supplierID ORDER BY COUNT(*) DESC LIMIT 1');
        $articles = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE supplierID = ?', [$id]);
        $this->connection->insert('s_articles_supplier', ['name' => 'Ohne Artikel', 'img' => '', 'link' => '', 'changed' => '2026-01-01 00:00:00']);
        $free = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_product_streams', ['name' => 'Nach Hersteller', 'type' => 1, 'conditions' => (string) json_encode(['Shopware\\Bundle\\SearchBundle\\Condition\\ManufacturerCondition' => ['manufacturerIds' => [(string) $id]]])]);

        $this->loginAsAdministrator();
        $answer = $this->call(200, 'GET', '/v1/usages/manufacturer?ids[]=' . $id . '&ids[]=' . $free . '&ids[]=987654');
        static::assertSame([987654], $answer['missing']);
        static::assertSame(['id' => $free, 'forceable' => true, 'suggestion' => null, 'usages' => []], $answer['data'][1]);
        $used = $answer['data'][0];
        static::assertSame([$id, false, 'reassign'], [$used['id'], $used['forceable'], $used['suggestion']]);
        $usages = array_column($used['usages'], null, 'type');
        static::assertSame([$articles, 'blocks'], [$usages['article']['count'], $usages['article']['effect']]);
        static::assertCount(min(5, $articles), $usages['article']['examples']);
        static::assertSame(['id', 'label', 'description'], array_keys($usages['article']['examples'][0]));
        static::assertSame(1, $usages['product-stream']['count']);

        // Names only of records the user may read
        $group = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'EK'");
        $customers = static fn (array $answer): array => array_column($answer['data'][0]['usages'], null, 'type')['customer'];
        static::assertNotSame([], $customers($this->call(200, 'GET', '/v1/usages/customer-group?ids[]=' . $group))['examples']);
        $this->loginWith([['supplier', 'read']]);
        $hidden = $customers($this->call(200, 'GET', '/v1/usages/customer-group?ids[]=' . $group));
        static::assertSame([], $hidden['examples']);
        static::assertGreaterThan(0, $hidden['count']);
        $this->call(403, 'GET', '/v1/usages/media?ids[]=1');
        $this->call(404, 'GET', '/v1/usages/mail-template?ids[]=1');
        $this->call(400, 'GET', '/v1/usages/manufacturer');
    }

    public function testBlockingUsagesCannotBeForced(): void
    {
        $check = $this->getContainer()->get(UsageCheck::class);
        $payment = (int) $this->connection->fetchOne('SELECT paymentID FROM s_order WHERE status <> -1 AND paymentID IN (SELECT id FROM s_core_paymentmeans) LIMIT 1');
        try {
            $check->assertDeletable('payment-method', $payment, true);
            static::fail('A payment method of an order must not be deleted.');
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            static::assertSame([409, 'in_use', false, 'deactivate'], [$problem['status'], $problem['code'], $problem['forceable'], $problem['suggestion']]);
        }

        $value = (int) $this->connection->fetchOne('SELECT valueID FROM s_filter_articles LIMIT 1');
        try {
            $check->assertDeletable('property-value', $value, false);
            static::fail('The user must confirm first.');
        } catch (ProblemException $exception) {
            static::assertTrue($exception->toArray()['forceable']);
        }
        $check->assertDeletable('property-value', $value, true);
    }

    public function testMediaInAllKindsOfPlaces(): void
    {
        $this->connection->insert('s_media', ['albumID' => -10, 'name' => 'f3_probe', 'description' => '', 'path' => 'media/image/f3_probe.png', 'type' => 'IMAGE', 'extension' => 'png', 'userID' => 1, 'created' => '2026-01-01', 'file_size' => 1]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_media', ['albumID' => -10, 'name' => 'f3Xprobe', 'description' => '', 'path' => 'media/image/f3Xprobe.png', 'type' => 'IMAGE', 'extension' => 'png', 'userID' => 1, 'created' => '2026-01-01', 'file_size' => 1]);
        $similar = (int) $this->connection->lastInsertId();
        $articles = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_articles ORDER BY id LIMIT 2'));
        $this->connection->insert('s_articles_img', ['articleID' => $articles[0], 'img' => 'f3_probe', 'main' => 2, 'description' => '', 'position' => 9, 'width' => 0, 'height' => 0, 'relations' => '', 'extension' => 'png', 'media_id' => $id]);
        $this->connection->update('s_articles', ['description_long' => '<img src="https://shop.example/media/image/a/b/f3_probe.png">'], ['id' => $articles[0]]);
        $this->connection->update('s_articles', ['description_long' => '<img src="{media path=\'media/image/f3_probe.png\'}">'], ['id' => $articles[1]]);
        $supplier = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_articles_supplier');
        $this->connection->update('s_articles_supplier', ['img' => 'media/image/f3_probe.png'], ['id' => $supplier]);

        $this->loginAsAdministrator();
        $answer = $this->call(200, 'GET', '/v1/usages/media?ids[]=' . $id . '&ids[]=' . $similar);
        $usages = array_column($answer['data'][0]['usages'], null, 'type');
        static::assertSame(2, $usages['article']['count'], 'an article counts once');
        static::assertSame([[$supplier], 'resets'], [array_column($usages['manufacturer']['examples'], 'id'), $usages['manufacturer']['effect']]);
        static::assertTrue($answer['data'][0]['forceable']);
        static::assertSame([], $answer['data'][1]['usages'], '"_" is no wildcard');
    }
}
