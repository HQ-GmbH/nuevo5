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

namespace Shopware\Tests\Unit\Components\Datev;

use DateTimeImmutable;
use Nuevo5\Components\Datev\ChartOfAccounts;
use Nuevo5\Components\Datev\DatevDocument;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\Datev\Extf\ExtfHeader;
use Nuevo5\Components\Datev\Extf\ExtfWriter;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use PHPUnit\Framework\TestCase;

/**
 * Many documents in blocks, as the background runs write them: the memory stays constant, the file grows.
 */
class ExtfStreamingTest extends TestCase
{
    public const DOCUMENTS = 20000;

    public const BLOCK = 500;

    public function testMemoryStaysConstant(): void
    {
        $settings = (new DatevSettings(consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000'))->withChart(ChartOfAccounts::SKR04, true);
        $taxSettings = new EInvoiceSettings(sellerCountry: 'DE');
        $builder = new DocumentBookingBuilder();
        $stream = tmpfile();
        static::assertIsResource($stream);
        ExtfWriter::start($stream, new ExtfHeader(
            consultantNumber: '1234567',
            clientNumber: '10001',
            fiscalYearStart: new DateTimeImmutable('2026-01-01'),
            accountLength: 4,
            from: new DateTimeImmutable('2026-11-01'),
            to: new DateTimeImmutable('2026-11-30'),
            label: 'Test',
            chart: ChartOfAccounts::SKR04,
        ));

        $afterFirstBlock = 0;
        for ($block = 0; $block < self::DOCUMENTS / self::BLOCK; ++$block) {
            for ($i = 1; $i <= self::BLOCK; ++$i) {
                $id = $block * self::BLOCK + $i;
                $result = $builder->build(self::document($id), $settings, $taxSettings, ['FR']);
                static::assertSame([], $result->errors);
                ExtfWriter::append($stream, $result->bookings);
            }
            if ($block === 0) {
                gc_collect_cycles();
                $afterFirstBlock = memory_get_usage();
            }
        }
        gc_collect_cycles();
        $growth = memory_get_usage() - $afterFirstBlock;

        static::assertLessThan(512 * 1024, $growth, sprintf('memory grew by %d bytes', $growth));
        $size = fstat($stream)['size'] ?? 0;
        static::assertGreaterThan(self::DOCUMENTS * 200, $size);
        fclose($stream);
    }

    private static function document(int $id): DatevDocument
    {
        $oss = $id % 7 === 0;
        $net = 1000 + $id % 9000;
        $rate = $oss ? 20.0 : ($id % 3 === 0 ? 7.0 : 19.0);
        $gross = (int) round($net * (1 + $rate / 100)) + (int) round(495 * ($oss ? 1.20 : 1.19));

        return new DatevDocument(
            id: $id,
            type: DatevDocument::TYPE_INVOICE,
            number: 'RE' . $id,
            date: new DateTimeImmutable('2026-11-15'),
            amountCents: $gross,
            orderId: $id,
            orderNumber: (string) (20000 + $id),
            orderDate: new DateTimeImmutable('2026-11-14'),
            customerId: $id,
            customerNumber: (string) (20000 + $id),
            customerGroup: 'EK',
            customerName: 'Kunde ' . $id,
            billingCountry: $oss ? 'FR' : 'DE',
            shippingCountry: $oss ? 'FR' : 'DE',
            vatId: '',
            taxFree: false,
            currency: 'EUR',
            currencyFactor: 1.0,
            positions: [
                ['quantity' => 1, 'amount_netto' => $net / 100, 'tax' => $rate, 'modus' => 0, 'articleordernumber' => 'SW1', 'name' => 'Artikel', 'shipping' => false],
                ['quantity' => 1, 'amount_netto' => 4.95, 'tax' => $oss ? 20.0 : 19.0, 'modus' => 1, 'articleordernumber' => 'SHIPPING', 'name' => 'Versand', 'shipping' => true],
            ],
        );
    }
}
