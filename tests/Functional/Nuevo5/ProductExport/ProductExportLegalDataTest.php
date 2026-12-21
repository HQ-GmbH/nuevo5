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

namespace Shopware\Tests\Functional\Nuevo5\ProductExport;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\PriceHistory\PriceHistoryRecorder;
use Nuevo5\Components\ProductExport\ProductExportLegalData;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;

/**
 * Manufacturer details (GPSR, R4) and lowest price of the last 30 days (R7) in the product exports, with the database.
 */
class ProductExportLegalDataTest extends TestCase
{
    use DatabaseTransactionBehaviour;

    private const DETAIL = 987654322;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = Shopware()->Container()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM s_nuevo5_price_history WHERE article_detail_id = ?', [self::DETAIL]);
    }

    public function testServiceIsRegisteredAsSubscriber(): void
    {
        $service = Shopware()->Container()->get(ProductExportLegalData::class);
        static::assertInstanceOf(ProductExportLegalData::class, $service);
        static::assertNotEmpty(Shopware()->Events()->getListeners('Shopware_Modules_Export_ExportResult_Filter_Fixed'));
    }

    public function testGpsrDetailsOfManufacturerAndVariant(): void
    {
        $this->connection->insert('s_articles_supplier', ['name' => 'Muster &amp; Co', 'img' => '', 'link' => '', 'changed' => '2026-12-20 10:00:00']);
        $inside = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_supplier_attributes', [
            'supplierID' => $inside,
            'nuevo5_gpsr_address' => "Musterstraße 1\n12345 Musterstadt",
            'nuevo5_gpsr_email' => 'info@example.org',
        ]);
        $this->connection->insert('s_articles_supplier', ['name' => 'Far Away Ltd', 'img' => '', 'link' => '', 'changed' => '2026-12-20 10:00:00']);
        $outside = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_supplier_attributes', [
            'supplierID' => $outside,
            'nuevo5_gpsr_name' => 'FarAway',
            'nuevo5_gpsr_outside_eu' => 1,
            'nuevo5_gpsr_rp_name' => 'EU Rep GmbH',
        ]);

        $rows = $this->data(true)->enrichRows([
            ['supplierID' => (string) $inside, 'nuevo5_gpsr_identifier' => 'Modell 7', 'nuevo5_gpsr_warnings' => ' Nicht ins Feuer. '],
            ['supplierID' => (string) $outside, 'nuevo5_gpsr_identifier' => '', 'nuevo5_gpsr_warnings' => null],
            ['supplierID' => '0'],
        ]);

        static::assertSame([
            'manufacturer' => 'Muster & Co',
            'address' => "Musterstraße 1\n12345 Musterstadt",
            'email' => 'info@example.org',
            'outside_eu' => false,
            'responsible_name' => null,
            'responsible_address' => null,
            'responsible_email' => null,
            'identifier' => 'Modell 7',
            'warnings' => 'Nicht ins Feuer.',
        ], $rows[0][ProductExportLegalData::GPSR]);
        static::assertSame('FarAway', $rows[1][ProductExportLegalData::GPSR]['manufacturer']);
        static::assertTrue($rows[1][ProductExportLegalData::GPSR]['outside_eu']);
        static::assertSame('EU Rep GmbH', $rows[1][ProductExportLegalData::GPSR]['responsible_name']);
        static::assertNull($rows[1][ProductExportLegalData::GPSR]['identifier']);
        static::assertNull($rows[2][ProductExportLegalData::GPSR]['manufacturer']);
        static::assertFalse($rows[2][ProductExportLegalData::GPSR]['outside_eu']);
    }

    public function testNoGpsrDetailsIfSwitchedOff(): void
    {
        $rows = $this->data(false)->enrichRows([['supplierID' => '1']]);

        static::assertArrayNotHasKey(ProductExportLegalData::GPSR, $rows[0]);
    }

    public function testLowestPriceFromRecordedHistory(): void
    {
        $recorder = Shopware()->Container()->get(PriceHistoryRecorder::class);
        $now = new DateTimeImmutable();
        $recorder->record(self::DETAIL, 'EK', 1, 10.0, null, $now->modify('-40 days'));
        $recorder->record(self::DETAIL, 'EK', 1, 8.0, 12.0, $now->modify('-1 minute'));

        $rows = $this->data(false)->enrichRows([[
            'articledetailsID' => (string) self::DETAIL,
            'nuevo5_base_price' => '8',
            'nuevo5_price_group' => 'EK',
            'price' => '9.52',
            'price_numeric' => '9.52',
            'netprice_numeric' => '8',
            'pseudoprice' => '14.28',
        ]]);

        static::assertSame(11.9, $rows[0][ProductExportLegalData::LOWEST_PRICE]);
        static::assertSame(10.0, $rows[0][ProductExportLegalData::LOWEST_NET_PRICE]);
    }

    private function data(bool $gpsrActive): ProductExportLegalData
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnMap([['nuevo5GpsrActive', null, $gpsrActive]]);

        return new ProductExportLegalData($this->connection, new LowestPriceProvider($this->connection), $config);
    }
}
