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
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Detail;
use Shopware\Models\Premium\Premium;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Premium articles in the Admin API (docs/backend/manufacturers.md).
 */
class PremiumApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        // Rolled back after each test
        $this->connection->executeStatement('DELETE FROM s_addon_premiums');
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->useMetadataAsFromTheCache();
    }

    protected function tearDown(): void
    {
        $this->getContainer()->get(ModelManager::class)->clear();
    }

    public function testCreatesChangesAndDeletes(): void
    {
        $this->signIn();
        [$first, $second] = $this->articles();
        $shops = $this->requestJson(200, 'GET', '/v1/premiums/form-options')['shops'];
        static::assertSame(0, $shops[0]['id']);
        static::assertSame($shops[1]['currency'], $shops[0]['currency']);
        $shopId = $shops[1]['id'];

        $created = $this->requestJson(201, 'POST', '/v1/premiums', ['number' => $first, 'shopId' => 0, 'startPrice' => 49.9]);
        static::assertSame([$first, $first, 0, 49.9, false], [$created['number'], $created['exportNumber'], $created['shopId'], $created['startPrice'], $created['orphaned']]);
        static::assertNotNull($created['name']);
        $path = '/v1/premiums/' . $created['id'];

        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $created['changed'], 'number' => $second, 'shopId' => $shopId, 'exportNumber' => 'GIFT']);
        static::assertSame([$second, 'GIFT', $shopId, 49.9], [$changed['number'], $changed['exportNumber'], $changed['shopId'], $changed['startPrice']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $created['changed'], 'startPrice' => 1])['code']);
        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $changed['changed'], 'shopId' => 0, 'startPrice' => 60]);
        static::assertSame([0, 60.0], [$changed['shopId'], (float) $changed['startPrice']]);

        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
    }

    /**
     * The Ext JS backend sets the associations as well.
     */
    public function testModelWithAssociationsIsStored(): void
    {
        $models = $this->getContainer()->get(ModelManager::class);
        [$number] = $this->articles();
        $premium = new Premium();
        $premium->setOrderNumber($number)->setOrderNumberExport($number)->setStartPrice(5.0)->setShopId(1);
        $shop = $models->find(Shop::class, 1);
        $variant = $models->getRepository(Detail::class)->findOneBy(['number' => $number]);
        static::assertInstanceOf(Shop::class, $shop);
        static::assertInstanceOf(Detail::class, $variant);
        $premium->setShop($shop);
        $premium->setArticleDetail($variant);
        $models->persist($premium);
        $models->flush();

        static::assertEquals(['ordernumber' => $number, 'subshopID' => 1], $this->connection->fetchAssociative('SELECT ordernumber, subshopID FROM s_addon_premiums WHERE id = ?', [$premium->getId()]));
    }

    public function testRefusesUnknownRecordsAndDuplicates(): void
    {
        $this->signIn();
        [$number, $other] = $this->articles();
        $problem = $this->requestJson(422, 'POST', '/v1/premiums', ['number' => 'N5-UNKNOWN', 'shopId' => 987654, 'startPrice' => 0]);
        static::assertSame([['field' => 'number', 'code' => 'not_found'], ['field' => 'shopId', 'code' => 'not_found']], $problem['errors']);

        $this->insert($number, 0);
        $problem = $this->requestJson(422, 'POST', '/v1/premiums', ['number' => $number, 'shopId' => 0, 'startPrice' => 0]);
        static::assertSame([['field' => 'number', 'code' => 'taken']], $problem['errors']);
        $this->requestJson(201, 'POST', '/v1/premiums', ['number' => $number, 'shopId' => 1, 'startPrice' => 0]);

        // Duplicates stored before are shown and can still be changed
        $id = $this->insert($number, 0);
        $list = $this->requestJson(200, 'GET', '/v1/premiums?filter[duplicate]=true');
        static::assertCount(2, $list['data']);
        $this->requestJson(200, 'PUT', '/v1/premiums/' . $id, ['changed' => null, 'force' => true, 'startPrice' => 7]);
        $answer = $this->requestJson(200, 'PUT', '/v1/premiums/' . $id, ['changed' => null, 'force' => true, 'number' => $other]);
        static::assertFalse($answer['duplicate']);
    }

    public function testOrphanedEntriesAreShownAndCanBeDeleted(): void
    {
        $this->signIn();
        $id = $this->insert('N5-GONE', 1);
        $list = $this->requestJson(200, 'GET', '/v1/premiums?filter[orphaned]=true');
        static::assertSame([$id], array_column($list['data'], 'id'));
        static::assertNull($list['data'][0]['name']);
        static::assertSame([$id], array_column($this->requestJson(200, 'GET', '/v1/premiums?q=N5-GO')['data'], 'id'));

        $answer = $this->requestJson(200, 'PUT', '/v1/premiums/' . $id, ['changed' => null, 'force' => true, 'startPrice' => 12.5]);
        static::assertSame(['N5-GONE', 12.5], [$answer['number'], $answer['startPrice']]);
        $result = $this->requestJson(200, 'POST', '/v1/premiums/delete', ['ids' => [$id, 987654321]]);
        static::assertSame(['deleted' => [$id], 'notFound' => [987654321]], $result);
    }

    public function testVariantIsStoredWithTheNumberOfItsArticle(): void
    {
        $this->signIn();
        $row = $this->connection->fetchAssociative(
            'SELECT v.ordernumber AS variant, m.ordernumber AS main FROM s_articles a
             INNER JOIN s_articles_details m ON m.id = a.main_detail_id
             INNER JOIN s_articles_details v ON v.articleID = a.id AND v.id <> m.id LIMIT 1'
        );
        static::assertIsArray($row);
        $created = $this->requestJson(201, 'POST', '/v1/premiums', ['number' => $row['variant'], 'shopId' => 0, 'startPrice' => 0]);
        static::assertSame($row['main'], $created['number']);
    }

    /**
     * Metadata from the cache lists values first and associations last (ClassMetadata::wakeupReflection()).
     */
    private function useMetadataAsFromTheCache(): void
    {
        $metadata = $this->getContainer()->get(ModelManager::class)->getClassMetadata(Premium::class);
        $metadata->propertyAccessors = array_intersect_key($metadata->propertyAccessors, $metadata->fieldMappings) + $metadata->propertyAccessors;
    }

    /**
     * @return array{0: string, 1: string} order numbers of two articles
     */
    private function articles(): array
    {
        $numbers = $this->connection->fetchFirstColumn('SELECT d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id ORDER BY a.id LIMIT 2');
        static::assertCount(2, $numbers);

        return [(string) $numbers[0], (string) $numbers[1]];
    }

    private function insert(string $number, int $shopId): int
    {
        $this->connection->insert('s_addon_premiums', ['startprice' => 1, 'ordernumber' => $number, 'ordernumber_export' => $number, 'subshopID' => $shopId]);

        return (int) $this->connection->lastInsertId();
    }
}
