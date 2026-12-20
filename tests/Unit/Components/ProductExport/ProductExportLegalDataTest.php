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

namespace Shopware\Tests\Unit\Components\ProductExport;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\ProductExport\ProductExportLegalData;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware_Components_Config;

/**
 * Lowest price of the last 30 days in the product exports (§ 11 PAngV, docs/ROADMAP.md R7).
 */
#[AllowMockObjectsWithoutExpectations]
class ProductExportLegalDataTest extends TestCase
{
    /**
     * @var LowestPriceProvider&MockObject
     */
    private LowestPriceProvider $provider;

    /**
     * @var Connection&MockObject
     */
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = $this->createMock(LowestPriceProvider::class);
        $this->connection = $this->createMock(Connection::class);
    }

    public function testLowestPriceIsConvertedLikeThePriceOfTheRow(): void
    {
        // Stored net price 8.00 = gross 9.52 in the export; lowest net price of the last 30 days 10.00.
        $this->provider->expects(static::once())->method('preload')->with([15], ['EK']);
        $this->provider->method('get')->with(15, 'EK')->willReturn(['current' => 8.0, 'lowest' => 10.0]);

        $rows = $this->data()->enrichRows([$this->row()]);

        static::assertSame(11.9, $rows[0][ProductExportLegalData::LOWEST_PRICE]);
        static::assertSame(10.0, $rows[0][ProductExportLegalData::LOWEST_NET_PRICE]);
    }

    public function testNoValueWithoutReduction(): void
    {
        $this->provider->expects(static::never())->method('get');

        $rows = $this->data()->enrichRows([$this->row(['pseudoprice' => '0.00'])]);

        static::assertArrayNotHasKey(ProductExportLegalData::LOWEST_PRICE, $rows[0]);
    }

    public function testNoValueForPerishableGoods(): void
    {
        $this->provider->expects(static::never())->method('preload');

        $rows = $this->data()->enrichRows([$this->row(['nuevo5_perishable_notice' => 'Reduziert wegen kurzer Haltbarkeit'])]);

        static::assertArrayNotHasKey(ProductExportLegalData::LOWEST_PRICE, $rows[0]);
        static::assertSame('Reduziert wegen kurzer Haltbarkeit', $rows[0]['nuevo5_perishable_notice']);
    }

    public function testNoValueIfHistoryIsOutdatedOrTooShort(): void
    {
        $this->provider->method('get')->willReturnOnConsecutiveCalls(
            ['current' => 7.0, 'lowest' => 10.0],
            ['current' => 8.0, 'lowest' => null],
            null
        );

        $rows = $this->data()->enrichRows([$this->row(), $this->row(), $this->row()]);

        foreach ($rows as $row) {
            static::assertArrayNotHasKey(ProductExportLegalData::LOWEST_PRICE, $row);
        }
    }

    public function testCanBeSwitchedOff(): void
    {
        $this->provider->expects(static::never())->method('preload');
        $this->provider->expects(static::never())->method('get');

        $rows = $this->data(['display' => false])->enrichRows([$this->row()]);

        static::assertArrayNotHasKey(ProductExportLegalData::LOWEST_PRICE, $rows[0]);
    }

    public function testGpsrIsOnlyAddedIfSwitchedOn(): void
    {
        $this->connection->expects(static::never())->method('fetchAllAssociative');
        $this->provider->method('get')->willReturn(null);

        $rows = $this->data()->enrichRows([$this->row(['supplierID' => '3'])]);

        static::assertArrayNotHasKey(ProductExportLegalData::GPSR, $rows[0]);
    }

    public function testEventReturnsTheEnrichedRows(): void
    {
        $this->provider->method('get')->willReturn(['current' => 8.0, 'lowest' => 10.0]);
        $args = new Enlight_Event_EventArgs(['feedId' => 1]);
        $args->setReturn([$this->row()]);

        $rows = $this->data()->onExportRows($args);

        static::assertSame(11.9, $rows[0][ProductExportLegalData::LOWEST_PRICE]);
        static::assertSame(['Shopware_Modules_Export_ExportResult_Filter_Fixed' => 'onExportRows'], ProductExportLegalData::getSubscribedEvents());
    }

    /**
     * @param array{display?: bool} $priceHistoryConfig
     */
    private function data(array $priceHistoryConfig = [], bool $gpsrActive = false): ProductExportLegalData
    {
        $config = $this->createMock(Shopware_Components_Config::class);
        $config->method('get')->willReturnMap([['nuevo5GpsrActive', null, $gpsrActive]]);

        return new ProductExportLegalData($this->connection, $this->provider, $config, $priceHistoryConfig);
    }

    /**
     * Row as sExport::executeExport() builds it (values from the database are strings).
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function row(array $values = []): array
    {
        return $values + [
            'articledetailsID' => '15',
            'supplierID' => '0',
            'nuevo5_base_price' => '8',
            'nuevo5_price_group' => 'EK',
            'price' => '9.52',
            'price_numeric' => '9.52',
            'netprice_numeric' => '8',
            'pseudoprice' => '14.28',
            'nuevo5_perishable_notice' => null,
        ];
    }
}
