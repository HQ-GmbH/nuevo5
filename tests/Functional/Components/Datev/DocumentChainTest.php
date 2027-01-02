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

namespace Shopware\Tests\Functional\Components\Datev;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use DOMDocument;
use DOMXPath;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\Datev\DocumentResult;
use Nuevo5\Components\Datev\ExportConfirmations;
use Nuevo5\Components\Datev\ExportDetails;
use Nuevo5\Components\Datev\ExportDocumentList;
use Nuevo5\Components\Datev\ExportEvidence;
use Nuevo5\Components\Datev\ExportProtocol;
use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\LogMessage;
use Nuevo5\Components\Datev\OssThreshold;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPosition;
use Nuevo5\Components\Document\DocumentPositions;
use Nuevo5\Components\Document\InvoiceBalances;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\EInvoiceResult;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\EInvoice\EInvoiceSettings;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use Nuevo5\Components\Order\ShippingTaxStore;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;

/**
 * The positions stored with a document are the only source: an invoice with 7 and 19 %, a voucher, shipping costs and a
 * free article, cancelled in two parts and the rest, then exported for good. Document, e-invoice, bookings, file with all
 * positions and proof of the handover agree to the cent, and everything together is zero.
 */
class DocumentChainTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private FilesystemOperator $files;

    private string $directory;

    private string $marker;

    /**
     * @var list<string>
     */
    private array $hashes = [];

    /**
     * What the template of the last document has got, in cents
     *
     * @var array{net: int, gross: int, taxes: array<string, int>, positions: list<array{int, int}>}
     */
    private array $shown = ['net' => 0, 'gross' => 0, 'taxes' => [], 'positions' => []];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->files = $this->getContainer()->get('shopware.filesystem.private');
        $this->directory = sys_get_temp_dir() . '/nuevo5-datev-' . bin2hex(random_bytes(4));
        $this->marker = 'n5c' . bin2hex(random_bytes(3));
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE date < ?', ['2020-04-01']);
        $this->configure();
    }

    protected function tearDown(): void
    {
        foreach ($this->hashes as $hash) {
            foreach ([EInvoiceService::pdfPath($hash), EInvoiceService::path($hash)] as $file) {
                if ($this->files->fileExists($file)) {
                    $this->files->delete($file);
                }
            }
        }
        foreach (glob($this->directory . '/*/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->directory . '/*') ?: [] as $directory) {
            rmdir($directory);
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function testEveryPartReadsTheSameAmounts(): void
    {
        $order = $this->insertOrder();
        $invoice = $this->create($order, 'invoice', []);
        // One of three articles at 19 %, one of two at 7 %, then everything that is left with the free article
        $this->correct($order, $invoice, [1 => 1]);
        $this->correct($order, $invoice, [2 => 1]);
        $this->correct($order, $invoice, null);
        // Nobody reads the order again: changed prices change nothing
        $this->connection->executeStatement('UPDATE s_order_details SET price = 1, quantity = 9 WHERE orderID = ?', [$order]);

        $rows = $this->connection->fetchAllAssociativeIndexed('SELECT id, docID, amount, hash FROM s_order_documents WHERE orderID = ? ORDER BY id', [$order]);
        static::assertCount(4, $rows);
        $contents = $this->getContainer()->get(DocumentPositions::class)->find(array_keys($rows));
        static::assertSame(0.0, round(array_sum(array_map(floatval(...), array_column($rows, 'amount'))), 2));

        [$runId, $exportId] = $this->export();
        $runs = $this->runs();
        $items = array_column($runs->items($runId, [], 1, 50)['items'], null, 'documentId');
        static::assertCount(4, $items);
        $lines = $this->positionFile($runs->file($runId, 'positions')['path']);
        $bookings = $this->bookingFile($runs->file($runId, 'extf')['path']);
        $number = (string) $rows[$invoice]['docID'];

        $total = ['net' => 0, 'tax' => 0, 'gross' => 0, 'booked' => 0];
        foreach ($rows as $id => $row) {
            $sign = $id === $invoice ? 1 : -1;
            $positions = $contents[$id]['content']->positions;
            $net = array_sum(array_map(static fn (DocumentPosition $position): int => $position->netCents, $positions));
            $gross = array_sum(array_map(static fn (DocumentPosition $position): int => $position->grossCents, $positions));

            // Document
            static::assertSame($sign * $gross, (int) round((float) $row['amount'] * 100), 'document ' . $id);

            // E-invoice
            $xml = $this->eInvoice((string) $row['hash']);
            static::assertSame([$net, $gross - $net, $gross, 0], [
                $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxBasisTotalAmount'),
                $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount'),
                $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount'),
                $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:RoundingAmount'),
            ], 'e-invoice ' . $id);

            // File with all positions: one row per stored position
            static::assertSame(array_map(static fn (DocumentPosition $position): array => [
                $id === $invoice ? '' : $number,
                (string) $position->position,
                (string) $position->invoicePosition,
                $position->number,
                $position->quantity,
                $position->netCents,
                $position->grossCents - $position->netCents,
                $position->grossCents,
                $position->grossCents === 0 ? 'nein' : 'ja',
            ], $positions), $lines[(string) $row['docID']], 'positions ' . $id);

            // Bookings: one per position with an amount, in the run and in the booking batch
            $amounts = array_values(array_filter(array_map(static fn (DocumentPosition $position): int => $sign * $position->grossCents, $positions)));
            static::assertSame($amounts, array_map(
                static fn (array $booking): int => ($booking['debitCredit'] === 'S' ? 1 : -1) * $booking['amount'],
                $items[$id]['bookings']
            ), 'bookings ' . $id);
            static::assertSame($amounts, $bookings[(string) $row['docID']], 'booking batch ' . $id);
            static::assertSame([$gross, $sign * $gross], [$items[$id]['amountCents'], $items[$id]['bookedCents']]);

            $total['net'] += $sign * $net;
            $total['tax'] += $sign * ($gross - $net);
            $total['gross'] += $sign * $gross;
            $total['booked'] += array_sum($amounts);
        }
        static::assertSame(['net' => 0, 'tax' => 0, 'gross' => 0, 'booked' => 0], $total);

        // Proof of the handover
        $details = $this->details()->of($exportId);
        $evidence = $details['evidence'];
        static::assertSame([['currency' => 'EUR', 'documentCents' => 0, 'bookedCents' => 0, 'differing' => 0]], $evidence['balances']);
        $amounts = array_merge(...array_values($bookings));
        static::assertSame([$evidence['debitCents'], $evidence['creditCents']], [array_sum(array_filter($amounts, static fn (int $amount): bool => $amount > 0)), -array_sum(array_filter($amounts, static fn (int $amount): bool => $amount < 0))]);
        static::assertSame(['documents' => 0, 'positions' => 2, 'amounts' => []], $evidence['notBooked']);
        static::assertSame([['invoice', 1, 7627, true], ['cancellation', 3, 7627, true]], array_map(
            static fn (array $row): array => [$row['type'], $row['exported']['count'], $row['exported']['cents'], $row['balanced']],
            $evidence['comparison']
        ));
        $files = array_column($evidence['files'], 'sha256', 'key');
        static::assertSame([], array_diff(['extf', 'positions', 'pdfs', 'xmls'], array_keys($files)));
        $protocol = (new ExportProtocol($this->details(), new ExportDocumentList($this->connection), $this->getContainer()->get(HtmlToPdfRenderer::class)))->html($exportId, 'de');
        foreach ($files as $key => $hash) {
            static::assertIsString($hash);
            static::assertSame(hash_file('sha256', $runs->file($runId, $key)['path']), $hash);
            static::assertStringContainsString($hash, $protocol);
        }
        static::assertStringContainsString('Nicht gebuchte Positionen (z. B. Betrag 0,00): 2.', $protocol);
        static::assertSame([], $this->details()->check($exportId)['findings']);
        file_put_contents($runs->file($runId, 'positions')['path'], 'x', \FILE_APPEND);
        static::assertSame(['file_changed'], array_column($this->details()->check($exportId)['findings'], 'code'));
    }

    /**
     * A document with nothing but free articles is handed over, without a booking.
     */
    public function testDocumentWithoutAnyBooking(): void
    {
        $order = $this->insertOrder(true);
        $this->create($order, 'invoice', []);
        [$runId, $exportId] = $this->export();

        $evidence = $this->details()->of($exportId)['evidence'];
        static::assertSame(['documents' => 1, 'positions' => 1, 'amounts' => []], $evidence['notBooked']);
        static::assertSame([['currency' => 'EUR', 'documentCents' => 0, 'bookedCents' => 0, 'differing' => 0]], $evidence['balances']);
        $row = $evidence['comparison'][0];
        static::assertSame([['count' => 1, 'cents' => 0], ['count' => 1, 'cents' => 0], ['count' => 0, 'cents' => 0], true], [$row['shop'], $row['exported'], $row['rest'], $row['balanced']]);
        static::assertStringContainsString('keine Buchung', implode(' ', $this->runs()->items($runId, [], 1, 5)['items'][0]['warnings']));
    }

    /**
     * Net prices, 9 x 0.44: the tax of the sum (0.75) is not the sum of the taxes (0.72). An invoice from before its
     * positions were stored and its cancellation have the same amounts on every account.
     */
    public function testOldInvoiceAndItsCancellationCancelOutOnEveryAccount(): void
    {
        $order = $this->insertOrder(positions: [['A', 9, 0.44, 19, 1, 0]], changes: ['net' => 1]);
        $invoice = $this->create($order, 'invoice', []);
        $this->forgetPositions($invoice);
        $exported = $this->accounts($invoice);
        static::assertSame([['8400', 396, 72]], \array_slice($this->shares($invoice), 0, 1));
        $cancellation = $this->create($order, 'cancellation', []);

        static::assertSame($exported, $this->accounts($invoice));
        static::assertSame([], array_filter(self::add($exported, $this->accounts($cancellation))));
    }

    /**
     * Older orders have unrounded shipping costs per tax rate. Document, stored positions and e-invoice have the same taxes.
     */
    public function testTheInvoiceShowsTheAmountsStoredWithIt(): void
    {
        $this->connection->insert('s_core_tax', ['tax' => '0', 'description' => '0 %']);
        $order = $this->insertOrder(
            positions: [['A', 4, 39.70, 19, 1, 0], ['B', 5, 44.91, 0, (int) $this->connection->lastInsertId(), 0]],
            changes: ['net' => 1, 'invoice_shipping' => 2.98, 'invoice_shipping_net' => 2.76, 'is_proportional_calculation' => 1]
        );
        $invoice = $this->create($order, 'invoice', []);
        $content = $this->getContainer()->get(DocumentPositions::class)->find([$invoice])[$invoice]['content'];
        static::assertSame([0.0, 19.0], array_column($content->taxes(), 'rate'));
        foreach ($content->positions as $position) {
            $position->taxRate > 0 || static::assertSame($position->netCents, $position->grossCents);
        }
        $shown = $this->shown;
        static::assertSame([$content->sum(true), $content->sum(false)], [$shown['net'], $shown['gross']]);
        static::assertSame($shown['gross'], $shown['net'] + array_sum($shown['taxes']));
        static::assertSame(array_values(array_filter(array_column($content->taxes(), 'tax'))), array_values($shown['taxes']));
        static::assertSame(array_map(static fn (DocumentPosition $position): array => [$position->netCents, $position->grossCents], $content->positions), $shown['positions']);

        $xml = $this->eInvoice((string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$invoice]));
        static::assertSame([array_sum($shown['taxes']), 0], [
            $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:TaxTotalAmount'),
            $this->cents($xml, '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:RoundingAmount'),
        ]);
    }

    /**
     * 0 % is the rate of a position as soon as the order stores its rates. In an older order without proportional tax it
     * may be missing and is looked up as before.
     */
    public function testZeroPercentIsARateIfTheOrderStoresItsRates(): void
    {
        foreach ([false, true] as $stores) {
            $order = $this->insertOrder(positions: [['A', 1, 119.0, 0, 1, 0], ['S', 1, 11.9, 0, 0, 4]], changes: ['invoice_shipping' => 0, 'invoice_shipping_net' => 0]);
            !$stores ?: $this->getContainer()->get(ShippingTaxStore::class)->rebuild($order, true);
            $this->create($order, 'invoice', []);
            static::assertSame([[$stores ? 11900 : 10000, 11900], [1190, 1190]], $this->shown['positions']);
        }
    }

    /**
     * 5 x 60.80 at 19 % with a voucher of 267.52 without tax: 49.32 to pay, but -1.27 net. With the option "net" that
     * would be a negative invoice, which could neither be cancelled nor booked.
     */
    public function testNoInvoiceWithANegativeAmount(): void
    {
        $order = $this->insertOrder(
            positions: [['A', 5, 60.80, 19, 1, 0], ['V', 1, -267.52, 0, 0, 2]],
            changes: ['invoice_amount' => 49.32, 'invoice_amount_net' => -1.27, 'invoice_shipping' => 12.84, 'invoice_shipping_net' => 10.79]
        );
        $this->getContainer()->get(ShippingTaxStore::class)->rebuild($order, false);
        $numbers = fn (): array => $this->connection->fetchAllKeyValue('SELECT name, number FROM s_order_number ORDER BY name');
        $before = $numbers();
        $this->assertRefused(CorrectionException::NEGATIVE_AMOUNT, fn (): int => $this->create($order, 'invoice', ['netto' => true]));
        $this->assertRefused(CorrectionException::NEGATIVE_AMOUNT, fn (): int => $this->create($order, 'credit', ['netto' => true]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$order]));
        static::assertSame($before, $numbers());

        $invoice = $this->create($order, 'invoice', []);
        static::assertSame([-127, 4932], [$this->shown['net'], $this->shown['gross']]);
        $cancellation = $this->create($order, 'cancellation', []);
        static::assertSame([], array_filter(self::add($this->accounts($invoice), $this->accounts($cancellation))));
        $this->export();
    }

    /**
     * 119.00 with a discount promotion of 20.00 without tax, which the settings would take for a multi-purpose voucher.
     * Invoice, partial and last cancellation are booked on the same account, also if the position of the order is gone.
     */
    #[TestWith(['discount', 8290])]
    #[TestWith([null, 1796])]
    public function testTypeOfTheVoucherIsStoredWithTheDocument(?string $type, int $account): void
    {
        $store = new DatevSettingsStore($this->connection);
        [$settings] = DatevSettings::validate(['taxFreeVouchersMultiPurpose' => true], $store->load());
        $store->save($settings, 'Test');
        $order = $this->insertOrder(
            positions: [['A', 2, 59.5, 19, 1, 0], ['V', 1, -20.0, 0, 0, 2]],
            changes: ['invoice_amount' => 99, 'invoice_amount_net' => 80, 'invoice_shipping' => 0, 'invoice_shipping_net' => 0]
        );
        $this->getContainer()->get(ShippingTaxStore::class)->rebuild($order, false);
        $this->connection->update('s_order_details', ['voucher_type' => $type], ['orderID' => $order, 'modus' => 2]);

        $invoice = $this->create($order, 'invoice', []);
        static::assertSame([8400 => 11900, $account => -2000], $this->accounts($invoice));
        $this->connection->executeStatement('DELETE FROM s_order_details WHERE orderID = ? AND modus = 2', [$order]);
        $this->correct($order, $invoice, [1 => 1]);
        $part = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_order_documents WHERE orderID = ?', [$order]);
        static::assertSame([8400 => -5950, $account => 1000], $this->accounts($part));
        $this->correct($order, $invoice, null);
        $rest = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_order_documents WHERE orderID = ?', [$order]);
        static::assertSame([], array_filter(self::add(self::add($this->accounts($invoice), $this->accounts($part)), $this->accounts($rest))));
        foreach ($this->getContainer()->get(DocumentPositions::class)->find([$invoice, $part, $rest]) as $document) {
            static::assertTrue($document['intact']);
            static::assertSame([null, $type], array_map(static fn (DocumentPosition $position): ?string => $position->voucherType, $document['content']->positions));
        }

        [$runId] = $this->export();
        $number = (string) $this->connection->fetchOne('SELECT docID FROM s_order_documents WHERE id = ?', [$invoice]);
        static::assertSame([11900, -2000], $this->bookingFile($this->runs()->file($runId, 'extf')['path'])[$number]);
    }

    /**
     * Net prices: the tax is rounded per piece as in the cart, or per line, depending on the setting. Both are an e-invoice.
     */
    public function testEInvoiceOfSeveralPiecesWithNetPrices(): void
    {
        $order = $this->insertOrder(positions: [['A', 6, 12.39, 19, 1, 0]], changes: ['net' => 1, 'invoice_shipping' => 4.53, 'invoice_shipping_net' => 3.81]);
        $invoice = $this->create($order, 'invoice', []);
        $gross = $this->shown['gross'];
        static::assertContains($gross, [9297, 9300]);
        $this->correct($order, $invoice, [1 => 1]);
        $this->correct($order, $invoice, null);
        $sum = 0;
        foreach ($this->connection->fetchFirstColumn('SELECT hash FROM s_order_documents WHERE orderID = ? ORDER BY id', [$order]) as $index => $hash) {
            $cents = $this->cents($this->eInvoice((string) $hash), '//ram:SpecifiedTradeSettlementHeaderMonetarySummation/ram:DuePayableAmount');
            static::assertSame($index === 0 ? $gross : $cents, $cents);
            $sum += $index === 0 ? $cents : -$cents;
        }
        static::assertSame(0, $sum);
    }

    /**
     * The customer changes his address after the invoice. Document, e-invoice and DATEV export of the cancellation have
     * the one of the invoice, an invoice from before the addresses were stored has the one of the order.
     */
    public function testAddressesAreThoseOfTheInvoice(): void
    {
        $order = $this->insertOrder();
        $invoice = $this->create($order, 'invoice', []);
        $old = $this->insertOrder();
        $oldInvoice = $this->create($old, 'invoice', []);
        $this->forgetPositions($oldInvoice);
        foreach ([$order, $old] as $id) {
            $this->connection->update('s_order_billingaddress', ['company' => 'Neu AG', 'zipcode' => '20095', 'city' => 'Hamburg', 'street' => 'Neuer Weg 2'], ['orderID' => $id]);
            $this->connection->update('s_order_shippingaddress', ['company' => 'Lager Neu', 'zipcode' => '80331', 'city' => 'München'], ['orderID' => $id]);
        }

        $html = '';
        $events = $this->getContainer()->get('events');
        $listener = new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', static function (Enlight_Event_EventArgs $args) use (&$html): void {
            $html = (string) $args->getReturn();
        });
        $events->registerListener($listener);
        try {
            foreach ([$order => ['Muster GmbH', 'Köln', 'Köln'], $old => ['Neu AG', 'Hamburg', 'München']] as $id => [$company, $city, $delivery]) {
                $html = '';
                $cancellation = $this->create($id, 'cancellation', []);
                static::assertStringContainsString($company, $html);
                static::assertStringContainsString($city, $html);
                static::assertStringNotContainsString($company === 'Neu AG' ? 'Muster GmbH' : 'Neu AG', $html);
                $document = $this->loader()->load([$cancellation])['documents'][$cancellation];
                static::assertSame([$company, $company, $city], [$document->customerName, $document->address['company'], $document->address['city']]);
                $xml = $this->eInvoice((string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$cancellation]));
                static::assertSame([$company, $city, $delivery], [
                    $xml->evaluate('string(//ram:BuyerTradeParty/ram:Name)'),
                    $xml->evaluate('string(//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CityName)'),
                    $xml->evaluate('string(//ram:ShipToTradeParty/ram:PostalTradeAddress/ram:CityName)'),
                ]);
            }
        } finally {
            $events->removeListener($listener);
        }
        static::assertSame('Muster GmbH', $this->loader()->load([$invoice])['documents'][$invoice]->customerName);
        static::assertSame('Neu AG', $this->loader()->load([$oldInvoice])['documents'][$oldInvoice]->customerName);
    }

    /**
     * The customer moves to Austria after the invoice, and the shop starts to charge Austrian tax.
     */
    public function testCountriesAndVatIdAreThoseOfTheInvoice(): void
    {
        $order = $this->insertOrder();
        $this->connection->update('s_order_billingaddress', ['ustid' => 'DE123456789'], ['orderID' => $order]);
        $invoice = $this->create($order, 'invoice', []);
        $old = $this->insertOrder();
        $oldInvoice = $this->create($old, 'invoice', []);
        $this->forgetPositions($oldInvoice);

        $austria = (int) $this->connection->fetchOne("SELECT id FROM s_core_countries WHERE countryiso = 'AT'");
        foreach ([$order, $old] as $id) {
            $this->connection->update('s_order_billingaddress', ['countryID' => $austria, 'ustid' => 'ATU12345678'], ['orderID' => $id]);
            $this->connection->update('s_order_shippingaddress', ['countryID' => $austria], ['orderID' => $id]);
        }
        $this->connection->insert('s_core_tax_rules', ['groupID' => 1, 'countryID' => $austria, 'customer_groupID' => 1, 'tax' => '20', 'name' => 'AT', 'active' => 1]);
        $cancellation = $this->create($order, 'cancellation', []);

        $loader = $this->loader();
        static::assertContains('AT', $loader->ossCountries('DE'));
        $documents = $loader->load([$invoice, $cancellation, $oldInvoice])['documents'];
        foreach ([$invoice, $cancellation] as $id) {
            static::assertSame(['DE', 'DE', 'DE', 'DE123456789'], [$documents[$id]->billingCountry, $documents[$id]->shippingCountry, $documents[$id]->taxCountry, $documents[$id]->vatId]);
        }
        static::assertSame(['AT', 'AT', null, 'ATU12345678'], [$documents[$oldInvoice]->billingCountry, $documents[$oldInvoice]->shippingCountry, $documents[$oldInvoice]->taxCountry, $documents[$oldInvoice]->vatId]);
        static::assertSame([], array_filter(self::add($this->accounts($invoice), $this->accounts($cancellation))));
        static::assertArrayHasKey('8400', $this->accounts($invoice));
        static::assertArrayHasKey('8320', $this->accounts($oldInvoice));

        $xml = $this->eInvoice((string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$cancellation]));
        static::assertSame('DE', $xml->evaluate('string(//ram:BuyerTradeParty/ram:PostalTradeAddress/ram:CountryID)'));
        static::assertSame('DE123456789', $xml->evaluate('string(//ram:BuyerTradeParty/ram:SpecifiedTaxRegistration/ram:ID)'));

        // Only the old invoice counts for Austria
        $status = (new OssThreshold($this->connection))->status(new DatevSettings(), 'DE', ['AT'], new DateTimeImmutable('2020-06-01'));
        static::assertSame([['country' => 'AT', 'cents' => 6611, 'taxRules' => true]], $status['countries']);

        // New orders to Austria have its tax
        $next = $this->create($this->insertOrder(changes: [], country: $austria), 'invoice', []);
        static::assertSame('AT', $loader->load([$next])['documents'][$next]->taxCountry);
    }

    public function testPartsOfAnInvoiceInAForeignCurrencyAddUpInEuro(): void
    {
        $order = $this->insertOrder(positions: [['A', 9, 1.0, 19, 1, 0]], changes: ['currency' => 'USD', 'currencyFactor' => 1.1625, 'invoice_shipping' => 0]);
        $invoice = $this->create($order, 'invoice', []);
        for ($part = 1; $part < 9; ++$part) {
            $this->correct($order, $invoice, [1 => 1]);
        }
        $this->correct($order, $invoice, null);

        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_order_documents WHERE orderID = ? ORDER BY id', [$order]));
        static::assertCount(10, $ids);
        $sum = [];
        foreach ($ids as $id) {
            $sum = self::add($sum, $this->accounts($id));
        }
        static::assertSame(['8400' => 0], $sum);
        static::assertSame(['8400' => 774], $this->accounts($invoice));
        static::assertSame(['8400' => -86], $this->accounts($ids[1]));
    }

    /**
     * 1.00 at 300 per EUR is less than half a cent: not booked, but named with its amount.
     */
    public function testAmountsThatAreNotBookedAreAddedUp(): void
    {
        $order = $this->insertOrder(positions: [['A', 1, 1.0, 19, 1, 0]], changes: ['currency' => 'USD', 'currencyFactor' => 300, 'invoice_shipping' => 0]);
        $this->create($order, 'invoice', []);
        $exportId = $this->export()[1];

        static::assertSame(['documents' => 1, 'positions' => 1, 'amounts' => [['currency' => 'USD', 'cents' => 100]]], $this->details()->of($exportId)['evidence']['notBooked']);
        static::assertStringContainsString('Summe der nicht gebuchten Beträge ohne Vorzeichen: 1,00 USD.', $this->protocol($exportId, 'de'));
        static::assertStringContainsString('Sum of the amounts not booked, without sign: 1.00 USD.', $this->protocol($exportId, 'en'));
    }

    /**
     * The log keeps its German text and has the same as code and values for other languages.
     */
    public function testTheEnglishProtocolTranslatesLogAndHints(): void
    {
        $order = $this->insertOrder();
        $this->create($order, 'invoice', ['date' => '09.02.2020']);
        [$runId, $exportId] = $this->export(LogMessage::USER_CONSOLE);
        $item = $this->runs()->items($runId, [], 1, 5)['items'][0];
        $index = array_search(['code' => 'printed_date', 'values' => ['printed' => '2020-02-09', 'created' => '2020-02-10']], $item['warningCodes'], true);
        static::assertIsInt($index);
        static::assertStringContainsString('Auf dem Beleg steht das Datum 09.02.2020.', $item['warnings'][$index]);

        $german = $this->protocol($exportId, 'de');
        static::assertStringContainsString('Auf dem Beleg steht das Datum 09.02.2020.', $german);
        static::assertStringContainsString('Zeitraum 2020-02-01 bis 2020-02-29', $german);
        static::assertStringContainsString('von Konsole', $german);
        $english = $this->protocol($exportId, 'en');
        static::assertStringContainsString('The date on the document is 09/02/2020.', $english);
        static::assertStringContainsString('Period 01/02/2020 to 29/02/2020, ', $english);
        static::assertStringContainsString('by Console', $english);
        static::assertStringNotContainsString('Auf dem Beleg steht', $english);

        // Entries from before the codes
        $this->connection->executeStatement('UPDATE s_nuevo5_datev_log SET message = NULL WHERE export_id = ?', [$exportId]);
        static::assertStringContainsString('Zeitraum 2020-02-01 bis 2020-02-29', $this->protocol($exportId, 'en'));
    }

    public function testAChangedCorrectionIsNamed(): void
    {
        $order = $this->insertOrder();
        $invoice = $this->create($order, 'invoice', []);
        $this->correct($order, $invoice, [1 => 1]);
        $correction = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_order_documents WHERE orderID = ?', [$order]);
        $this->connection->executeStatement('UPDATE s_nuevo5_document_positions SET amount_gross = 0.01 WHERE document_id = ? AND position = 1', [$correction]);

        $balance = $this->getContainer()->get(InvoiceBalances::class)->byId($order, $invoice, true);
        static::assertNotNull($balance);
        static::assertSame([CorrectionException::CORRECTIONS_CHANGED, null, false], [$balance->problem, $balance->content, $balance->covered]);
        $this->assertRefused(CorrectionException::CORRECTIONS_CHANGED, fn () => $this->correct($order, $invoice, [1 => 1]));

        // The invoice itself: this is the reason as well, not that nothing is left
        $this->connection->executeStatement('UPDATE s_nuevo5_document_positions SET amount_gross = 0.01 WHERE document_id = ? AND position = 1', [$invoice]);
        $this->assertRefused(CorrectionException::POSITIONS_CHANGED, fn () => $this->correct($order, $invoice, [1 => 1]));
    }

    public function testACancellationNeedsAnInvoice(): void
    {
        $order = $this->insertOrder();
        $this->assertRefused(CorrectionException::INVOICE_MISSING, fn () => $this->create($order, 'cancellation', []));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$order]));

        // A credit note needs none, and plugins decide on their own
        $this->create($order, 'credit', []);
        $this->create($order, 'cancellation', ['_allowMultipleDocuments' => true]);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_documents WHERE orderID = ?', [$order]));
    }

    /**
     * A plugin that changes the taxes of the document keeps them.
     */
    public function testTaxesOfAPluginStayOnTheInvoice(): void
    {
        $order = $this->insertOrder();
        $listener = new Enlight_Event_Handler_Default('Shopware_Models_Order_Document_Filter_Parameters', static function (Enlight_Event_EventArgs $args): array {
            $parameters = $args->getReturn();
            $parameters['tax'] = ['19.00' => 9.48, '5.00' => 1.0];

            return $parameters;
        });
        $events = $this->getContainer()->get('events');
        $events->registerListener($listener);
        try {
            $this->create($order, 'invoice', []);
        } finally {
            $events->removeListener($listener);
        }
        static::assertSame(['19.00' => 948 + 78, '5.00' => 100], $this->shown['taxes']);
    }

    private function assertRefused(string $reason, callable $work): void
    {
        try {
            $work();
        } catch (CorrectionException $exception) {
            static::assertSame($reason, $exception->reason);

            return;
        }
        static::fail('Expected: ' . $reason);
    }

    /**
     * As for a document from before its positions were stored.
     */
    private function forgetPositions(int $document): void
    {
        $this->connection->delete(DocumentPositions::POSITIONS, ['document_id' => $document]);
        $this->connection->delete(DocumentPositions::CONTENTS, ['document_id' => $document]);
    }

    private function loader(): DatevDocumentLoader
    {
        return new DatevDocumentLoader($this->connection, null, $this->getContainer()->get(DocumentPositions::class));
    }

    private function build(int $document): DocumentResult
    {
        $loaded = $this->loader()->load([$document]);
        static::assertSame([], $loaded['failed']);
        $result = (new DocumentBookingBuilder())->build($loaded['documents'][$document], (new DatevSettingsStore($this->connection))->load(), new EInvoiceSettings(sellerCountry: 'DE'), $this->loader()->ossCountries('DE'));
        static::assertSame([], $result->errors);

        return $result;
    }

    /**
     * @return array<int|string, int> cents in EUR per contra account, positive if the customer is debited
     */
    private function accounts(int $document): array
    {
        $accounts = [];
        foreach ($this->build($document)->bookings as $booking) {
            $accounts[$booking->contraAccount] = ($accounts[$booking->contraAccount] ?? 0) + ($booking->debitCredit === Booking::DEBIT ? 1 : -1) * ($booking->baseAmountCents ?? $booking->amountCents);
        }

        return $accounts;
    }

    /**
     * @return list<array{string, int, int}> account, net and tax per booking
     */
    private function shares(int $document): array
    {
        $result = $this->build($document);

        return array_map(static fn (Booking $booking, array $detail): array => [$booking->contraAccount, $detail['net'], $detail['tax']], $result->bookings, $result->details);
    }

    /**
     * @param array<int|string, int> $first
     * @param array<int|string, int> $second
     *
     * @return array<int|string, int>
     */
    private static function add(array $first, array $second): array
    {
        foreach ($second as $account => $cents) {
            $first[$account] = ($first[$account] ?? 0) + $cents;
        }

        return $first;
    }

    private function protocol(int $exportId, string $language): string
    {
        return (new ExportProtocol($this->details(), new ExportDocumentList($this->connection), $this->getContainer()->get(HtmlToPdfRenderer::class)))->html($exportId, $language);
    }

    /**
     * @param array<int, int>|null $quantities null: everything that is left
     */
    private function correct(int $order, int $invoice, ?array $quantities): void
    {
        $balance = $this->getContainer()->get(InvoiceBalances::class)->byId($order, $invoice, true);
        static::assertNotNull($balance);
        $this->create($order, 'cancellation', [DocumentCorrections::SELECTION => [
            'invoiceId' => $invoice, 'state' => $balance->state(), 'everything' => $quantities === null, 'quantities' => $quantities ?? [], 'amounts' => [],
        ]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function create(int $order, string $type, array $config): int
    {
        $typeId = (int) $this->connection->fetchOne('SELECT id FROM s_core_documents WHERE `key` = ?', [$type]);
        $document = Shopware_Components_Document::initDocument($order, $typeId, $config + [
            'netto' => false, 'bid' => '', 'date' => '10.02.2020', 'delivery_date' => '10.02.2020', 'shippingCostsAsPosition' => true, '_renderer' => 'pdf', '_preview' => false,
        ]);
        $document->render();
        $this->hashes[] = (string) $document->_documentHash;
        $cents = static fn (mixed $amount): int => (int) round((float) $amount * 100);
        $order = $document->_order;
        [$taxes, $positions] = [$order->__get('tax'), $order->__get('positions')];
        static::assertIsArray($taxes);
        static::assertInstanceOf(ArrayObject::class, $positions);
        $this->shown = [
            'net' => $cents($order->__get('amountNetto')),
            'gross' => $cents($order->__get('amount')),
            'taxes' => array_map($cents, $taxes),
            'positions' => array_values(array_map(static fn (mixed $position): array => [$cents($position['amount_netto']), $cents($position['amount'])], $positions->getArrayCopy())),
        ];
        // A period of its own
        $id = (int) $document->_documentRowID;
        $this->connection->update('s_order_documents', ['date' => '2020-02-10'], ['id' => $id]);

        return $id;
    }

    /**
     * @return array{int, int} run and export
     */
    private function export(string $userName = 'Test'): array
    {
        $runs = $this->runs();
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), true, false, null, $userName);
        for ($i = 0; $i < 20 && $runs->run($runId)['status'] === 'open'; ++$i) {
            $runs->step($runId, 2);
        }
        $run = $runs->run($runId);
        static::assertSame('done', $run['status'], $run['message'] . print_r($runs->items($runId, [DatevRuns::STATE_ERROR], 1, 5), true));

        return [$runId, (int) $run['export_id']];
    }

    private function runs(): DatevRuns
    {
        return new DatevRuns(
            $this->connection,
            new DatevSettingsStore($this->connection),
            new DatevDocumentLoader($this->connection, null, $this->getContainer()->get(DocumentPositions::class)),
            new DocumentBookingBuilder(),
            new EInvoiceSettingsReader($this->connection),
            $this->files,
            $this->directory,
            new NullLogger(),
            $this->getContainer()->get(DocumentLog::class),
        );
    }

    private function details(): ExportDetails
    {
        $store = new DatevSettingsStore($this->connection);

        return new ExportDetails($this->connection, $this->runs(), $this->getContainer()->get(DatevStatus::class), $store, new ExportEvidence($this->connection), new ExportConfirmations($this->connection, $store));
    }

    /**
     * @return array<string, list<array{string, string, string, string, int, int, int, int, string}>> by document number
     */
    private function positionFile(string $path): array
    {
        $cents = static fn (string $amount): int => (int) round((float) str_replace(',', '.', $amount) * 100);
        $result = [];
        $handle = fopen($path, 'r');
        static::assertIsResource($handle);
        $header = fgetcsv($handle, null, ';', '"', '');
        static::assertIsArray($header);
        $header[0] = str_replace("\u{FEFF}", '', (string) $header[0]);
        while (\is_array($data = fgetcsv($handle, null, ';', '"', ''))) {
            $row = array_combine(array_map(strval(...), $header), array_map(strval(...), $data));
            $result[$row['Belegnummer']][] = [
                $row['Zu Rechnung'], $row['Position'], $row['Position der Rechnung'], $row['Artikelnummer'], (int) $row['Menge'],
                $cents($row['Netto']), $cents($row['Steuer']), $cents($row['Brutto']), $row['gebucht'],
            ];
        }
        fclose($handle);

        return $result;
    }

    /**
     * @return array<string, list<int>> amounts by document number, credits negative
     */
    private function bookingFile(string $path): array
    {
        $result = [];
        foreach (\array_slice(explode("\r\n", (string) file_get_contents($path)), 2, -1) as $line) {
            $row = str_getcsv($line, ';', '"', '');
            $result[(string) $row[10]][] = ($row[1] === 'S' ? 1 : -1) * (int) round((float) str_replace(',', '.', (string) $row[0]) * 100);
        }

        return $result;
    }

    private function eInvoice(string $hash): DOMXPath
    {
        $eInvoice = $this->getContainer()->get(EInvoiceService::class)->findByHash($hash);
        static::assertNotNull($eInvoice);
        static::assertSame(EInvoiceResult::STATUS_CREATED, $eInvoice['status'], implode(' ', $eInvoice['messages']));
        $xml = $this->files->read((string) $eInvoice['file']);
        static::assertNotSame('', $xml);
        $document = new DOMDocument();
        static::assertTrue($document->loadXML($xml, \LIBXML_NONET));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('ram', CiiWriter::NS_RAM);

        return $xpath;
    }

    private function cents(DOMXPath $xml, string $path): int
    {
        return (int) round((float) $xml->evaluate('string(' . $path . ')') * 100);
    }

    private function configure(): void
    {
        $settings = new DatevSettings(active: true, consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000', includePdfs: true);
        (new DatevSettingsStore($this->connection))->save($settings->withChart('SKR03', true), 'Test');
        foreach ([
            'nuevo5EInvoiceActive' => true, 'nuevo5EInvoiceFormat' => 'xrechnung', 'nuevo5EInvoiceSellerName' => 'Beispiel Handel GmbH',
            'nuevo5EInvoiceSellerStreet' => 'Musterstraße 1', 'nuevo5EInvoiceSellerPostcode' => '10115', 'nuevo5EInvoiceSellerCity' => 'Berlin',
            'nuevo5EInvoiceSellerCountry' => 'DE', 'nuevo5EInvoiceSellerVatId' => 'DE123456789', 'nuevo5EInvoiceSellerEmail' => 'rechnung@example.com',
            'nuevo5EInvoiceContactName' => 'Buchhaltung', 'nuevo5EInvoiceContactPhone' => '+49 30 1234567', 'nuevo5EInvoiceContactEmail' => 'buchhaltung@example.com',
            'nuevo5EInvoiceIban' => 'DE89370400440532013000', 'nuevo5EInvoiceZugferdPdf' => false, 'nuevo5EInvoiceReverseChargeTaxIds' => [],
        ] as $name => $value) {
            $element = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
            static::assertGreaterThan(0, $element, $name);
            $this->connection->delete('s_core_config_values', ['element_id' => $element, 'shop_id' => 1]);
            $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize($value)]);
        }
    }

    /**
     * 3 x 19.99 (19 %), 2 x 10.70 (7 %), voucher -10.00 (19 %), a free article, shipping 4.90 (19 %) = 76.27, or the free
     * article only.
     *
     * @param list<array{string, int, float, int, int, int}>|null $positions suffix, quantity, price, tax rate, tax and mode
     * @param array<string, float|int|string>                     $changes   of the order
     */
    private function insertOrder(bool $freeOnly = false, ?array $positions = null, array $changes = [], ?int $country = null): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        $id = $this->copyRow('s_order', $changes + [
            'ordernumber' => $this->marker, 'status' => 0, 'cleared' => 17, 'net' => 0, 'taxfree' => 0, 'currency' => 'EUR', 'currencyFactor' => 1, 'language' => 1, 'subshopID' => 1,
            'invoice_amount' => $freeOnly ? 0 : 76.27, 'invoice_amount_net' => $freeOnly ? 0 : 66.11, 'invoice_shipping' => $freeOnly ? 0 : 4.9,
            'invoice_shipping_net' => $freeOnly ? 0 : 4.12, 'invoice_shipping_tax_rate' => 19, 'is_proportional_calculation' => 0,
        ] + $order);
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
            static::assertIsArray($row);
            $germany = (int) $this->connection->fetchOne("SELECT id FROM s_core_countries WHERE countryiso = 'DE'");
            $this->copyRow($table, ['orderID' => $id, 'countryID' => $country ?? $germany, 'company' => 'Muster GmbH', 'zipcode' => '50667', 'city' => 'Köln'] + $row);
        }
        $detail = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
        static::assertIsArray($detail);
        $positions ??= [['A', 3, 19.99, 19, 1, 0], ['B', 2, 10.70, 7, 4, 0], ['V', 1, -10.0, 19, 1, 2], ['F', 1, 0.0, 19, 1, 1]];
        foreach ($freeOnly ? [$positions[3]] : $positions as [$suffix, $quantity, $price, $rate, $taxId, $modus]) {
            $this->copyRow('s_order_details', [
                'orderID' => $id, 'ordernumber' => $this->marker, 'articleordernumber' => $this->marker . $suffix, 'name' => 'Position ' . $suffix,
                'quantity' => $quantity, 'price' => $price, 'tax_rate' => $rate, 'taxID' => $taxId, 'modus' => $modus,
            ] + $detail);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function copyRow(string $table, array $row): int
    {
        unset($row['id']);
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_keys($row));
        $this->connection->executeStatement(
            'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }
}
