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
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Media\Album;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Manufacturers in the Admin API (docs/backend/manufacturers.md).
 */
class ManufacturerApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * Saving writes the SEO URLs of all shops and leaves the last one registered; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('manufacturers');
    }

    public function testCreatesReadsAndChangesAManufacturer(): void
    {
        $this->signIn();
        $created = $this->requestJson(201, 'POST', '/v1/manufacturers', [
            'name' => 'N5 Testmarke',
            'link' => 'https://example.org/',
            'description' => '<p>Über <b>uns</b></p>',
            'metaTitle' => 'Titel',
            'gpsr' => ['address' => "Weg 1\n12345 Ort", 'email' => 'info@example.org', 'outsideEu' => true],
        ]);
        $id = (int) $created['id'];

        static::assertSame('N5 Testmarke', $created['name']);
        static::assertSame('<p>Über <b>uns</b></p>', $created['description']);
        static::assertNull($created['logo']);
        static::assertSame(0, $created['articles']);
        static::assertTrue($created['gpsr']['outsideEu']);
        static::assertSame(['responsiblePerson'], $created['gpsrMissing']);
        static::assertNotNull($created['changed']);
        static::assertArrayNotHasKey('nuevo5_gpsr_address', $created['attributes']);
        // The SEO URL exists without the cron job
        static::assertTrue($created['shopPages'][0]['seo']);
        static::assertStringContainsStringIgnoringCase('n5-testmarke', $created['shopPages'][0]['url']);

        $list = $this->requestJson(200, 'GET', '/v1/manufacturers?q=N5+Testmarke');
        static::assertSame([$id], array_column($list['data'], 'id'));
        static::assertSame('Über uns', $list['data'][0]['description']);
        static::assertSame(['responsiblePerson'], $list['data'][0]['gpsrMissing']);

        $this->connection->update('s_articles_supplier', ['changed' => '2020-01-01 10:00:00'], ['id' => $id]);
        // Every request starts without loaded models; the one of the creation has the time of this second
        $this->getContainer()->get('models')->clear();
        $changed = $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, [
            'changed' => '2020-01-01 10:00:00',
            'link' => null,
            'gpsr' => ['responsibleName' => 'Person', 'responsibleAddress' => 'Weg 2', 'responsibleEmail' => 'eu@example.org'],
        ]);
        static::assertNull($changed['link']);
        static::assertSame('N5 Testmarke', $changed['name']);
        static::assertSame("Weg 1\n12345 Ort", $changed['gpsr']['address']);
        static::assertSame([], $changed['gpsrMissing']);
        static::assertNotSame('2020-01-01 10:00:00', $changed['changed']);

        $conflict = $this->requestJson(409, 'PUT', '/v1/manufacturers/' . $id, ['changed' => '2020-01-01 10:00:00', 'name' => 'Other']);
        static::assertSame('changed', $conflict['code']);
        $forced = $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'name' => 'N5 Umbenannt']);
        static::assertStringContainsStringIgnoringCase('n5-umbenannt', $forced['shopPages'][0]['url']);
        $this->requestJson(404, 'PUT', '/v1/manufacturers/987654321', ['changed' => null]);
    }

    public function testLogoComesFromTheMediaManager(): void
    {
        $this->signIn();
        $id = $this->createManufacturer();
        $this->connection->insert('s_media', [
            'albumID' => Album::ALBUM_SUPPLIER, 'name' => 'n5-logo', 'description' => '', 'path' => 'media/image/n5-logo.png', 'type' => 'IMAGE',
            'extension' => 'png', 'file_size' => 1, 'width' => 1, 'height' => 1, 'userID' => 1, 'created' => '2026-01-01',
        ]);
        $this->connection->insert('s_media', [
            'albumID' => Album::ALBUM_SUPPLIER, 'name' => 'n5-text', 'description' => '', 'path' => 'media/unknown/n5-text.txt', 'type' => 'UNKNOWN',
            'extension' => 'txt', 'file_size' => 1, 'userID' => 1, 'created' => '2026-01-01',
        ]);

        $answer = $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'logo' => 'media/image/n5-logo.png']);
        static::assertSame('media/image/n5-logo.png', $answer['logo']);
        static::assertSame('n5-logo', $answer['logoMedium']['name']);

        $problem = $this->requestJson(422, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'logo' => 'media/image/unknown.png']);
        static::assertSame([['field' => 'logo', 'code' => 'not_found']], $problem['errors']);
        $problem = $this->requestJson(422, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'logo' => 'media/unknown/n5-text.txt']);
        static::assertSame([['field' => 'logo', 'code' => 'not_image']], $problem['errors']);

        // A logo that is no longer in the media manager does not block other changes
        $this->connection->delete('s_media', ['path' => 'media/image/n5-logo.png']);
        $answer = $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'logo' => 'media/image/n5-logo.png', 'metaTitle' => 'x']);
        static::assertSame('media/image/n5-logo.png', $answer['logo']);
        static::assertNull($answer['logoMedium']);
        $answer = $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'logo' => null]);
        static::assertNull($answer['logo']);
    }

    public function testInvalidFieldsAreNamedAndNothingIsSaved(): void
    {
        $this->signIn();
        $id = $this->createManufacturer();
        $problem = $this->requestJson(422, 'PUT', '/v1/manufacturers/' . $id, [
            'changed' => null, 'force' => true, 'name' => 'Changed', 'link' => 'javascript:alert(1)', 'attributes' => ['nuevo5_gpsr_name' => 'x'],
        ]);
        static::assertSame([['field' => 'link', 'code' => 'invalid'], ['field' => 'attributes.nuevo5_gpsr_name', 'code' => 'unknown']], $problem['errors']);
        static::assertSame('N5 Delete', $this->connection->fetchOne('SELECT name FROM s_articles_supplier WHERE id = ?', [$id]));
    }

    public function testManufacturersInUseAreNotDeleted(): void
    {
        $this->signIn();
        $used = (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles WHERE supplierID > 0 LIMIT 1');
        $problem = $this->requestJson(409, 'DELETE', '/v1/manufacturers/' . $used . '?force=1');
        static::assertSame('in_use', $problem['code']);
        static::assertFalse($problem['forceable']);

        $free = $this->createManufacturer(['gpsr' => ['address' => 'Weg 1']]);
        static::assertSame(1, $this->countRows('s_articles_supplier_attributes WHERE supplierID = ' . $free));
        $this->getContainer()->get('translation')->write(2, 'supplier', $free, ['metaTitle' => 'Title']);
        $exported = $this->createManufacturer();
        $this->connection->insert('s_export_suppliers', ['feedID' => 987654, 'supplierID' => $exported]);

        $result = $this->requestJson(200, 'POST', '/v1/manufacturers/delete', ['ids' => [$used, $free, $exported, 987654321]]);
        static::assertSame([$free], $result['deleted']);
        static::assertSame([987654321], $result['notFound']);
        static::assertSame([$used => false, $exported => true], array_column($result['inUse'], 'forceable', 'id'));
        static::assertSame(0, $this->countRows("s_core_translations WHERE objecttype = 'supplier' AND objectkey = " . $free));
        static::assertSame(0, $this->countRows('s_articles_supplier_attributes WHERE supplierID = ' . $free));

        $this->requestJson(409, 'DELETE', '/v1/manufacturers/' . $exported);
        $this->requestJson(204, 'DELETE', '/v1/manufacturers/' . $exported . '?force=1');
        static::assertSame(0, $this->countRows('s_export_suppliers WHERE supplierID = ' . $exported));
        $this->requestJson(404, 'DELETE', '/v1/manufacturers/' . $exported);
        $this->requestJson(400, 'POST', '/v1/manufacturers/delete', ['ids' => []]);
    }

    public function testSavingRenewsThePagesOfTheShop(): void
    {
        $this->signIn();
        $id = (int) $this->connection->fetchOne('SELECT supplierID FROM s_articles GROUP BY supplierID HAVING COUNT(*) BETWEEN 1 AND 50 LIMIT 1');
        $article = (int) $this->connection->fetchOne('SELECT id FROM s_articles WHERE supplierID = ? LIMIT 1', [$id]);
        $category = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE `default` = 1');
        $emotion = $this->insertSlider([$id]);
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'metaTitle' => 'N5']));
        static::assertContains('e' . $emotion, $renewed);
        static::assertContains('a' . $article, $renewed);
        static::assertContains('c' . $category, $renewed);
    }

    /**
     * Sliders of shopping worlds and customer streams store the ids inside of JSON.
     */
    public function testSelectionsInShoppingWorldsAndCustomerStreamsCount(): void
    {
        $this->signIn();
        $id = $this->createManufacturer();
        $emotion = $this->insertSlider([$id]);
        // Another manufacturer whose id begins with the same digits
        $this->insertSlider([(int) ($id . '1')]);

        $problem = $this->requestJson(409, 'DELETE', '/v1/manufacturers/' . $id);
        static::assertTrue($problem['forceable']);
        static::assertSame([['emotion', 1]], array_map(static fn (array $usage): array => [$usage['type'], $usage['count']], $problem['usages']));

        foreach (['OrderedProductOfManufacturerCondition', 'NotOrderedProductOfManufacturerCondition'] as $class) {
            $this->connection->insert('s_customer_streams', ['name' => 'N5', 'conditions' => (string) json_encode(['Shopware\\Bundle\\CustomerSearchBundle\\Condition\\' . $class => ['manufacturerIds' => [$id]]])]);
        }
        $problem = $this->requestJson(409, 'DELETE', '/v1/manufacturers/' . $id . '?force=1');
        static::assertFalse($problem['forceable']);
        static::assertSame(['customer-stream', 2, 'blocks'], [$problem['usages'][0]['type'], $problem['usages'][0]['count'], $problem['usages'][0]['effect']]);

        $this->connection->delete('s_customer_streams', ['name' => 'N5']);
        $renewed = $this->renewedBy(fn () => $this->requestJson(204, 'DELETE', '/v1/manufacturers/' . $id . '?force=1'));
        static::assertContains('e' . $emotion, $renewed);
    }

    /**
     * A manufacturer without articles has a page as well, which no cache id of an article renews.
     */
    public function testTranslationRenewsThePageOfTheManufacturer(): void
    {
        $this->signIn();
        $id = $this->createManufacturer();
        $shop = $this->connection->fetchAssociative('SELECT id, category_id FROM s_core_shops WHERE active = 1 AND `default` = 0 AND category_id IS NOT NULL LIMIT 1');
        static::assertIsArray($shop);
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PUT', '/v1/translations/manufacturer/' . $id . '/' . $shop['id'], ['changed' => null, 'values' => ['description' => 'Text']]));
        static::assertContains('c' . $shop['category_id'], $renewed);
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> cache ids
     */
    private function renewedBy(callable $change): array
    {
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $change();
        } finally {
            $events->removeListener($handler);
        }

        return $renewed;
    }

    /**
     * @param list<int> $manufacturers
     *
     * @return int id of the shopping world
     */
    private function insertSlider(array $manufacturers): int
    {
        $field = $this->connection->fetchAssociative("SELECT id, componentID FROM s_library_component_field WHERE name = 'selected_manufacturers'");
        static::assertIsArray($field);
        $this->connection->insert('s_emotion', [
            'name' => 'N5', 'active' => 1, 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 20, 'show_listing' => 0, 'is_landingpage' => 0,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'mode' => 'fluid',
        ]);
        $emotion = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emotion_element', ['emotionID' => $emotion, 'componentID' => (int) $field['componentID'], 'start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1]);
        $this->connection->insert('s_emotion_element_value', [
            'emotionID' => $emotion,
            'elementID' => (int) $this->connection->lastInsertId(),
            'componentID' => (int) $field['componentID'],
            'fieldID' => (int) $field['id'],
            'value' => (string) json_encode(array_map(static fn (int $id): array => ['position' => 0, 'name' => 'N5', 'supplierId' => $id], $manufacturers)),
        ]);

        return $emotion;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function createManufacturer(array $fields = []): int
    {
        return (int) $this->requestJson(201, 'POST', '/v1/manufacturers', $fields + ['name' => 'N5 Delete'])['id'];
    }

    private function countRows(string $from): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $from);
    }
}
