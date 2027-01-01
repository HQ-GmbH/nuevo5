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
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevLock;
use Nuevo5\Components\Datev\DatevRuns;
use Nuevo5\Components\Datev\DatevSettings;
use Nuevo5\Components\Datev\DatevSettingsStore;
use Nuevo5\Components\Datev\DocumentBookingBuilder;
use Nuevo5\Components\Datev\DocumentPackage;
use Nuevo5\Components\Datev\ExportEvidence;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use ZipArchive;

/**
 * Background runs of the DATEV export with documents of test orders: preview, trial export with files, final export
 * with lock, export of the changes only, lifting the lock, many documents with constant memory. The positions of the
 * orders are given (the document model of the shop is covered by testLoaderReadsPositionsOfTheShop).
 */
class DatevRunsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const FROM = '2020-02-01';

    private const TO = '2020-02-29';

    private Connection $connection;

    private DatevSettingsStore $store;

    private string $directory;

    private string $marker;

    /**
     * @var list<int>
     */
    private array $runIds = [];

    /**
     * Net amount of the article per order.
     *
     * @var array<int, float>
     */
    private array $nets = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->store = new DatevSettingsStore($this->connection);
        $this->directory = sys_get_temp_dir() . '/nuevo5-datev-' . bin2hex(random_bytes(4));
        $this->marker = 'n5dv' . bin2hex(random_bytes(3));
        // Documents of the demo data in or before the test period would disturb the counts and the numbers
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE date <= ?', ['2020-03-31']);
        $settings = (new DatevSettings(active: true, consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000', includePdfs: false, includeDebtors: true))->withChart('SKR03', true);
        $this->store->save($settings, 'Test');
    }

    protected function tearDown(): void
    {
        $runs = $this->runs();
        foreach ($this->runIds as $id) {
            try {
                // A finished final export cannot be deleted; the transaction of the test removes its rows
                $this->connection->update(DatevRuns::RUNS, ['status' => 'cancelled'], ['id' => $id]);
                $runs->delete($id);
            } catch (DatevException) {
            }
        }
        @rmdir($this->directory);
        parent::tearDown();
    }

    public function testPreviewTrialAndFinalExport(): void
    {
        $first = $this->insertInvoice('A', '2020-02-10', 11900);
        $second = $this->insertInvoice('B', '2020-02-20', 23800);
        $runs = $this->runs();

        // Preview: bookings and totals, no files
        $preview = $this->complete($runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, true, null, 'Test'));
        static::assertSame('done', $preview['status']);
        static::assertSame(2, $preview['total']);
        static::assertSame(['ok' => 2, 'warning' => 0, 'error' => 0], $preview['summary']['states']);
        static::assertSame(2, $preview['summary']['bookings']);
        static::assertSame([], $preview['files']);
        static::assertSame([], $preview['summary']['gaps']);
        $account = $preview['summary']['accounts'][0];
        static::assertSame('8400', $account['account']);
        static::assertSame(35700, $account['creditCents']);
        $items = $runs->items($preview['id'], [], 1, 50);
        static::assertSame(2, $items['total']);
        static::assertSame('8400', $items['items'][0]['bookings'][0]['contraAccount']);

        // Trial export: EXTF file and list of customers, nothing locked
        $trial = $this->complete($runs->create(DatevRuns::KIND_TRIAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, true, null, 'Test'));
        static::assertSame('done', $trial['status']);
        static::assertSame(['extf', 'positions', 'debtors'], array_column($trial['files'], 'key'));
        $extf = (string) file_get_contents($runs->file($trial['id'], 'extf')['path']);
        static::assertStringStartsWith('"EXTF";700;21;"Buchungsstapel";13;', $extf);
        static::assertStringContainsString('"Probe Ausgangsrechnungen Shop"', $extf);
        static::assertSame(4, substr_count($extf, "\r\n"));
        static::assertStringContainsString('119,00;"S";"EUR";;;;10000;8400;;1002;', $extf);
        $debtors = (string) file_get_contents($runs->file($trial['id'], 'debtors')['path']);
        static::assertStringStartsWith('"EXTF";700;16;"Debitoren/Kreditoren";5;', $debtors);
        static::assertStringContainsString(';"03";;;"";""' . "\r\n", $debtors);
        static::assertStringStartsWith('10000;;;;;"Sammeldebitor";"0";"Sammeldebitor";', explode("\r\n", $debtors)[2], 'Collective account: one row with its name');
        static::assertSame(['written' => 1, 'unchanged' => 0], $trial['summary']['debtors']);
        static::assertNull((new DatevLock($this->connection))->exportOf($first));

        // Final export: locks both documents in one go
        $final = $this->complete($runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        static::assertSame('done', $final['status'], (string) $final['message']);
        static::assertIsInt($final['exportId']);
        $lock = new DatevLock($this->connection);
        static::assertSame($final['exportId'], $lock->exportOf($first));
        static::assertSame($final['exportId'], $lock->exportOf($second));
        $export = $this->connection->fetchAssociative('SELECT * FROM ' . DatevLock::EXPORTS . ' WHERE id = ?', [$final['exportId']]);
        static::assertIsArray($export);
        static::assertSame(hash_file('sha256', $runs->file($final['id'], 'extf')['path']), $export['sha256']);
        static::assertSame(
            [[$first, 'DATEV ' . $final['exportId']], [$second, 'DATEV ' . $final['exportId']]],
            array_map(static fn (array $row): array => [(int) $row[0], (string) $row[1]], $this->connection->fetchAllNumeric('SELECT document_id, reference FROM ' . DocumentLog::LOG . " WHERE action = 'exported' AND document_id IN (?, ?) ORDER BY document_id", [$first, $second])),
            'The log of the documents names the export; the trial does not count'
        );

        // Nothing left, then only the new document
        $this->assertRefused('no_documents', fn () => $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        $third = $this->insertInvoice('C', '2020-02-25', 5950);
        $next = $this->complete($runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        static::assertSame(1, $next['total']);
        static::assertNotSame($final['exportId'], $lock->exportOf($third));
        // The preview shows the exported documents for information
        $again = $this->complete($runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        static::assertSame(3, $again['total']);
        static::assertSame(3, $runs->items($again['id'], [DatevRuns::STATE_EXPORTED], 1, 50)['total']);

        // Lifting the lock
        static::assertSame(2, $lock->unlock((int) $final['exportId'], 'Test', 'Korrektur', $this->store));
        static::assertNull($lock->exportOf($first));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatevSettingsStore::LOG . " WHERE action = 'unlock' AND export_id = ?", [$final['exportId']]));
    }

    public function testFinalExportFailsWithErrorsOrChangesAndLocksNothing(): void
    {
        $document = $this->insertInvoice('A', '2020-02-10', 11900);
        $this->insertInvoice('B', '2020-02-11', 99999);
        $runs = $this->runs();

        $failed = $this->complete($runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        static::assertSame('failed', $failed['status']);
        static::assertSame(1, $failed['summary']['states']['error']);
        static::assertNull((new DatevLock($this->connection))->exportOf($document));
        static::assertSame(1, $runs->items($failed['id'], [DatevRuns::STATE_ERROR], 1, 50)['total']);
        static::assertDirectoryDoesNotExist($this->directory . '/' . $failed['id'], 'The files are deleted, the messages stay');

        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE docID = ?', [$this->number('B')]);
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test');
        $this->runIds[] = $runId;
        $this->assertRefused('final_open', fn () => $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        // The document changes during the run (date only, so that it still books without errors)
        $this->connection->executeStatement("UPDATE s_order_documents SET date = '2020-02-12' WHERE id = ?", [$document]);
        $changed = $this->complete($runId);
        static::assertSame('failed', $changed['status']);
        static::assertStringContainsString('geändert', (string) $changed['message']);
        static::assertNull((new DatevLock($this->connection))->exportOf($document));
    }

    public function testChecksOfTheRequest(): void
    {
        $runs = $this->runs();
        $this->assertRefused('period', fn () => $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::TO), new DateTimeImmutable(self::FROM), false, false, null, 'Test'));
        $this->assertRefused('fiscal_year', fn () => $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable('2019-12-01'), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        $today = new DateTimeImmutable('today');
        $this->assertRefused('period_open', fn () => $runs->create(DatevRuns::KIND_FINAL, $today->modify('first day of this month'), $today, false, false, null, 'Test'));

        $this->insertInvoice('A', '2020-02-10', 11900);
        $id = $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test');
        $this->runIds[] = $id;
        $runs->cancel($id);
        static::assertSame('cancelled', $runs->run($id)['status']);
        $this->assertRefused('closed', fn () => $runs->step($id));

        $this->store->save(DatevSettings::fromStored(['active' => false] + $this->store->load()->toArray()), 'Test');
        $this->assertRefused('inactive', fn () => $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
    }

    public function testDocumentPackageAndChangedDebtorsOnly(): void
    {
        $files = $this->getContainer()->get('shopware.filesystem.private');
        $hash = 'n5dvtest' . bin2hex(random_bytes(8));
        $files->write('documents/' . $hash . '.pdf', '%PDF-1.4 test');
        try {
            $document = $this->insertInvoice('A', '2020-02-10', 11900);
            $this->connection->update('s_order_documents', ['hash' => $hash], ['id' => $document]);
            $this->insertInvoice('B', '2020-02-11', 11900);
            $runs = $this->runs();

            $trial = $this->complete($runs->create(DatevRuns::KIND_TRIAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, true, null, 'Test'));
            static::assertSame(['extf', 'positions', 'pdfs', 'debtors'], array_column($trial['files'], 'key'));
            static::assertSame(1, $trial['summary']['states']['warning'], 'The document without PDF has a warning');
            $guid = (string) $this->connection->fetchOne('SELECT guid FROM ' . DatevRuns::GUIDS . ' WHERE document_id = ?', [$document]);
            static::assertMatchesRegularExpression('/^[0-9A-F]{8}-[0-9A-F]{4}-4[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}$/', $guid);

            $zip = new ZipArchive();
            static::assertTrue($zip->open($runs->file($trial['id'], 'pdfs')['path']));
            $xml = (string) $zip->getFromName('document.xml');
            $name = 'RE_' . $this->number('A') . '_' . $document . '.pdf';
            static::assertSame('%PDF-1.4 test', $zip->getFromName($name));
            static::assertSame(2, $zip->numFiles, 'Only the PDF and document.xml, no sub-folders');
            $zip->close();
            static::assertStringContainsString('<archive xmlns="http://xml.datev.de/bedi/tps/document/v06.0"', $xml);
            static::assertStringContainsString('<document guid="' . $guid . '" type="' . DocumentPackage::TYPE_OUTGOING . '">', $xml);
            static::assertStringContainsString('<extension xsi:type="File" name="' . $name . '"/>', $xml);

            $extf = (string) file_get_contents($runs->file($trial['id'], 'extf')['path']);
            static::assertStringContainsString('"BEDI ""' . $guid . '"""', $extf);

            // The final export delivers the account; the next export of the same customer account leaves it out
            $final = $this->complete($runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, true, null, 'Test'));
            static::assertSame('done', $final['status'], (string) $final['message']);
            static::assertSame(['written' => 1, 'unchanged' => 0], $final['summary']['debtors']);
            static::assertSame($guid, (string) $this->connection->fetchOne('SELECT guid FROM ' . DatevRuns::GUIDS . ' WHERE document_id = ?', [$document]), 'The GUID stays');
            $this->insertInvoice('C', '2020-02-25', 5950);
            $next = $this->complete($runs->create(DatevRuns::KIND_TRIAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, true, null, 'Test'));
            static::assertSame(['written' => 0, 'unchanged' => 1], $next['summary']['debtors']);
            static::assertSame(['extf', 'positions'], array_column($next['files'], 'key'));
        } finally {
            $files->delete('documents/' . $hash . '.pdf');
        }
    }

    public function testStandaloneEInvoicesInTheirOwnFile(): void
    {
        $files = $this->getContainer()->get('shopware.filesystem.private');
        $prefix = 'n5dvtest' . bin2hex(random_bytes(8));
        $paths = [];
        // suffix => [status, pdf, XML file there, PDF there]
        $cases = [
            'A' => ['created', '', true, true],         // XRechnung
            'B' => ['created', 'zugferd', true, true],  // XML is in the PDF
            'C' => ['created', 'failed', true, true],   // embedding failed: the XML is the original
            'D' => ['created', '', false, true],        // original lost
            'E' => ['failed', '', false, true],         // never created
            'F' => [null, '', false, true],             // customer without e-invoice
            'G' => ['created', '', true, false],        // XML without PDF
            'H' => ['created', 'zugferd', false, true], // copy of the embedded XML lost: nothing is missing
            'I' => ['created', 'zugferd', true, false], // ZUGFeRD PDF lost: the stored XML is delivered
            'J' => ['created', 'zugferd', false, false], // both lost
        ];
        $documents = [];
        try {
            foreach ($cases as $suffix => [$status, $pdf, $withXml, $withPdf]) {
                $hash = $prefix . $suffix;
                $id = $documents[$suffix] = $this->insertInvoice($suffix, '2020-02-10', 11900);
                $this->connection->update('s_order_documents', ['hash' => $hash], ['id' => $id]);
                if ($withPdf) {
                    $files->write($paths[] = 'documents/' . $hash . '.pdf', '%PDF-1.4 ' . $suffix);
                }
                if ($withXml) {
                    $files->write($paths[] = 'documents/' . $hash . '.xml', '<xml>' . $suffix . '</xml>');
                }
                if ($status !== null) {
                    $this->connection->insert('s_nuevo5_e_invoice', [
                        'document_id' => $id, 'order_id' => 0, 'invoice_number' => (string) $this->number($suffix), 'format' => 'xrechnung',
                        'status' => $status, 'messages' => '[]', 'pdf' => $pdf, 'created_at' => '2020-02-10 10:00:00',
                    ]);
                }
            }
            $runs = $this->runs();
            $from = new DateTimeImmutable(self::FROM);
            $to = new DateTimeImmutable(self::TO);

            // The preview already reports what is missing, without writing files
            $preview = $this->complete($runs->create(DatevRuns::KIND_PREVIEW, $from, $to, true, false, null, 'Test'));
            static::assertSame([], $preview['files']);
            static::assertSame(['files' => 4, 'missing' => 3], $preview['summary']['eInvoices']);
            static::assertSame($this->expectedWarnings($documents), $this->warnings($runs, $preview['id']));

            $trial = $this->complete($runs->create(DatevRuns::KIND_TRIAL, $from, $to, true, false, null, 'Test'));
            static::assertSame('done', $trial['status'], (string) $trial['message']);
            static::assertSame(['extf', 'positions', 'pdfs', 'xmls'], array_column($trial['files'], 'key'));
            static::assertSame('E-Rechnungen_20200201_20200229_Probe.zip', $trial['files'][3]['name']);
            static::assertSame(['files' => 4, 'missing' => 3], $trial['summary']['eInvoices']);
            static::assertSame($this->expectedWarnings($documents), $this->warnings($runs, $trial['id']));

            $zip = new ZipArchive();
            static::assertTrue($zip->open($runs->file($trial['id'], 'xmls')['path']));
            static::assertSame(4, $zip->numFiles);
            foreach (['A', 'C', 'G', 'I'] as $suffix) {
                static::assertSame('<xml>' . $suffix . '</xml>', $zip->getFromName($this->fileName($documents, $suffix, 'xml')));
            }
            $zip->close();

            // The document package stays as it was: PDFs only, no reference to an XML file
            static::assertTrue($zip->open($runs->file($trial['id'], 'pdfs')['path']));
            static::assertSame(8, $zip->numFiles, 'Seven PDFs and document.xml');
            static::assertSame('%PDF-1.4 B', $zip->getFromName($this->fileName($documents, 'B', 'pdf')));
            static::assertStringNotContainsString('.xml"/>', (string) $zip->getFromName('document.xml'));
            $zip->close();

            // Without the documents there is neither a file nor a check
            $without = $this->complete($runs->create(DatevRuns::KIND_TRIAL, $from, $to, false, false, null, 'Test'));
            static::assertSame(['extf', 'positions'], array_column($without['files'], 'key'));
            static::assertSame(['files' => 0, 'missing' => 0], $without['summary']['eInvoices']);
            static::assertSame([], $this->warnings($runs, $without['id']));
        } finally {
            foreach ($paths as $path) {
                $files->delete($path);
            }
        }
    }

    /**
     * A ZIP file of e-invoices with the highest number of files is full: the next one starts, also within a run of
     * several steps, and every XML is in exactly one of them.
     */
    public function testEInvoicesAreSplitIntoSeveralFiles(): void
    {
        $files = $this->getContainer()->get('shopware.filesystem.private');
        $prefix = 'n5dvtest' . bin2hex(random_bytes(8));
        $documents = [];
        try {
            foreach (['A', 'B', 'C', 'D'] as $suffix) {
                $documents[$suffix] = $this->insertInvoice($suffix, '2020-02-10', 11900);
                $this->connection->update('s_order_documents', ['hash' => $prefix . $suffix], ['id' => $documents[$suffix]]);
                $files->write('documents/' . $prefix . $suffix . '.pdf', '%PDF-1.4 ' . $suffix);
                $files->write('documents/' . $prefix . $suffix . '.xml', '<xml>' . $suffix . '</xml>');
                $this->connection->insert('s_nuevo5_e_invoice', [
                    'document_id' => $documents[$suffix], 'order_id' => 0, 'invoice_number' => (string) $this->number($suffix), 'format' => 'xrechnung',
                    'status' => 'created', 'messages' => '[]', 'pdf' => '', 'created_at' => '2020-02-10 10:00:00',
                ]);
            }
            $runs = $this->runs();
            $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, false, null, 'Test');
            $this->runIds[] = $runId;
            $runs->step($runId, 1);
            // As if the first file had room for one more only; first by number, then by size
            foreach ([['count' => DocumentPackage::MAX_DOCUMENTS - 1], ['bytes' => DocumentPackage::MAX_BYTES]] as $full) {
                $options = json_decode((string) $runs->run($runId)['options'], true, 512, \JSON_THROW_ON_ERROR);
                static::assertIsArray($options['xmlPackage']);
                $options['xmlPackage'] = $full + $options['xmlPackage'];
                $this->connection->update(DatevRuns::RUNS, ['options' => json_encode($options, \JSON_THROW_ON_ERROR)], ['id' => $runId]);
                $runs->step($runId, isset($full['count']) ? 2 : 1);
            }
            $final = $this->complete($runId);

            static::assertSame('done', $final['status'], (string) $final['message']);
            static::assertSame(['files' => 4, 'missing' => 0], $final['summary']['eInvoices']);
            static::assertSame(['extf', 'positions', 'pdfs', 'xmls', 'xmls_2', 'xmls_3'], array_column($final['files'], 'key'), 'The PDFs are not split with them');
            static::assertSame(
                ['E-Rechnungen_20200201_20200229_Teil1.zip', 'E-Rechnungen_20200201_20200229_Teil2.zip', 'E-Rechnungen_20200201_20200229_Teil3.zip'],
                array_column(\array_slice($final['files'], 3), 'name')
            );
            foreach (['xmls' => ['A', 'B'], 'xmls_2' => ['C'], 'xmls_3' => ['D']] as $key => $suffixes) {
                $zip = new ZipArchive();
                static::assertTrue($zip->open($runs->file($runId, $key)['path']));
                static::assertSame(\count($suffixes), $zip->numFiles, $key);
                foreach ($suffixes as $suffix) {
                    static::assertSame('<xml>' . $suffix . '</xml>', $zip->getFromName($this->fileName($documents, $suffix, 'xml')));
                }
                $zip->close();
            }
        } finally {
            foreach (array_keys($documents) as $suffix) {
                $files->delete('documents/' . $prefix . $suffix . '.pdf');
                $files->delete('documents/' . $prefix . $suffix . '.xml');
            }
        }
    }

    public function testGapsInTheNumbers(): void
    {
        $this->insertInvoice('A', '2020-02-10', 11900);
        $this->insertInvoice('D', '2020-02-11', 11900);
        $preview = $this->complete($this->runs()->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));

        static::assertSame([['type' => 'invoice', 'from' => $this->number('A') + 1, 'to' => $this->number('D') - 1]], $preview['summary']['gaps']);

        // Types that share a number range fill the gaps of each other; the first type stands for the range
        $this->connection->executeStatement("UPDATE s_core_documents SET numbers = (SELECT i.numbers FROM (SELECT numbers FROM s_core_documents WHERE `key` = 'invoice') i) WHERE `key` = 'credit'");
        $this->connection->executeStatement("UPDATE s_order_documents SET type = (SELECT id FROM s_core_documents WHERE `key` = 'credit') WHERE docID = ?", [(string) $this->number('D')]);
        for ($number = $this->number('A') + 1; $number < $this->number('D') - 1; ++$number) {
            $id = $this->insertInvoice('A', '2020-02-10', 11900);
            $this->connection->update('s_order_documents', ['docID' => (string) $number], ['id' => $id]);
        }
        $preview = $this->complete($this->runs()->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test'));
        static::assertSame([['type' => 'invoice', 'from' => $this->number('D') - 1, 'to' => $this->number('D') - 1]], $preview['summary']['gaps']);
    }

    public function testManyDocumentsWithConstantMemory(): void
    {
        $order = $this->insertOrder('M');
        $type = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'invoice'");
        $values = [];
        for ($i = 1; $i <= 3000; ++$i) {
            $values[] = sprintf("('2020-03-%02d', %d, 0, %d, 11.9, %d, '')", 1 + $i % 28, $type, $order, 900000 + $i);
        }
        foreach (array_chunk($values, 500) as $chunk) {
            $this->connection->executeStatement('INSERT INTO s_order_documents (date, type, userID, orderID, amount, docID, hash) VALUES ' . implode(', ', $chunk));
        }
        $runs = $this->runs();
        $runId = $runs->create(DatevRuns::KIND_TRIAL, new DateTimeImmutable('2020-03-01'), new DateTimeImmutable('2020-03-31'), false, true, null, 'Test');
        $this->runIds[] = $runId;

        $runs->step($runId, 500);
        gc_collect_cycles();
        $afterFirst = memory_get_usage();
        while ($runs->run($runId)['status'] === 'open') {
            $runs->step($runId, 500);
        }
        gc_collect_cycles();

        static::assertLessThan(2 * 1024 * 1024, memory_get_usage() - $afterFirst);
        $run = $runs->present($runs->run($runId));
        static::assertSame('done', $run['status']);
        static::assertSame(3000, $run['summary']['states']['ok']);
        $extf = $runs->file($runId, 'extf')['path'];
        static::assertCount(3002, (array) file($extf));
        // one customer account, listed once (header, column names, one row)
        static::assertCount(3, (array) file($runs->file($runId, 'debtors')['path']));
    }

    public function testLoaderReadsPositionsOfTheShop(): void
    {
        $order = $this->connection->fetchOne('SELECT o.id FROM s_order o INNER JOIN s_order_details d ON d.orderID = o.id WHERE o.ordernumber IS NOT NULL AND o.status <> -1 ORDER BY o.id LIMIT 1');
        static::assertNotFalse($order);
        $type = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'invoice'");
        $this->connection->insert('s_order_documents', ['date' => self::FROM, 'type' => $type, 'userID' => 0, 'orderID' => (int) $order, 'amount' => 10, 'docID' => '1', 'hash' => '']);
        $id = (int) $this->connection->lastInsertId();

        $loaded = (new DatevDocumentLoader($this->connection))->load([$id, 999999999]);
        static::assertArrayHasKey($id, $loaded['documents']);
        static::assertNotSame([], $loaded['documents'][$id]->positions);
        static::assertArrayHasKey('amount_netto', $loaded['documents'][$id]->positions[0]);
        static::assertArrayHasKey(999999999, $loaded['failed']);
    }

    /**
     * The ZIP file cannot be written while the PDFs are added (first opening) or when document.xml is added at the end
     * (second opening): the final run fails and locks nothing.
     */
    #[DataProvider('failingZips')]
    public function testUnwritableZipFailsTheRun(int $opening, string $method): void
    {
        $this->withPdfs(['A'], function (array $documents) use ($opening, $method): void {
            $zip = $this->createStub(ZipArchive::class);
            $zip->method('addFile')->willReturn($method !== 'addFile');
            $zip->method('close')->willReturn($method !== 'close');
            $runs = $this->runs($opening, $zip);
            $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, false, null, 'Test');
            $this->runIds[] = $runId;
            $runs->step($runId);

            $run = $runs->present($runs->run($runId));
            static::assertSame('failed', $run['status']);
            static::assertStringContainsString('nicht vollständig geschrieben', (string) $run['message']);
            static::assertSame([], $run['files']);
            static::assertDirectoryDoesNotExist($this->directory . '/' . $runId, 'Its files take no space any more');
            static::assertNull((new DatevLock($this->connection))->exportOf($documents['A']));
            // A new run is possible at once
            $final = $this->complete($this->runs()->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, false, null, 'Test'));
            static::assertSame('done', $final['status'], (string) $final['message']);
        });
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function failingZips(): iterable
    {
        yield 'PDF not added' => [1, 'addFile'];
        yield 'PDFs not written' => [1, 'close'];
        yield 'document.xml not added' => [2, 'addFile'];
        yield 'document.xml not written' => [2, 'close'];
    }

    public function testUnwritableDocumentXmlOrCopyFailsTheRun(): void
    {
        $this->withPdfs(['A'], function (array $documents): void {
            // A directory in the place of the file: cannot be written, whoever runs the test
            foreach (['document-1.xml', 'pdf-' . $documents['A'] . '.tmp'] as $file) {
                $runs = $this->runs();
                $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, false, null, 'Test');
                $path = $this->directory . '/' . $runId . '/' . $file;
                static::assertTrue(mkdir($path));
                $run = $this->complete($runId);
                rmdir($path);
                static::assertSame('failed', $run['status'], $file);
                static::assertNull((new DatevLock($this->connection))->exportOf($documents['A']));
            }
        });
    }

    /**
     * A step killed after its files were written but before its results were stored is done again: every booking once,
     * every file there.
     */
    public function testInterruptedStepIsRepeated(): void
    {
        $this->withPdfs(['A', 'C', 'D'], function (array $documents): void {
            $runs = $this->runs();
            $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), true, true, null, 'Test');
            $this->runIds[] = $runId;
            $runs->step($runId, 1);

            // The results of the second step are lost, its files stay
            $this->connection->beginTransaction();
            $runs->step($runId, 1);
            $this->connection->rollBack();
            static::assertSame(1, (int) $runs->run($runId)['processed']);

            $final = $this->complete($runId);
            static::assertSame('done', $final['status'], (string) $final['message']);
            static::assertSame(['ok' => 3, 'warning' => 0, 'error' => 0], $final['summary']['states']);
            static::assertCount(5, (array) file($runs->file($runId, 'extf')['path']), 'Header, column names, three bookings');
            $zip = new ZipArchive();
            static::assertTrue($zip->open($runs->file($runId, 'pdfs')['path']));
            static::assertSame(4, $zip->numFiles);
            $xml = (string) $zip->getFromName('document.xml');
            foreach (array_keys($documents) as $suffix) {
                $name = $this->fileName($documents, $suffix, 'pdf');
                static::assertSame('%PDF-1.4 ' . $suffix, $zip->getFromName($name));
                static::assertSame(1, substr_count($xml, '"' . $name . '"'));
            }
            $zip->close();
        });
    }

    /**
     * Every position is a booking of its own; positions of 0.00 are shown in the run and in the file with all
     * positions, whose texts are safe for spreadsheet programs.
     */
    public function testEveryPositionInTheExport(): void
    {
        $this->insertInvoice('A', '2020-02-10', 23800);
        $positions = [
            ['quantity' => 2, 'amount_netto' => 100.0, 'tax' => 19.0, 'modus' => 0, 'articleordernumber' => 'SW10001', 'name' => '=HYPERLINK("x";"y")', 'shipping' => false],
            ['quantity' => 2, 'amount_netto' => 100.0, 'tax' => 19.0, 'modus' => 0, 'articleordernumber' => 'SW10001', 'name' => 'Artikel; zwei', 'shipping' => false],
            ['quantity' => 1, 'amount_netto' => 0.0, 'tax' => 0, 'modus' => 1, 'articleordernumber' => 'GRATIS', 'name' => 'Zugabe', 'shipping' => false],
        ];
        $runs = $this->runs(positions: $positions);
        $from = new DateTimeImmutable(self::FROM);
        $to = new DateTimeImmutable(self::TO);
        $zero = ['count' => 1, 'list' => [['type' => 'invoice', 'number' => (string) $this->number('A'), 'position' => 3, 'code' => 'GRATIS', 'name' => 'Zugabe', 'quantity' => 1.0]]];

        $preview = $runs->create(DatevRuns::KIND_PREVIEW, $from, $to, false, false, null, 'Test');
        $this->runIds[] = $preview;
        $runs->step($preview);
        $summary = $runs->present($runs->run($preview))['summary'];
        static::assertSame(2, $summary['bookings']);
        static::assertSame($zero, $summary['zeroPositions']);
        static::assertSame([2, 23800], [$summary['accounts'][0]['count'], $summary['accounts'][0]['creditCents']]);
        $item = $runs->items($preview, [], 1, 50)['items'][0];
        static::assertSame('ok', $item['state'], 'A free article is no reason for a warning');
        static::assertSame([1, 2], array_column($item['details'], 'position'));
        static::assertSame('GRATIS', $item['zeroPositions'][0]['code']);

        $final = $runs->create(DatevRuns::KIND_FINAL, $from, $to, false, false, null, 'Test');
        $this->runIds[] = $final;
        $runs->step($final);
        $run = $runs->present($runs->run($final));
        static::assertSame('done', $run['status'], (string) $run['message']);
        static::assertSame($zero, $run['summary']['zeroPositions']);
        static::assertSame(['documents' => 0, 'positions' => 1, 'amounts' => []], $run['summary']['notBooked']);
        static::assertSame(['extf', 'positions'], array_column($run['files'], 'key'));
        static::assertSame('Positionen_20200201_20200229.csv', $run['files'][1]['name']);
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT bookings FROM ' . DatevLock::EXPORTS . ' WHERE id = ?', [$run['exportId']]));

        $rows = \array_slice(explode("\r\n", (string) file_get_contents($runs->file($final, 'extf')['path'])), 2, -1);
        static::assertCount(2, $rows);
        foreach ($rows as $row) {
            static::assertStringStartsWith('119,00;"S";"EUR";;;;10000;8400;;1002;"' . $this->number('A') . '";', $row);
        }
        static::assertStringContainsString('"RE ' . $this->number('A') . ' SW10001 Artikel; zwei"', $rows[1]);
        static::assertSame(
            "\u{FEFF}Belegart;Belegnummer;Datum;Bestellnummer;Zu Rechnung;Position;Position der Rechnung;Artikelnummer;Bezeichnung;Menge;Netto;Steuersatz;Steuer;Brutto;Währung;Konto;gebucht\r\n"
            . 'Rechnung;' . $this->number('A') . ';10.02.2020;' . $this->marker . "A;;1;;SW10001;\"'=HYPERLINK(\"\"x\"\";\"\"y\"\")\";2,00;100,00;19,00;19,00;119,00;EUR;8400;ja\r\n"
            . 'Rechnung;' . $this->number('A') . ';10.02.2020;' . $this->marker . "A;;2;;SW10001;\"Artikel; zwei\";2,00;100,00;19,00;19,00;119,00;EUR;8400;ja\r\n"
            . 'Rechnung;' . $this->number('A') . ';10.02.2020;' . $this->marker . "A;;3;;GRATIS;Zugabe;1,00;0,00;0,00;0,00;0,00;EUR;;nein\r\n",
            (string) file_get_contents($runs->file($final, 'positions')['path'])
        );
    }

    /**
     * A full booking file ends with a whole document; the next one is a booking batch with its own header. A killed
     * step that had started the next file is repeated without leaving rows behind.
     */
    public function testBookingFileIsSplitBetweenDocuments(): void
    {
        foreach (['A', 'B', 'C'] as $suffix) {
            $this->insertInvoice($suffix, '2020-02-10', 11900);
        }
        $position = ['quantity' => 1, 'amount_netto' => 50.0, 'tax' => 19.0, 'modus' => 0, 'articleordernumber' => 'SW10001', 'name' => 'Artikel', 'shipping' => false];
        $runs = $this->runs(positions: [$position, $position]);
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable(self::FROM), new DateTimeImmutable(self::TO), false, false, null, 'Test');
        $this->runIds[] = $runId;
        $runs->step($runId, 1);
        // As if the file had room for one more booking only
        $options = json_decode((string) $runs->run($runId)['options'], true, 512, \JSON_THROW_ON_ERROR);
        static::assertSame(2, $options['extfBookings']);
        $this->connection->update(DatevRuns::RUNS, ['options' => json_encode(['extfBookings' => DatevRuns::MAX_BOOKINGS - 1] + $options, \JSON_THROW_ON_ERROR)], ['id' => $runId]);
        $this->connection->beginTransaction();
        $runs->step($runId, 2);
        $this->connection->rollBack();
        $runs->step($runId, 2);

        $run = $runs->present($runs->run($runId));
        static::assertSame('done', $run['status'], (string) $run['message']);
        static::assertSame(['extf', 'extf_2', 'positions'], array_column($run['files'], 'key'));
        static::assertSame(['EXTF_Buchungsstapel_20200201_20200229_Teil1.csv', 'EXTF_Buchungsstapel_20200201_20200229_Teil2.csv'], array_column(\array_slice($run['files'], 0, 2), 'name'));
        $first = explode("\r\n", (string) file_get_contents($runs->file($runId, 'extf')['path']));
        $second = explode("\r\n", (string) file_get_contents($runs->file($runId, 'extf_2')['path']));
        static::assertCount(5, $first, 'Header, column names, the two bookings of the first document');
        static::assertCount(7, $second, 'Header, column names, the other two documents');
        static::assertStringContainsString(' Teil 2"', $second[0]);
        static::assertStringContainsString('"' . $this->number('B') . '"', $second[2]);
        static::assertCount(7, (array) file($runs->file($runId, 'positions')['path']));
        $details = (string) $this->connection->fetchOne('SELECT details FROM ' . DatevSettingsStore::LOG . " WHERE action = 'finalize' AND export_id = ?", [$run['exportId']]);
        static::assertStringContainsString($run['files'][0]['sha256'], $details);
        static::assertStringContainsString($run['files'][1]['sha256'], $details);
        static::assertStringContainsString($run['files'][2]['sha256'], $details);
        $evidence = (new ExportEvidence($this->connection))->load((int) $run['exportId']);
        static::assertSame(array_column($run['files'], 'sha256', 'key'), array_column($evidence['data']['files'] ?? [], 'sha256', 'key'));
    }

    /**
     * @param list<string>                       $suffixes
     * @param callable(array<string, int>): void $test
     */
    private function withPdfs(array $suffixes, callable $test): void
    {
        $files = $this->getContainer()->get('shopware.filesystem.private');
        $prefix = 'n5dvtest' . bin2hex(random_bytes(8));
        $documents = [];
        $paths = [];
        try {
            foreach ($suffixes as $suffix) {
                $documents[$suffix] = $this->insertInvoice($suffix, '2020-02-10', 11900);
                $this->connection->update('s_order_documents', ['hash' => $prefix . $suffix], ['id' => $documents[$suffix]]);
                $files->write($paths[] = 'documents/' . $prefix . $suffix . '.pdf', '%PDF-1.4 ' . $suffix);
            }
            $test($documents);
        } finally {
            foreach ($paths as $path) {
                $files->delete($path);
            }
        }
    }

    /**
     * @param int                             $opening   which opening of a ZIP file gets $zip instead (0: none)
     * @param list<array<string, mixed>>|null $positions positions of every order
     */
    private function runs(int $opening = 0, ?ZipArchive $zip = null, ?array $positions = null): DatevRuns
    {
        // Given positions: one article at 19 % per order, with the net amount set by insertInvoice() (default 10.00)
        $nets = $this->nets;
        $loader = new DatevDocumentLoader($this->connection, static fn (int $orderId): array => $positions ?? [
            ['quantity' => 1, 'amount_netto' => $nets[$orderId] ?? 10.0, 'tax' => 19.0, 'taxID' => 1, 'modus' => 0, 'articleordernumber' => 'SW10001', 'name' => 'Artikel', 'shipping' => false],
        ]);

        $arguments = [
            $this->connection,
            $this->store,
            $loader,
            new DocumentBookingBuilder(),
            new EInvoiceSettingsReader($this->connection),
            $this->getContainer()->get('shopware.filesystem.private'),
            $this->directory,
            new NullLogger(),
            $this->getContainer()->get(DocumentLog::class),
        ];
        if ($zip === null) {
            return new DatevRuns(...$arguments);
        }
        $runs = new class(...$arguments) extends DatevRuns {
            public int $opening = 0;

            public ?ZipArchive $replacement = null;

            protected function zip(int $runId, string $file): ZipArchive
            {
                return --$this->opening === 0 && $this->replacement !== null ? $this->replacement : parent::zip($runId, $file);
            }
        };
        $runs->opening = $opening;
        $runs->replacement = $zip;

        return $runs;
    }

    /**
     * @param array<string, int> $documents
     */
    private function fileName(array $documents, string $suffix, string $extension): string
    {
        return 'RE_' . $this->number($suffix) . '_' . $documents[$suffix] . '.' . $extension;
    }

    /**
     * @param array<string, int> $documents
     *
     * @return array<int, list<string>>
     */
    private function expectedWarnings(array $documents): array
    {
        return [
            $documents['D'] => ['E-Rechnung (XML) des Belegs nicht gefunden; das Original fehlt im Export.'],
            $documents['E'] => ['E-Rechnung wurde beim Erstellen des Belegs nicht erzeugt; der Beleg steht ohne E-Rechnung im Export.'],
            $documents['G'] => ['PDF des Belegs nicht gefunden; der Beleg steht ohne Bild im Export.'],
            $documents['I'] => ['PDF des Belegs nicht gefunden; der Beleg steht ohne Bild im Export.'],
            $documents['J'] => ['PDF des Belegs nicht gefunden; der Beleg steht ohne Bild im Export.', 'E-Rechnung (XML) des Belegs nicht gefunden; das Original fehlt im Export.'],
        ];
    }

    /**
     * @return array<int, list<string>>
     */
    private function warnings(DatevRuns $runs, int $runId): array
    {
        return array_column($runs->items($runId, [DatevRuns::STATE_WARNING], 1, 50)['items'], 'warnings', 'documentId');
    }

    /**
     * @return array<string, mixed>
     */
    private function complete(int $runId): array
    {
        $this->runIds[] = $runId;
        $runs = $this->runs();
        for ($i = 0; $i < 100 && $runs->run($runId)['status'] === 'open'; ++$i) {
            $runs->step($runId, 1);
        }

        return $runs->present($runs->run($runId));
    }

    private function insertInvoice(string $suffix, string $date, int $amountCents): int
    {
        $order = $this->insertOrder($suffix);
        $this->nets[$order] = $suffix === 'B' && $amountCents === 99999 ? 200.0 : round($amountCents / 119, 2);
        $type = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'invoice'");
        $this->connection->insert('s_order_documents', [
            'date' => $date, 'type' => $type, 'userID' => 0, 'orderID' => $order, 'amount' => $amountCents / 100, 'docID' => (string) $this->number($suffix), 'hash' => '',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function number(string $suffix): int
    {
        return 800000 + \ord($suffix);
    }

    private function insertOrder(string $suffix): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        $source = (int) $order['id'];
        unset($order['id']);
        $id = $this->insertRow('s_order', array_merge($order, ['ordernumber' => $this->marker . $suffix, 'taxfree' => 0, 'net' => 0, 'currency' => 'EUR', 'currencyFactor' => 1]));
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source]);
            static::assertIsArray($row);
            unset($row['id']);
            $row['orderID'] = $id;
            $row['countryID'] = (int) $this->connection->fetchOne("SELECT id FROM s_core_countries WHERE countryiso = 'DE'");
            $this->insertRow($table, $row);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insertRow(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param callable(): mixed $action
     */
    private function assertRefused(string $reason, callable $action): void
    {
        try {
            $action();
            static::fail('Expected refusal: ' . $reason);
        } catch (DatevException $exception) {
            static::assertSame($reason, $exception->reason);
        }
    }
}
