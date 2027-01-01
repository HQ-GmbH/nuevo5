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
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Datev\DatevDocumentLoader;
use Nuevo5\Components\Datev\DatevException;
use Nuevo5\Components\Datev\DatevLock;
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
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Stringable;
use ZipArchive;

/**
 * Proof of the handover of a final DATEV export: what was handed over, compared with the shop, with the checksums of
 * all files, unchanged later on; gaps in the numbers, reversed and repeated exports, downloads, the confirmation of the
 * import, and exports made before the proof existed.
 */
class ExportEvidenceTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    private FilesystemOperator $files;

    private DatevSettingsStore $store;

    private string $directory;

    private string $marker;

    /**
     * @var list<string>
     */
    private array $paths = [];

    /**
     * Net amount of the article per order
     *
     * @var array<int, float>
     */
    private array $nets = [];

    private int $orders = 0;

    private LoggerInterface $logger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = new class() extends AbstractLogger {
            public string $text = '';

            /**
             * @param array<mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->text .= $message . ' ' . ($context['exception'] ?? '') . "\n";
            }
        };
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->files = $this->getContainer()->get('shopware.filesystem.private');
        $this->store = new DatevSettingsStore($this->connection);
        $this->directory = sys_get_temp_dir() . '/nuevo5-datev-' . bin2hex(random_bytes(4));
        $this->marker = 'n5dn' . bin2hex(random_bytes(3));
        $this->connection->executeStatement('DELETE FROM s_order_documents WHERE date < ?', ['2020-04-01']);
        $this->store->save((new DatevSettings(active: true, consultantNumber: '1234567', clientNumber: '10001', collectiveDebtor: '10000', includePdfs: false, includeDebtors: true))->withChart('SKR03', true), 'Test');
    }

    protected function tearDown(): void
    {
        foreach ($this->paths as $path) {
            $this->files->delete($path);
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

    public function testComparesTheExportWithTheShop(): void
    {
        $order = $this->order('EUR', 29750);
        $invoice = $this->document('invoice', '2020-02-03', 29750, '801007', $order);
        $this->document('invoice', '2020-02-20', 11900, '801008');
        $first = $this->export('2020-02-01', '2020-02-15');
        static::assertSame([], $this->details()->of($first)['evidence']['numberRanges'][0]['gaps']);

        // Two partial cancellations of the same invoice, a credit note and a custom type in the second half
        foreach ([[11900, '804001', '2020-02-16'], [5950, '804002', '2020-02-17']] as [$cents, $number, $date]) {
            $id = $this->document('cancellation', $date, -$cents, $number);
            $this->connection->insert(DocumentLog::DOCUMENTS, ['document_id' => $id, 'reference_document_id' => $invoice, 'reference_number' => '801007', 'created_at' => $date . ' 10:00:00']);
        }
        $this->document('credit', '2020-02-18', 5950, '802001');
        $this->connection->insert('s_core_documents', ['name' => 'Anzahlung', 'template' => 'index.tpl', 'numbers' => 'n5_test', '`left`' => 25, '`right`' => 10, '`top`' => 20, '`bottom`' => 20, 'pagebreak' => 10, '`key`' => 'n5_deposit']);
        $this->document('n5_deposit', '2020-02-19', 10000, '900001');
        $this->document('delivery_note', '2020-02-19', 10000, '803001');
        $second = $this->export('2020-02-01', '2020-02-29');

        $evidence = $this->details()->of($second)['evidence'];
        static::assertSame([
            ['invoice', ['count' => 2, 'cents' => 41650], ['count' => 1, 'cents' => 29750], ['count' => 1, 'cents' => 11900], ['count' => 0, 'cents' => 0], true],
            ['credit', ['count' => 1, 'cents' => 5950], ['count' => 0, 'cents' => 0], ['count' => 1, 'cents' => 5950], ['count' => 0, 'cents' => 0], true],
            ['cancellation', ['count' => 2, 'cents' => 17850], ['count' => 0, 'cents' => 0], ['count' => 2, 'cents' => 17850], ['count' => 0, 'cents' => 0], true],
            ['n5_deposit', ['count' => 1, 'cents' => 10000], ['count' => 0, 'cents' => 0], ['count' => 0, 'cents' => 0], ['count' => 1, 'cents' => 10000], true],
        ], array_map(static fn (array $row): array => [$row['type'], $row['shop'], $row['earlier'], $row['exported'], $row['rest'], $row['balanced']], $evidence['comparison']));
        static::assertSame([['currency' => 'EUR', 'documentCents' => -11900, 'bookedCents' => -11900, 'differing' => 0]], $evidence['balances']);
        static::assertSame([4, 11900, 23800], [$evidence['documents'], $evidence['debitCents'], $evidence['creditCents']]);

        // The rest is named, but is not a document of the run
        $run = (int) $evidence['export']['runId'];
        static::assertSame(4, $this->runs()->items($run, [], 1, 50)['total']);
        $left = $this->runs()->items($run, [DatevRuns::STATE_LEFT], 1, 50)['items'];
        static::assertSame([['900001', 'Anzahlung', 'type']], array_map(static fn (array $item): array => [$item['number'], $item['typeName'], $item['leftReason']], $left));
        $items = array_column($this->runs()->items($run, [], 1, 50)['items'], null, 'number');
        static::assertSame(['801007', '801007', null], [$items['804001']['referenceNumber'], $items['804002']['referenceNumber'], $items['802001']['referenceNumber']]);
        static::assertSame([5950, -5950], [$items['804002']['amountCents'], $items['804002']['bookedCents']]);
    }

    public function testGapsAreFoundAcrossExportsAndPeriods(): void
    {
        $this->document('invoice', '2020-01-31', 11900, '801000');
        // 801001 is missing, 801003 has the date of the next month, 801004 to 801005 are missing
        $this->document('invoice', '2020-02-03', 11900, '801002');
        $this->document('invoice', '2020-03-01', 11900, '801003');
        $this->export('2020-02-01', '2020-02-10');
        $this->document('invoice', '2020-02-20', 11900, '801006');
        $this->document('invoice', '2020-02-21', 11900, 'RE-7');
        // An older cancellation has the number of its invoice and belongs to no range
        $order = $this->order('EUR', 11900);
        $this->document('invoice', '2020-02-22', 11900, '801007', $order);
        $this->document('cancellation', '2020-02-22', -11900, '801007', $order);

        $evidence = $this->details()->of($this->export('2020-02-01', '2020-02-29'))['evidence'];
        static::assertSame(['invoice'], array_merge(...array_column($evidence['numberRanges'], 'types')));
        $range = $evidence['numberRanges'][0];
        static::assertSame([801000, 801002, 801007, 3, 1], [$range['previous'], $range['first'], $range['last'], $range['missing'], $range['unreadable']]);
        static::assertSame([['from' => 801001, 'to' => 801001], ['from' => 801004, 'to' => 801005]], $range['gaps']);
    }

    public function testFilesAndListStayAsHandedOver(): void
    {
        $order = $this->order('EUR', 11900);
        $intact = $this->document('invoice', '2020-02-03', 11900, '801001', $order);
        $changed = $this->document('invoice', '2020-02-04', 11900, '801002');
        $this->document('invoice', '2020-02-05', 11900, '801003');
        $pdf = $this->pdf($intact, '%PDF-1.4 intact', hash('sha256', '%PDF-1.4 intact'));
        $this->pdf($changed, '%PDF-1.4 changed', hash('sha256', '%PDF-1.4 original'));
        $exportId = $this->export('2020-02-01', '2020-02-29', true);
        $details = $this->details()->of($exportId);
        $runId = (int) $details['export']['runId'];

        static::assertSame(['extf', 'positions', 'pdfs', 'debtors'], array_column($details['evidence']['files'], 'key'));
        foreach ($details['evidence']['files'] as $file) {
            static::assertSame(hash_file('sha256', $this->runs()->file($runId, $file['key'])['path']), $file['sha256']);
        }
        static::assertSame([2, 1], [$details['evidence']['withMessages'], $details['evidence']['missingPdfs']]);
        $zip = new ZipArchive();
        static::assertTrue($zip->open($this->runs()->file($runId, 'pdfs')['path']));
        foreach ($this->runs()->items($runId, [], 1, 50)['items'] as $item) {
            $file = ((array) $item['files'])['pdf'] ?? null;
            static::assertSame($item['number'] === '801003', $file === null);
            if ($file !== null) {
                static::assertSame(hash('sha256', (string) $zip->getFromName($file['name'])), $file['sha256']);
            }
            static::assertSame($item['number'] === '801002', str_contains(implode($item['warnings']), 'Prüfsumme weicht ab'));
        }
        $zip->close();

        $csv = $this->csv($exportId);
        static::assertSame([$details['evidence']['list']['sha256'], $details['evidence']['list']['size']], [hash('sha256', $csv), \strlen($csv)]);
        $lines = explode("\r\n", rtrim(substr($csv, 3)));
        static::assertCount(4, $lines);
        static::assertSame($exportId . ';ja;Rechnung;801001;2020-02-03;2020-02-03;119;EUR;;' . $this->marker . '1;119;RE_801001_' . $intact . '.pdf;Belege_20200201_20200229.zip;15;' . hash('sha256', '%PDF-1.4 intact') . ';ja;;;;;;;', $lines[1]);
        static::assertStringContainsString(';nein;', $lines[2]);
        $html = $this->partA($exportId);
        static::assertTrue($this->details()->check($exportId)['ok']);

        // Later changes of the shop neither change the list nor the protocol
        $this->connection->update('s_order', ['ordernumber' => 'changed', 'currency' => 'USD'], ['id' => $order]);
        $this->connection->executeStatement("UPDATE s_core_documents SET name = 'Anders' WHERE `key` = 'invoice'");
        $this->store->save(DatevSettings::fromStored(['consultantNumber' => '7654321'] + $this->store->load()->toArray()), 'Test');
        static::assertSame($csv, $this->csv($exportId));
        static::assertSame($html, $this->partA($exportId));
        static::assertStringContainsString($details['evidence']['list']['sha256'], $html);
        static::assertStringContainsString('1234567 / 10001 / SKR03', $html);

        // What differs now is found
        $this->connection->update('s_order_documents', ['amount' => 1], ['id' => $intact]);
        $this->document('invoice', '2020-02-06', 11900, '801004');
        unlink($this->runs()->file($runId, 'pdfs')['path']);
        file_put_contents($this->runs()->file($runId, 'extf')['path'], 'x', FILE_APPEND);
        $this->connection->executeStatement('UPDATE ' . DatevRuns::ITEMS . " SET doc_number = '801009' WHERE run_id = ? AND document_id = ?", [$runId, $changed]);
        $this->connection->executeStatement('UPDATE ' . DatevLock::EXPORTS . " SET evidence = REPLACE(evidence, 'SKR03', 'SKR04') WHERE id = ?", [$exportId]);
        $codes = array_column($this->details()->check($exportId)['findings'], 'code');
        static::assertSame(['evidence_changed', 'list_changed', 'file_changed', 'file_missing', 'document_changed', 'document_changed', 'document_new'], $codes);
        static::assertStringContainsString('wurde verändert', $this->protocol()->html($exportId, 'de'));
        $this->paths = [$pdf, ...array_diff($this->paths, [$pdf])];
    }

    public function testReversedAndRepeatedExports(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $this->document('invoice', '2020-02-20', 11900, '801002');
        $first = $this->export('2020-02-01', '2020-02-10', false, true);
        // The same customer account again: not delivered, the marker stays with the first export
        $second = $this->export('2020-02-11', '2020-02-29', false, true);
        static::assertSame(['extf', 'positions'], array_column($this->details()->of($second)['evidence']['files'], 'key'));

        static::assertSame(1, (new DatevLock($this->connection))->unlock($first, 'Erika', 'Falsches Konto', $this->store));
        $third = $this->export('2020-02-01', '2020-02-29', false, true);

        $details = $this->details()->of($first);
        static::assertSame([['id' => $third, 'documents' => 1, 'reversed' => false]], array_map(static fn (array $row): array => array_diff_key($row, ['createdAt' => 0]), $details['laterExports']));
        static::assertSame(['Erika', 'Falsches Konto'], [$details['export']['unlockedBy'], $details['export']['unlockReason']]);
        static::assertSame(['unlock', 'finalize'], array_column($details['log'], 'action'));
        static::assertTrue($this->details()->check($first)['ok'], 'Reversed, but still what was handed over');
        $details = $this->details()->of($third);
        static::assertSame([[$first, true]], array_map(static fn (array $row): array => [$row['id'], $row['reversed']], $details['previousExports']));
        static::assertSame([], $details['laterExports']);
        static::assertSame(['extf', 'positions', 'debtors'], array_column($details['evidence']['files'], 'key'), 'The account of the reversed export is delivered again');
        static::assertStringEndsWith(';' . $first . "\r\n", $this->csv($third));
        static::assertStringContainsString('zuvor in Export ' . $first, $this->protocol()->html($third, 'de'));

        foreach ([$first, $third] as $export) {
            try {
                $this->runs()->delete((int) $this->details()->of($export)['export']['runId']);
                static::fail('A final export was deleted');
            } catch (DatevException $exception) {
                static::assertSame('final_kept', $exception->reason);
            }
        }
    }

    public function testFailedCancelledAndDownloadedExportsAreLogged(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $broken = $this->document('invoice', '2020-02-04', 99900, '801002', $this->order('EUR', 11900));
        $runs = $this->runs();
        $failed = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), false, false, null, 'Erika');
        $runs->step($failed);
        static::assertSame('failed', $runs->run($failed)['status']);
        $runs->delete($failed);
        $entry = $this->store->entries(1, 1)['data'][0];
        static::assertSame(['failed', 'Erika', null], [$entry['action'], $entry['userName'], $entry['exportId']]);
        static::assertStringContainsString('Zeitraum 2020-02-01 bis 2020-02-29: 1 Belege mit Fehlern', $entry['details']);
        static::assertStringContainsString("\nRechnung 801002: Betrag des Belegs", $entry['details']);

        $this->connection->delete('s_order_documents', ['id' => $broken]);
        $cancelled = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), false, false, null, 'Erika');
        $runs->cancel($cancelled, 'Max');
        $entry = $this->store->entries(1, 1)['data'][0];
        static::assertSame(['cancelled', 'Max'], [$entry['action'], $entry['userName']]);
        $deleted = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), false, false, null, 'Erika');
        $runs->delete($deleted, 'Moritz');
        $entry = $this->store->entries(1, 1)['data'][0];
        static::assertSame(['cancelled', 'Moritz'], [$entry['action'], $entry['userName']]);
        static::assertStringEndsWith('gelöscht nach 0 von 1 Belegen.', $entry['details']);

        $exportId = $this->export('2020-02-01', '2020-02-29');
        $this->details()->downloaded((int) $this->details()->of($exportId)['export']['runId'], 'extf', 'Max');
        $this->document('invoice', '2020-03-03', 11900, '801003');
        $trial = $runs->create(DatevRuns::KIND_TRIAL, new DateTimeImmutable('2020-03-01'), new DateTimeImmutable('2020-03-31'), false, false, null, 'Test', null);
        $this->details()->downloaded($trial, 'extf', 'Max');
        $log = $this->details()->of($exportId)['log'];
        static::assertSame(['download', 'finalize'], array_column($log, 'action'), 'A trial export is not logged');
        static::assertStringStartsWith('EXTF_Buchungsstapel_20200201_20200229.csv, SHA-256 ', $log[0]['details']);
    }

    public function testManyDownloadsDoNotHideOtherEntries(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $exportId = $this->export('2020-02-01', '2020-02-29');
        static::assertStringNotContainsString('ältere Downloads', $this->protocol()->html($exportId, 'de'));
        for ($i = 1; $i <= ExportDetails::DOWNLOADS + 3; ++$i) {
            $this->details()->noteDownload($exportId, 'Datei ' . $i, 'x', 'Max');
        }
        $details = $this->details()->of($exportId);
        static::assertSame([ExportDetails::DOWNLOADS + 1, ExportDetails::DOWNLOADS + 4], [\count($details['log']), $details['logTotal']]);
        static::assertSame('finalize', end($details['log'])['action']);
        static::assertStringStartsWith('Datei 203,', $details['log'][0]['details']);
        static::assertStringContainsString('Hier fehlen 3 ältere Downloads.', $this->protocol()->html($exportId, 'de'));
    }

    public function testAnotherDateOnTheDocumentIsPointedOut(): void
    {
        $other = $this->document('invoice', '2020-02-03', 11900, '801001');
        $same = $this->document('invoice', '2020-02-04', 11900, '801002');
        $this->document('invoice', '2020-02-05', 11900, '801003');
        foreach ([$other => '2020-01-31', $same => '2020-02-04'] as $id => $date) {
            $this->connection->insert(DocumentLog::DOCUMENTS, ['document_id' => $id, 'created_at' => '2020-02-03 10:00:00', 'printed_date' => $date]);
        }
        $text = 'Auf dem Beleg steht das Datum 31.01.2020. Für Zeitraum und Buchung gilt der Tag der Erstellung, 03.02.2020.';
        $runs = $this->runs();
        $preview = $runs->create(DatevRuns::KIND_PREVIEW, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), false, false, null, 'Test');
        $runs->step($preview);
        static::assertSame([$text], $runs->items($preview, [DatevRuns::STATE_WARNING], 1, 50)['items'][0]['warnings']);

        $exportId = $this->export('2020-02-01', '2020-02-29');
        $details = $this->details()->of($exportId);
        static::assertSame(1, $details['evidence']['withMessages']);
        $items = array_column($runs->items((int) $details['export']['runId'], [], 1, 50)['items'], null, 'number');
        static::assertSame(['2020-01-31', '2020-02-04', null], [$items['801001']['printedDate'], $items['801002']['printedDate'], $items['801003']['printedDate']]);
        static::assertSame([[$text], [], []], [$items['801001']['warnings'], $items['801002']['warnings'], $items['801003']['warnings']]);
        $csv = $this->csv($exportId);
        static::assertStringContainsString(';801001;2020-02-03;2020-01-31;119;', $csv);
        static::assertStringContainsString(';801003;2020-02-05;unbekannt;119;', $csv);
        static::assertStringContainsString($text, $this->protocol()->html($exportId, 'de'));
    }

    /**
     * Older versions allowed deleting the run of a final export
     */
    public function testRepeatedExportsAreFoundAfterTheRunWasDeleted(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $this->document('invoice', '2020-02-20', 11900, '801002');
        $first = $this->export('2020-02-01', '2020-02-10');
        (new DatevLock($this->connection))->unlock($first, 'Erika', 'Falsches Konto', $this->store);
        $this->deleteRun($first);
        static::assertSame([['documents'], 1], [$this->details()->of($first)['missing'], $this->details()->of($first)['loggedDocuments']]);
        static::assertStringContainsString('Übergebene Dateien', $this->protocol()->html($first, 'de'));
        $second = $this->export('2020-02-01', '2020-02-29');

        $details = $this->details()->of($second);
        static::assertSame([[$first, 1, true]], array_map(static fn (array $row): array => [$row['id'], $row['documents'], $row['reversed']], $details['previousExports']));
        static::assertSame([[], []], [$details['laterExports'], $details['uncertainExports']]);
        static::assertSame([$second], array_column($this->details()->of($first)['laterExports'], 'id'));
        $csv = $this->csv($second);
        static::assertSame([';' . $first, ';'], array_map(static fn (string $line): string => (string) strrchr($line, ';'), \array_slice(explode("\r\n", $csv), 1, 2)));
        static::assertSame($details['evidence']['list']['sha256'], hash('sha256', $csv));

        // The log of the documents is cleaned up after years: the list stays the same, and "no" would be wrong
        $this->connection->executeStatement('DELETE FROM ' . DocumentLog::LOG . ' WHERE reference = ?', ['DATEV ' . $first]);
        static::assertSame($csv, $this->csv($second));
        static::assertTrue($this->details()->check($second)['ok']);
        $details = $this->details()->of($second);
        static::assertSame([[], [$first]], [$details['previousExports'], array_column($details['uncertainExports'], 'id')]);
        static::assertSame([$second], array_column($this->details()->of($first)['uncertainExports'], 'id'));
        static::assertStringContainsString('Nicht feststellbar ist, ob dieselben Belege auch in Export ' . $first . ' (aufgehoben) standen', $this->protocol()->html($second, 'de'));
    }

    public function testAnExportWithoutListAndLogIsNamedAsUncertain(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $this->document('invoice', '2020-02-20', 11900, '801002');
        $first = $this->export('2020-02-01', '2020-02-10');
        $valid = $this->export('2020-02-11', '2020-02-29');
        (new DatevLock($this->connection))->unlock($first, 'Erika', 'Falsches Konto', $this->store);
        foreach ([$first, $valid] as $export) {
            $this->deleteRun($export);
            $this->connection->executeStatement('DELETE FROM ' . DocumentLog::LOG . ' WHERE reference = ?', ['DATEV ' . $export]);
        }
        $this->document('invoice', '2020-02-25', 11900, '801003');
        $third = $this->export('2020-02-01', '2020-02-29');

        // The second export was never reversed, so its documents cannot be in the third one
        static::assertSame([$first], array_column($this->details()->of($third)['uncertainExports'], 'id'));
        $csv = $this->csv($third);
        static::assertSame([';' . $first . ' (nicht feststellbar)', ';'], array_map(static fn (string $line): string => (string) strrchr($line, ';'), \array_slice(explode("\r\n", $csv), 1, 2)));
        static::assertTrue($this->details()->check($third)['ok']);
    }

    public function testAnExportStartedBeforeTheUpdateIsNotFinished(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $runs = $this->runs();
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable('2020-02-01'), new DateTimeImmutable('2020-02-29'), false, false, null, 'Erika');
        $this->connection->executeStatement('UPDATE ' . DatevRuns::ITEMS . ' SET type_key = NULL WHERE run_id = ?', [$runId]);
        $runs->step($runId);
        $run = $runs->run($runId);
        static::assertSame(['failed', null], [$run['status'], $run['export_id']]);
        static::assertStringContainsString('vor einem Update', (string) $run['message']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatevLock::DOCUMENTS . ' x INNER JOIN ' . DatevRuns::ITEMS . ' i ON i.document_id = x.document_id WHERE i.run_id = ?', [$runId]));
    }

    public function testConfirmationOfTheImport(): void
    {
        $this->document('invoice', '2020-02-03', 29750, '801001');
        $this->document('cancellation', '2020-02-04', -5950, '804001');
        $exportId = $this->export('2020-02-01', '2020-02-29');
        $confirmations = new ExportConfirmations($this->connection, $this->store);
        $confirmations->add($exportId, new DateTimeImmutable('2020-03-02'), 'Kanzlei <b>', 'documents', 1, 'balance', 29750, 'Ein Beleg fehlt', 'Erika');
        $confirmations->add($exportId, new DateTimeImmutable('2020-03-03'), 'Kanzlei', 'bookings', 2, 'debit', null, '', 'Erika');

        $details = $this->details()->of($exportId);
        [$second, $first] = $details['confirmations'];
        static::assertSame([1, 2, -1, 29750, 23800, 5950], [$first['count'], $first['expectedCount'], $first['countDifference'], $first['sumCents'], $first['expectedSumCents'], $first['sumDifferenceCents']]);
        static::assertSame([0, null, null, null], [$second['countDifference'], $second['sumCents'], $second['sumKind'], $second['note']]);
        static::assertSame(['confirmation', 'confirmation', 'finalize'], array_column($details['log'], 'action'));
        $html = $this->protocol()->html($exportId, 'en');
        static::assertStringContainsString('<td>-1<br>+59.50</td>', $html);
        static::assertStringContainsString('Kanzlei &lt;b&gt;', $html);
    }

    public function testExportsMadeBeforeTheProof(): void
    {
        $this->document('invoice', '2020-02-03', 11900, '801001');
        $exportId = $this->export('2020-02-01', '2020-02-29');
        $runId = (int) $this->details()->of($exportId)['export']['runId'];
        $this->connection->executeStatement('UPDATE ' . DatevLock::EXPORTS . " SET evidence = NULL, evidence_sha256 = '' WHERE id = ?", [$exportId]);
        $this->connection->executeStatement('UPDATE ' . DatevRuns::ITEMS . ' SET type_key = NULL, type_name = NULL, order_number = NULL, currency = NULL, booked_cents = NULL, created_pdf_sha256 = NULL, created_xml_sha256 = NULL WHERE run_id = ?', [$runId]);

        $details = $this->details()->of($exportId);
        static::assertNull($details['evidence']);
        static::assertSame(['checksums', 'comparison', 'downloads'], $details['missing']);
        static::assertSame(['extf', 'positions'], array_column($details['files'], 'key'));
        static::assertSame(11900, $details['totals']['debitCents']);
        static::assertSame(['no_evidence'], array_column($this->details()->check($exportId)['findings'], 'code'));
        static::assertStringContainsString(';Rechnung;801001;', $this->csv($exportId));
        $html = $this->protocol()->html($exportId, 'de');
        static::assertStringContainsString('älter als der Nachweis', $html);
        static::assertStringContainsString('801001', $html);

        // Older versions allowed deleting the run
        $this->connection->delete(DatevRuns::RUNS, ['id' => $runId]);
        $details = $this->details()->of($exportId);
        static::assertContains('documents', $details['missing']);
        static::assertSame(1, $details['loggedDocuments']);
        static::assertStringContainsString('EXTF_Buchungsstapel_20200201_20200229.csv', $this->protocol()->html($exportId, 'de'));
        $this->expectException(DatevException::class);
        $this->protocol()->csv($exportId);
    }

    public function testProtocolAsPdfWithManyDocuments(): void
    {
        $order = $this->order('EUR', 11900);
        $type = $this->type('invoice');
        $values = [];
        for ($i = 1; $i <= ExportProtocol::LISTED + 1; ++$i) {
            $values[] = sprintf("('2020-02-%02d', %d, 0, %d, 119, %d, '')", 1 + $i % 28, $type, $order, 801000 + $i);
        }
        $this->connection->executeStatement('INSERT INTO s_order_documents (date, type, userID, orderID, amount, docID, hash) VALUES ' . implode(', ', $values));
        $exportId = $this->export('2020-02-01', '2020-02-29');
        static::assertStringContainsString('Hier stehen die ersten 500.', $this->protocol()->html($exportId, 'de'));
        $pdf = $this->protocol()->pdf($exportId, 'de');
        static::assertSame('Uebergabe_' . $exportId . '_Protokoll.pdf', $pdf['name']);
        static::assertStringStartsWith('%PDF-', $pdf['content']);
        static::assertSame(ExportProtocol::LISTED + 2, substr_count($this->csv($exportId), "\r\n"));
    }

    private function export(string $from, string $to, bool $pdfs = false, bool $debtors = false): int
    {
        $runs = $this->runs();
        $runId = $runs->create(DatevRuns::KIND_FINAL, new DateTimeImmutable($from), new DateTimeImmutable($to), $pdfs, $debtors || $pdfs, null, 'Test');
        for ($i = 0; $i < 20 && $runs->run($runId)['status'] === 'open'; ++$i) {
            $runs->step($runId, 300);
        }
        $run = $runs->run($runId);
        static::assertSame('done', $run['status'], $run['message'] . print_r($this->logger, true) . print_r($runs->items($runId, [DatevRuns::STATE_ERROR], 1, 5), true));

        return (int) $run['export_id'];
    }

    private function deleteRun(int $exportId): void
    {
        $runId = (int) $this->details()->of($exportId)['export']['runId'];
        $this->connection->delete(DatevRuns::ITEMS, ['run_id' => $runId]);
        $this->connection->delete(DatevRuns::RUNS, ['id' => $runId]);
    }

    /**
     * Part A of the protocol, which must never change
     */
    private function partA(int $exportId): string
    {
        return explode('<h2>B. ', $this->protocol()->html($exportId, 'de'))[0];
    }

    private function csv(int $exportId): string
    {
        $path = $this->protocol()->csv($exportId)['path'];
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function runs(): DatevRuns
    {
        $nets = $this->nets;

        return new DatevRuns(
            $this->connection,
            $this->store,
            new DatevDocumentLoader($this->connection, static fn (int $orderId): array => [
                ['quantity' => 1, 'amount_netto' => $nets[$orderId], 'tax' => 19.0, 'taxID' => 1, 'modus' => 0, 'articleordernumber' => 'SW10001', 'name' => 'Artikel', 'shipping' => false],
            ]),
            new DocumentBookingBuilder(),
            new EInvoiceSettingsReader($this->connection),
            $this->files,
            $this->directory,
            $this->logger,
            $this->getContainer()->get(DocumentLog::class),
        );
    }

    private function details(): ExportDetails
    {
        return new ExportDetails($this->connection, $this->runs(), $this->getContainer()->get(DatevStatus::class), $this->store, new ExportEvidence($this->connection), new ExportConfirmations($this->connection, $this->store));
    }

    private function protocol(): ExportProtocol
    {
        return new ExportProtocol($this->details(), new ExportDocumentList($this->connection), $this->getContainer()->get(HtmlToPdfRenderer::class));
    }

    private function type(string $key): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_documents WHERE `key` = ?', [$key]);
    }

    private function document(string $key, string $date, int $cents, string $number, ?int $order = null): int
    {
        $this->connection->insert('s_order_documents', [
            'date' => $date, 'type' => $this->type($key), 'userID' => 0, 'orderID' => $order ?? $this->order('EUR', abs($cents)), 'amount' => $cents / 100, 'docID' => $number, 'hash' => '',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Stores the PDF of a document with the checksum from its creation
     */
    private function pdf(int $documentId, string $content, string $created): string
    {
        $hash = 'n5dntest' . bin2hex(random_bytes(8));
        $this->files->write($this->paths[] = DocumentLock::pdf($hash), $content);
        $this->connection->update('s_order_documents', ['hash' => $hash], ['id' => $documentId]);
        $this->connection->insert(DocumentLog::DOCUMENTS, ['document_id' => $documentId, 'pdf_sha256' => $created, 'created_at' => '2020-02-03 10:00:00', 'printed_date' => '2020-02-03']);

        return DocumentLock::pdf($hash);
    }

    private function order(string $currency, int $cents): int
    {
        $source = $this->connection->fetchAssociative('SELECT * FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertIsArray($source);
        $id = $this->copyRow('s_order', ['ordernumber' => $this->marker . ++$this->orders, 'taxfree' => 0, 'net' => 0, 'currency' => $currency, 'currencyFactor' => 1] + $source);
        foreach (['s_order_billingaddress', 's_order_shippingaddress'] as $table) {
            $row = $this->connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE orderID = ? ORDER BY id LIMIT 1', [$source['id']]);
            static::assertIsArray($row);
            $this->copyRow($table, ['orderID' => $id, 'countryID' => (int) $this->connection->fetchOne("SELECT id FROM s_core_countries WHERE countryiso = 'DE'")] + $row);
        }
        $this->nets[$id] = round($cents / 119, 2);

        return $id;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function copyRow(string $table, array $row): int
    {
        unset($row['id']);
        $this->connection->executeStatement(
            'INSERT INTO ' . $table . ' (' . implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', array_keys($row))) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }
}
