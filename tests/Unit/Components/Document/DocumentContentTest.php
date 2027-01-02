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

namespace Shopware\Tests\Unit\Components\Document;

use ArrayObject;
use Nuevo5\Components\Document\DocumentAddress;
use Nuevo5\Components\Document\DocumentContent;
use Nuevo5\Components\Document\DocumentParties;
use Nuevo5\Components\Document\DocumentPosition;
use PHPUnit\Framework\TestCase;

class DocumentContentTest extends TestCase
{
    public function testCapture(): void
    {
        $content = DocumentContent::capture([
            ['id' => 5, 'modus' => '0', 'quantity' => '2', 'articleordernumber' => 'SW1', 'name' => 'A 5 &euro;', 'netto' => 8.403361, 'price' => '10', 'amount_netto' => 16.81, 'amount' => 20.0, 'tax' => 19.0, 'taxID' => '1'],
            ['id' => 6, 'modus' => '0', 'quantity' => '0', 'articleordernumber' => 'SW2', 'name' => 'B', 'netto' => 1, 'price' => '1', 'amount_netto' => 0, 'amount' => 0, 'tax' => 19.0, 'taxID' => '1'],
            ['id' => 7, 'modus' => '2', 'quantity' => '1', 'articleordernumber' => 'CODE', 'name' => 'V', 'netto' => -4.2, 'price' => '-5', 'amount_netto' => -4.2, 'amount' => -5.0, 'tax' => 19.0, 'taxID' => '0', 'articleTaxID' => '1'],
            ['id' => 8, 'modus' => '4', 'quantity' => '1', 'articleordernumber' => 'PAY', 'name' => 'S', 'netto' => 2.52, 'price' => '3', 'amount_netto' => 2.52, 'amount' => 3.0, 'tax' => 19.0, 'taxID' => '1'],
            ['modus' => 1, 'quantity' => 1, 'name' => 'Versand', 'netto' => 1.2342, 'price' => 1.47, 'amount_netto' => 1.2342, 'amount' => 1.4687, 'tax' => 19.0],
            ['modus' => 1, 'quantity' => 1, 'name' => 'Versand', 'netto' => 2.3449, 'price' => 2.51, 'amount_netto' => 2.3449, 'amount' => 2.5090, 'tax' => 7.0],
        ], ['taxfree' => '0', 'net' => '0', 'currency' => 'eur', 'currencyFactor' => '1'], 18.71, 21.97, false);

        static::assertSame([DocumentPosition::PRODUCT, DocumentPosition::DISCOUNT, DocumentPosition::SURCHARGE, DocumentPosition::SHIPPING, DocumentPosition::SHIPPING], array_map(static fn (DocumentPosition $position): string => $position->kind, $content->positions));
        static::assertSame([1, 2, 3, 4, 5], array_map(static fn (DocumentPosition $position): int => $position->position, $content->positions));
        static::assertSame('A 5 €', $content->positions[0]->name);
        static::assertSame([5, 1], [$content->positions[0]->orderDetailId, $content->positions[1]->taxId]);
        // 1.23 + 2.34 is a cent less than the sum of the document; the last part of the shipping costs gets it
        static::assertSame([123, 235], [$content->positions[3]->netCents, $content->positions[4]->netCents]);
        static::assertSame([1871, 2197], [$content->sum(true), $content->sum(false)]);
        static::assertSame('EUR', $content->currency);
    }

    /**
     * Without tax, net and gross are the same: the cent left over belongs to the part with tax.
     */
    public function testTheCentLeftOverStaysAwayFromPartsWithoutTax(): void
    {
        $content = DocumentContent::capture([
            ['modus' => 1, 'quantity' => 1, 'name' => 'Versand', 'netto' => 1.2149, 'price' => 1.4457, 'amount_netto' => 1.2149, 'amount' => 1.4457, 'tax' => 19.0],
            ['modus' => 1, 'quantity' => 1, 'name' => 'Versand', 'netto' => 1.5343, 'price' => 1.5343, 'amount_netto' => 1.5343, 'amount' => 1.5343, 'tax' => 0.0],
        ], ['currency' => 'EUR'], 2.7492, 2.98, false);
        static::assertSame([[122, 145], [153, 153]], array_map(static fn (DocumentPosition $position): array => [$position->netCents, $position->grossCents], $content->positions));
        static::assertSame([275, 298], [$content->sum(true), $content->sum(false)]);
        static::assertSame([1.22, 1.45], [$content->positions[0]->unitNet, $content->positions[0]->unitGross]);
    }

    public function testTheChecksumContainsTheCountriesIfThereAreAny(): void
    {
        $content = static fn (?DocumentParties $parties): DocumentContent => new DocumentContent([], currency: 'EUR', parties: $parties);
        static::assertArrayNotHasKey('tax_country', $content(null)->toRow());
        static::assertNull(DocumentContent::fromRow(['billing_country' => null, 'shipping_country' => null, 'tax_country' => null, 'vat_id' => null] + $content(null)->toRow(), [])->parties);
        $parties = new DocumentParties('DE', 'AT', 'AT', 'DE123456789');
        $stored = DocumentContent::fromRow($content($parties)->toRow(), []);
        static::assertEquals($parties, $stored->parties);
        static::assertSame($content($parties)->checksum(1), $stored->checksum(1));
        static::assertNotSame($content($parties)->checksum(1), $content(null)->checksum(1));
        static::assertNotSame($content($parties)->checksum(1), $content(new DocumentParties('DE', 'AT', 'DE', 'DE123456789'))->checksum(1));
    }

    public function testTheChecksumContainsTheAddressesIfThereAreAny(): void
    {
        $address = DocumentAddress::fromModel([
            'id' => 5, 'company' => 'Müller & Söhne "Ü/1"', 'firstname' => 'Zoë', 'street' => null, 'zipcode' => 12345, 'phone' => '030 1', 'countryID' => '2', 'stateID' => null,
            'country' => new ArrayObject(['countryiso' => 'DE', 'countryname' => 'Deutschland', 'countryen' => 'GERMANY', 'areaID' => 1]), 'state' => new ArrayObject([]),
        ]);
        static::assertNotNull($address);
        static::assertArrayNotHasKey('phone', $address->toModel());
        static::assertSame([2, 0, '12345', ''], [$address->countryId, $address->stateId, $address->text('zipcode'), $address->text('street')]);
        $content = static fn (?DocumentAddress $billing): DocumentContent => new DocumentContent([], currency: 'EUR', parties: new DocumentParties('DE', 'DE', 'DE', '', $billing, $billing));
        $stored = DocumentContent::fromRow($content($address)->toRow(), []);
        static::assertEquals($address, $stored->parties?->shippingAddress);
        static::assertSame($content($address)->checksum(1), $stored->checksum(1));

        // Documents from before the addresses were stored keep their checksum
        static::assertSame($content(null)->checksum(1), DocumentContent::fromRow(['billing_address' => null, 'shipping_address' => null] + $content(null)->toRow(), [])->checksum(1));
        // Changed or unreadable
        foreach ([str_replace('Zoë', 'Zoe', $address->toJson()), '{', ''] as $changed) {
            static::assertNotSame($stored->checksum(1), DocumentContent::fromRow(['billing_address' => $changed] + $content($address)->toRow(), [])->checksum(1));
        }
    }

    public function testTaxFreeDocumentsHaveNoTax(): void
    {
        $content = DocumentContent::capture([
            ['id' => 5, 'modus' => 0, 'quantity' => 1, 'netto' => 10.0, 'price' => 11.9, 'amount_netto' => 10.0, 'amount' => 11.9, 'tax' => 19.0, 'taxID' => 1],
        ], ['taxfree' => 1], 10.0, 11.9, false);

        static::assertTrue($content->amountIsNet);
        static::assertSame([1000, 1000, 0.0], [$content->sum(false), $content->totalCents(), $content->positions[0]->taxRate]);
    }

    public function testTheChecksumSurvivesTheDatabase(): void
    {
        $content = new DocumentContent([
            new DocumentPosition(1, 5, null, DocumentPosition::PRODUCT, 0, 'SW1', 'Ä €', 3, 16.798319, 19.99, 5039, 5997, 19.0, 1),
            new DocumentPosition(2, null, 4, DocumentPosition::DISCOUNT, 2, '', 'V', 1, -0.05, -0.05, -5, -5, 0.0, 0),
        ], DocumentContent::CREATED, 7, false, true, false, true, 'USD', 1.3625);
        $strings = static fn (array $row): array => array_map(static fn (int|string|null $value): ?string => $value === null ? null : (string) $value, $row);
        $stored = DocumentContent::fromRow($strings($content->toRow()), array_map(static fn (DocumentPosition $position): DocumentPosition => DocumentPosition::fromRow($strings($position->toRow())), $content->positions));

        static::assertEquals($content, $stored);
        static::assertSame($content->checksum(1), $stored->checksum(1));
        static::assertNotSame($content->checksum(1), $content->checksum(2));
        static::assertNotSame($content->checksum(1), $content->withPositions([$content->positions[0]])->checksum(1));
    }

    /**
     * Stored with the document and kept by its parts; documents from before have none and keep their checksum.
     */
    public function testTypeOfTheVoucher(): void
    {
        $capture = static fn (?string $type): DocumentContent => DocumentContent::capture([
            ['id' => 5, 'modus' => 2, 'quantity' => 1, 'netto' => -10.0, 'price' => -10.0, 'amount_netto' => -10.0, 'amount' => -10.0, 'tax' => 0.0, 'taxID' => 0, 'articleordernumber' => 'AKTION', 'name' => 'Rabatt', 'voucher_type' => $type],
        ], [], -10.0, -10.0, false);
        $typed = $capture('discount');
        $position = $typed->positions[0];
        foreach ([$position, $position->part(1, 1, -500, -500), $position->withCents(-999, -999), $position->withInvoicePosition(3), DocumentPosition::fromRow($position->toRow())] as $copy) {
            static::assertSame('discount', $copy->voucherType);
        }
        static::assertSame('discount', $position->toModel()['voucher_type']);

        $untyped = $capture(null);
        static::assertNull($untyped->positions[0]->voucherType);
        static::assertNotSame($untyped->checksum(1), $typed->checksum(1));
        $row = $untyped->positions[0]->toRow();
        unset($row['voucher_type']);
        static::assertSame(
            hash('sha256', json_encode([1, ...array_values($untyped->toRow()), array_values($row)], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE)),
            $untyped->checksum(1),
            'as before the column existed'
        );
    }
}
