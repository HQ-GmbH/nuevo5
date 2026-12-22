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

        $free = $this->createManufacturer();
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
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $this->requestJson(200, 'PUT', '/v1/manufacturers/' . $id, ['changed' => null, 'force' => true, 'metaTitle' => 'N5']);
        } finally {
            $events->removeListener($handler);
        }
        static::assertContains('a' . $article, $renewed);
        static::assertContains('c' . $category, $renewed);
    }

    private function createManufacturer(): int
    {
        return (int) $this->requestJson(201, 'POST', '/v1/manufacturers', ['name' => 'N5 Delete'])['id'];
    }

    private function countRows(string $from): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $from);
    }
}
