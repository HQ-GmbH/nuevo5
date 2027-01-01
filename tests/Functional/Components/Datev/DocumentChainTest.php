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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use DOMDocument;
use DOMXPath;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\DatevStatus;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\Datev\ExportConfirmations;
use Nuevo5\Components\Datev\ExportDetails;
use Nuevo5\Components\Datev\ExportDocumentList;
use Nuevo5\Components\Datev\ExportEvidence;
use Nuevo5\Components\Datev\ExportProtocol;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPosition;
use Nuevo5\Components\Document\DocumentPositions;
use Nuevo5\Components\Document\InvoiceBalances;
use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\EInvoiceResult;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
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
                static fn (array $booking): int => ($booking['debitCredit'] === 'S' ? 1 : -1) * $booking['amountCents'],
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
        static::assertSame(['documents' => 0, 'positions' => 2], $evidence['notBooked']);
        static::assertSame([['invoice', 1, 7627, true], ['cancellation', 3, 7627, true]], array_map(
            static fn (array $row): array => [$row['type'], $row['exported']['count'], $row['exported']['cents'], $row['balanced']],
            $evidence['comparison']
        ));
        $files = array_column($evidence['files'], 'sha256', 'key');
        static::assertSame(['extf', 'xmls', 'positions'], array_values(array_intersect(array_keys($files), ['extf', 'xmls', 'positions'])));
        $protocol = (new ExportProtocol($this->details(), new ExportDocumentList($this->connection), $this->getContainer()->get(HtmlToPdfRenderer::class)))->html($exportId, 'de');
        foreach ($files as $key => $hash) {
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
        static::assertSame(['documents' => 1, 'positions' => 1], $evidence['notBooked']);
        static::assertSame([['currency' => 'EUR', 'documentCents' => 0, 'bookedCents' => 0, 'differing' => 0]], $evidence['balances']);
        $row = $evidence['comparison'][0];
        static::assertSame([['count' => 1, 'cents' => 0], ['count' => 1, 'cents' => 0], ['count' => 0, 'cents' => 0], true], [$row['shop'], $row['exported'], $row['rest'], $row['balanced']]);
        static::assertStringContainsString('keine Buchung', implode(' ', $this->runs()->items($runId, [], 1, 5)['items'][0]['warnings']));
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
        // A period of its own
        $this->connection->update('s_order_documents', ['date' => '2020-02-10'], ['id' => $document->_documentRowID]);

        return (int) $document->_documentRowID;
    }

    /**
     * @return array{int, int} run and export
     */
    private function export(): array
    {
        $runs = $this->runs();
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), true, false, null, 'Test');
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
     */
    private function insertOrder(bool $freeOnly = false): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        $id = $this->copyRow('s_order', [
            'ordernumber' => $this->marker, 'status' => 0, 'cleared' => 17, 'net' => 0, 'taxfree' => 0, 'currency' => 'EUR', 'currencyFactor' => 1, 'language' => 1, 'subshopID' => 1,
            'invoice_amount' => $freeOnly ? 0 : 76.27, 'invoice_amount_net' => $freeOnly ? 0 : 66.11, 'invoice_shipping' => $freeOnly ? 0 : 4.9,
            'invoice_shipping_net' => $freeOnly ? 0 : 4.12, 'invoice_shipping_tax_rate' => 19, 'is_proportional_calculation' => 0,
        ] + $order);
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
            static::assertIsArray($row);
            $germany = (int) $this->connection->fetchOne("SELECT id FROM s_core_countries WHERE countryiso = 'DE'");
            $this->copyRow($table, ['orderID' => $id, 'countryID' => $germany, 'company' => 'Muster GmbH', 'zipcode' => '50667', 'city' => 'Köln'] + $row);
        }
        $detail = $this->connection->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
        static::assertIsArray($detail);
        $positions = [['A', 3, 19.99, 19, 1, 0], ['B', 2, 10.70, 7, 4, 0], ['V', 1, -10.0, 19, 1, 2], ['F', 1, 0.0, 19, 1, 1]];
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
