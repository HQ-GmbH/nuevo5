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

namespace Nuevo5\Components\Datev;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Generator;
use League\Flysystem\FilesystemOperator;
use Nuevo5\Components\Datev\Extf\Booking;
use Nuevo5\Components\Datev\Extf\Debtor;
use Nuevo5\Components\Datev\Extf\DebtorFormat;
use Nuevo5\Components\Datev\Extf\ExtfFormat;
use Nuevo5\Components\Datev\Extf\ExtfHeader;
use Nuevo5\Components\Datev\Extf\ExtfWriter;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\EInvoice\EInvoiceResult;
use Nuevo5\Components\EInvoice\EInvoiceService;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Runs of the DATEV export in the background: preview, trial export and final export of a period.
 *
 * A run fixes its documents when it is created (with number, date and amount of each). Steps then process a block
 * of documents each (step(); called by the browser in a loop, as the mass editing of articles, C3c12, or by the
 * console command without time limit): bookings and messages per document go into the table of the run, the bookings
 * of export runs are appended to the EXTF file (one per position, {@see DocumentBookingBuilder}; a new file after
 * MAX_BOOKINGS), all positions to a readable file ({@see PositionFile}), the PDFs to the ZIP files of the document
 * package (DocumentPackage), the customer accounts into a table of the run (one row per account). At the end the document.xml of each package
 * and the file "Debitoren/Kreditoren" are written from the tables, a block at a time. Memory stays constant: nothing
 * of the whole period is kept in PHP. With the document package, e-invoices that are an XML file of their own go into
 * a separate ZIP file: the schema of DATEV allows any file name in document.xml, but describes the files as document
 * images and leaves the formats to the program help, so an XRechnung in the package is not proven to be accepted.
 * Missing originals are a warning at the document, already in the preview.
 * A run is worked on by one request at a time (MySQL lock) and can be cancelled. The results of a step are stored in
 * one transaction after its files are written: a step that was killed is done again from the start (the booking file and
 * the file with the positions are cut back to their stored size, files in the ZIP files are overwritten). If a file cannot be written, the run fails. The
 * files of a failed or cancelled run are deleted at once.
 *
 * The final export locks its documents only after the last step, in one transaction, and only if no document has an
 * error and none was changed since the run was created; otherwise the run fails and nothing is locked.
 *
 * A narrow kind of run of its own: the runs of the mass editing are bound to articles, and a general queue of the core
 * (C4) is not there yet. Both should be brought together with it.
 */
class DatevRuns
{
    public const RUNS = 's_nuevo5_datev_runs';

    public const ITEMS = 's_nuevo5_datev_run_items';

    public const LOCK_PREFIX = 'nuevo5_datev_run_';

    public const FINAL_LOCK = 'nuevo5_datev_final';

    public const KIND_PREVIEW = 'preview';

    public const KIND_TRIAL = 'trial';

    public const KIND_FINAL = 'final';

    public const KINDS = [self::KIND_PREVIEW, self::KIND_TRIAL, self::KIND_FINAL];

    public const STATE_OPEN = 0;
    public const STATE_OK = 1;
    public const STATE_WARNING = 2;
    public const STATE_ERROR = 3;
    public const STATE_EXPORTED = 4;
    /**
     * Document of the period that a final export does not contain; only for its evidence, not part of the run
     */
    public const STATE_LEFT = 5;

    public const STATE_NAMES = [
        self::STATE_OPEN => 'open',
        self::STATE_OK => 'ok',
        self::STATE_WARNING => 'warning',
        self::STATE_ERROR => 'error',
        self::STATE_EXPORTED => 'exported',
        self::STATE_LEFT => 'left',
    ];

    public const DEFAULT_STEP = 100;

    /**
     * Gaps in the numbers of the documents listed at most.
     */
    public const GAP_LIMIT = 50;

    public const MAX_STEP = 500;

    public const FILE_EXTF = 'extf';

    /**
     * Every position of every document in readable form ({@see PositionFile})
     */
    public const FILE_POSITIONS = 'positions';

    public const FILE_PDFS = 'pdfs';

    /**
     * E-invoices that are not embedded into the PDF (e.g. XRechnung)
     */
    public const FILE_XMLS = 'xmls';

    public const FILE_DEBTORS = 'debtors';

    public const RUN_FILES = 's_nuevo5_datev_run_files';

    public const RUN_DEBTORS = 's_nuevo5_datev_run_debtors';

    public const DEBTORS = 's_nuevo5_datev_debtors';

    public const GUIDS = 's_nuevo5_datev_document_guids';

    /**
     * Bookings per EXTF file; then the next file starts, never within a document. A limit of nuevo5, not of the format
     * description (docs/handbuch/datev-export.md, "Große Exporte").
     */
    public const MAX_BOOKINGS = 90000;

    /**
     * Positions of 0.00 listed at most in the run (the file with the positions has all of them).
     */
    public const ZERO_LIMIT = 50;

    /**
     * Rows read at a time when the files are written at the end.
     */
    private const BLOCK = 1000;

    /**
     * Bytes copied at a time.
     */
    private const COPY_BYTES = 1024 * 1024;

    private const POSITIONS = 'positionen.csv';

    private const PDF_UNREADABLE = 'PDF des Belegs nicht lesbar; der Beleg steht ohne Bild im Export.';

    private const WRITE_FAILED = 'Eine Datei des Exports konnte nicht vollständig geschrieben werden (z. B. Speicherplatz). Kein Beleg gilt als übergeben, die angefangenen Dateien sind gelöscht. Bitte den Export neu starten.';

    private const PDF_CHANGED = 'PDF des Belegs ist nicht mehr dasselbe wie bei der Erstellung (Prüfsumme weicht ab).';

    private const XML_CHANGED = 'E-Rechnung (XML) des Belegs ist nicht mehr dieselbe wie bei der Erstellung (Prüfsumme weicht ab).';

    /**
     * Documents with errors named in the protocol when a final export fails
     */
    private const LOGGED_ERRORS = 10;

    private const XML_UNREADABLE = 'E-Rechnung (XML) des Belegs nicht lesbar; das Original fehlt im Export.';

    private readonly ExportReconciliation $reconciliation;

    private readonly ExportEvidence $evidence;

    public function __construct(
        private readonly Connection $connection,
        private readonly DatevSettingsStore $store,
        private readonly DatevDocumentLoader $loader,
        private readonly DocumentBookingBuilder $builder,
        private readonly EInvoiceSettingsReader $taxSettings,
        private readonly FilesystemOperator $privateFiles,
        private readonly string $directory,
        private readonly LoggerInterface $logger,
        private readonly ?DocumentLog $documentLog = null,
    ) {
        $this->reconciliation = new ExportReconciliation($connection);
        $this->evidence = new ExportEvidence($connection);
    }

    /**
     * Creates a run and fixes its documents. Preview runs take all documents of the period (finally exported ones
     * for information); export runs only those not yet exported finally.
     *
     * @return int ID of the run
     */
    public function create(string $kind, DateTimeImmutable $from, DateTimeImmutable $to, bool $pdfs, bool $debtors, ?int $userId, string $userName, ?DateTimeImmutable $today = null, bool $background = false): int
    {
        if (!\in_array($kind, self::KINDS, true)) {
            throw new DatevException('kind', 'Unbekannte Art des Laufs.');
        }
        $settings = $this->store->load();
        if (!$settings->active) {
            throw new DatevException('inactive', 'Der DATEV-Export ist ausgeschaltet (Einstellungen).');
        }
        $from = $from->setTime(0, 0);
        $to = $to->setTime(0, 0);
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        if ($from > $to) {
            throw new DatevException('period', 'Der Zeitraum beginnt nach seinem Ende.');
        }
        [$month, $day] = $settings->fiscalYearStartParts();
        if (ExtfFormat::fiscalYearStartFor($from, $month, $day) != ExtfFormat::fiscalYearStartFor($to, $month, $day)) {
            throw new DatevException('fiscal_year', 'Der Zeitraum muss in einem Wirtschaftsjahr liegen (DATEV verlangt das für einen Buchungsstapel).');
        }
        if ($kind !== self::KIND_PREVIEW) {
            $missing = array_keys(array_filter([
                'Beraternummer' => $settings->consultantNumber === '',
                'Mandantennummer' => $settings->clientNumber === '',
                'Kontenrahmen' => $settings->chart === '',
            ]));
            if ($missing !== []) {
                throw new DatevException('settings_incomplete', 'Bitte zuerst in den Einstellungen eintragen: ' . implode(', ', $missing) . '.');
            }
        }
        if ($kind === self::KIND_FINAL && $to >= $today) {
            throw new DatevException('period_open', 'Endgültig exportieren geht nur für abgeschlossene Zeiträume (Ende vor heute), damit danach keine neuen Belege mit Datum darin entstehen.');
        }

        $final = $kind === self::KIND_FINAL;
        if ($final && !ShopLock::acquire($this->connection, self::FINAL_LOCK, 5)) {
            throw new DatevException('busy', 'Ein anderer endgültiger Export wird gerade angelegt.');
        }
        try {
            if ($final && $this->connection->fetchOne('SELECT id FROM ' . self::RUNS . " WHERE kind = 'final' AND status = 'open' LIMIT 1") !== false) {
                throw new DatevException('final_open', 'Es läuft schon ein endgültiger Export. Bitte abschließen oder abbrechen.');
            }
            $taxSettings = $this->taxSettings->forShop(1);
            $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
            $options = [
                // In a preview: only check whether the originals (PDF, XML) are there
                'pdfs' => $pdfs,
                'debtors' => $debtors && $kind !== self::KIND_PREVIEW,
                'sellerCountry' => strtoupper($taxSettings->sellerCountry),
                'ossCountries' => $this->loader->ossCountries($taxSettings->sellerCountry),
            ];
            $this->connection->insert(self::RUNS, [
                'kind' => $kind,
                'status' => 'open',
                'period_from' => $from->format('Y-m-d'),
                'period_to' => $to->format('Y-m-d'),
                'options' => self::json($options),
                'settings' => self::json($settings->toArray()),
                'user_id' => $userId,
                'user_name' => mb_substr($userName, 0, 255),
                'created_at' => $now,
                'background' => $background ? 1 : 0,
            ]);
            $runId = (int) $this->connection->lastInsertId();
            $total = (int) $this->connection->executeStatement(
                'INSERT INTO ' . self::ITEMS . " (run_id, position, document_id, doc_number, doc_date, doc_amount, state, type_key, type_name, order_number, currency, reference_number, created_pdf_sha256, created_xml_sha256, printed_date)
                 SELECT :run, d.id, d.id, d.docID, d.date, d.amount, IF(x.document_id IS NULL, 0, 4), t.`key`, t.name, o.ordernumber, o.currency, c.reference_number, c.pdf_sha256, c.xml_sha256, c.printed_date
                 FROM s_order_documents d
                 JOIN s_core_documents t ON t.id = d.type AND t.`key` IN ('invoice', 'credit', 'cancellation')
                 LEFT JOIN s_order o ON o.id = d.orderID
                 LEFT JOIN " . DocumentLog::DOCUMENTS . ' c ON c.document_id = d.id
                 LEFT JOIN ' . DatevLock::DOCUMENTS . ' x ON x.document_id = d.id
                 WHERE d.date >= :from AND d.date < :next' . ($kind === self::KIND_PREVIEW ? '' : ' AND x.document_id IS NULL'),
                ['run' => $runId, 'from' => $from->format('Y-m-d'), 'next' => $to->modify('+1 day')->format('Y-m-d')]
            );
            if ($total === 0 && $kind !== self::KIND_PREVIEW) {
                $this->connection->delete(self::RUNS, ['id' => $runId]);
                throw new DatevException('no_documents', 'Im Zeitraum gibt es keine Belege, die noch nicht endgültig exportiert sind.');
            }
            $exported = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, self::STATE_EXPORTED]);
            $this->connection->update(self::RUNS, ['total' => $total, 'processed' => $exported, 'summary' => self::json(self::emptySummary())], ['id' => $runId]);
            if ($kind !== self::KIND_PREVIEW) {
                try {
                    $options += $this->startFiles($runId, $kind, $from, $to, $settings);
                    $this->connection->update(self::RUNS, ['options' => self::json($options)], ['id' => $runId]);
                } catch (DatevFileException $exception) {
                    $this->failWriting($runId, $exception);

                    return $runId;
                }
            }
            if ($exported === $total) {
                $this->finish($runId);
            }
        } finally {
            if ($final) {
                ShopLock::release($this->connection, self::FINAL_LOCK);
            }
        }

        return $runId;
    }

    /**
     * Processes the next $limit open documents of a run. Returns the number processed in this step (0 if a file could
     * not be written; the run has failed then).
     */
    public function step(int $runId, int $limit = self::DEFAULT_STEP): int
    {
        $limit = max(1, min(self::MAX_STEP, $limit));

        return $this->locked($runId, function () use ($runId, $limit): int {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw new DatevException('closed', 'Der Lauf ist beendet oder abgebrochen.');
            }
            $settings = DatevSettings::fromStored(self::decode($run['settings']));
            $options = self::decode($run['options']);
            $taxSettings = $this->taxSettings->forShop(1);
            $ossCountries = array_values(array_map('strval', \is_array($options['ossCountries'] ?? null) ? $options['ossCountries'] : []));
            $export = $run['kind'] !== self::KIND_PREVIEW;

            $ids = [];
            $created = [];
            $dates = [];
            foreach ($this->connection->fetchAllAssociative(
                'SELECT document_id, doc_date, printed_date, created_pdf_sha256, created_xml_sha256 FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, self::STATE_OPEN]
            ) as $row) {
                $ids[] = (int) $row['document_id'];
                $created[(int) $row['document_id']] = ['pdf' => (string) $row['created_pdf_sha256'], 'xml' => (string) $row['created_xml_sha256']];
                $dates[(int) $row['document_id']] = self::dateWarning((string) $row['doc_date'], (string) $row['printed_date']);
            }
            if ($ids === []) {
                $this->finish($runId);

                return 0;
            }
            $loaded = $this->loader->load($ids);
            $summary = self::decode($run['summary']) + self::emptySummary();
            $withDebtors = $export && (bool) ($options['debtors'] ?? false);
            $withOriginals = (bool) ($options['pdfs'] ?? false);
            $originals = $withOriginals ? $this->originals($ids) : [];
            $package = self::packageState($options['package'] ?? null);
            $xmlPackage = self::packageState($options['xmlPackage'] ?? null);
            /** @var array<string, ZipArchive> $zips */
            $zips = [];
            $temporary = [];
            /** @var list<array{string, list<mixed>}> $statements results of the step, stored after its files */
            $statements = [];
            $extf = null;
            $extfNumber = (int) ($options['extfNumber'] ?? 1);
            $extfBookings = (int) ($options['extfBookings'] ?? 0);
            $positionFile = null;
            $failure = null;

            try {
                if ($export) {
                    $extf = $this->openPart($runId, self::extfFile($extfNumber), $options['extfSize'] ?? null);
                    // Not in runs started before there was this file: it would not have all positions
                    $positionFile = isset($options['positionsSize']) ? $this->openPart($runId, self::POSITIONS, $options['positionsSize']) : null;
                }
                foreach ($ids as $id) {
                    $document = $loaded['documents'][$id] ?? null;
                    if ($document === null) {
                        $result = new DocumentResult([], [], [$loaded['failed'][$id] ?? 'Beleg nicht lesbar.'], []);
                    } else {
                        try {
                            $result = $this->builder->build($document, $settings, $taxSettings, $ossCountries);
                        } catch (Throwable $exception) {
                            $this->logger->error('DATEV export: a document could not be booked.', ['run' => $runId, 'document' => $id, 'exception' => $exception]);
                            $result = new DocumentResult([], [], ['Technischer Fehler, siehe Log.'], []);
                        }
                    }
                    $debtor = null;
                    $files = [];
                    $codes = [];
                    if ($document !== null && !$result->hasErrors() && ($export || $withOriginals || $dates[$id] !== null)) {
                        $warnings = $result->warnings;
                        if ($dates[$id] !== null) {
                            $codes[\count($warnings)] = $dates[$id]['message'];
                            $warnings[] = $dates[$id]['text'];
                        }
                        $bookings = $result->bookings;
                        if ($withOriginals) {
                            $original = $originals[$id] ?? ['hash' => '', 'status' => '', 'pdf' => ''];
                            $warning = $this->checkPdf($original['hash'], $id);
                            $pdf = $export && $warning === null ? $this->addPdf($zips, $package, $statements, $runId, $document, $original['hash'], $warning) : null;
                            if ($warning !== null) {
                                $warnings[] = $warning;
                            }
                            if ($pdf !== null) {
                                $temporary[] = $pdf['temp'];
                                $files['pdf'] = $pdf['file'];
                                if ($created[$id]['pdf'] !== '' && $created[$id]['pdf'] !== $pdf['file']['sha256']) {
                                    $warnings[] = self::PDF_CHANGED;
                                }
                                if ($settings->documentLinks) {
                                    $link = DocumentPackage::link($pdf['guid']);
                                    $bookings = array_map(static fn (Booking $booking): Booking => $booking->withDocumentLink($link), $bookings);
                                }
                            }
                            // An XML embedded into the PDF (ZUGFeRD) is delivered with it, unless the PDF is left out
                            $embedded = $original['pdf'] === EInvoiceService::PDF_ZUGFERD && $warning === null;
                            if ($original['status'] !== '' && !$embedded) {
                                $warning = $this->checkXml($original['hash'], $original['status'], $id);
                                $xml = $export && $warning === null ? $this->addXml($zips, $xmlPackage, $runId, $document, $original['hash'], $warning) : null;
                                if ($xml !== null) {
                                    $temporary[] = $xml['temp'];
                                    $files['xml'] = $xml['file'];
                                    if ($created[$id]['xml'] !== '' && $created[$id]['xml'] !== $xml['file']['sha256']) {
                                        $warnings[] = self::XML_CHANGED;
                                    }
                                }
                                if ($warning !== null) {
                                    $warnings[] = $warning;
                                }
                                ++$summary['eInvoices'][$warning === null ? 'files' : 'missing'];
                            }
                        }
                        if ($withDebtors && $bookings !== []) {
                            $bank = $settings->debtorBankAccount && $settings->debtorMode === DatevSettings::DEBTORS_PER_CUSTOMER
                                ? $this->loader->bankAccount($document->orderId, $document->customerId, (int) ($document->address['paymentId'] ?? 0))
                                : [];
                            $debtor = DebtorRecordBuilder::build($document, $bookings[0]->account, $settings, $bank);
                            foreach (DebtorFormat::check($debtor, $settings->accountLength) as $warning) {
                                $warnings[] = 'Debitor: ' . $warning;
                            }
                        }
                        $result = new DocumentResult($bookings, $result->details, $result->errors, $warnings, $result->positions);
                    }
                    $state = $result->hasErrors() ? self::STATE_ERROR : ($result->warnings !== [] ? self::STATE_WARNING : self::STATE_OK);
                    $zero = self::zeroPositions($result);
                    $balance = $summary['debitCents'] - $summary['creditCents'];
                    $summary = self::addToSummary($summary, $state, $result, $document->currency ?? '');
                    $statements[] = ['UPDATE ' . self::ITEMS . ' SET state = ?, bookings = ?, messages = ?, booked_cents = ?, files = ? WHERE run_id = ? AND position = ?', [
                        $state,
                        self::json(['bookings' => array_map(static fn (Booking $booking): array => $booking->toArray(), $result->bookings), 'details' => $result->details, 'zeroPositions' => $zero]),
                        $result->errors !== [] || $result->warnings !== [] ? self::json(['errors' => $result->errors, 'warnings' => $result->warnings] + ($codes !== [] ? ['warningCodes' => (object) $codes] : [])) : null,
                        $state === self::STATE_ERROR ? null : $summary['debitCents'] - $summary['creditCents'] - $balance,
                        $files !== [] ? self::json($files) : null,
                        $runId,
                        $id,
                    ]];
                    if ($document !== null) {
                        $summary = self::addZeroPositions($summary, $document, $zero);
                        if ($positionFile !== null) {
                            self::put($positionFile, PositionFile::rows($document, $result));
                        }
                    }

                    if (!$export || $state === self::STATE_ERROR || $document === null) {
                        continue;
                    }
                    if ($extf !== null) {
                        $count = \count($result->bookings);
                        if ($extfBookings > 0 && $extfBookings + $count > self::MAX_BOOKINGS) {
                            fclose($extf);
                            $extf = null;
                            $extf = $this->startExtf($runId, ++$extfNumber, $run['kind'], new DateTimeImmutable((string) $run['period_from']), new DateTimeImmutable((string) $run['period_to']), $settings);
                            $extfBookings = 0;
                        }
                        ExtfWriter::append($extf, $result->bookings, $settings->serviceDate);
                        $extfBookings += $count;
                    }
                    if ($debtor !== null) {
                        $row = DebtorFormat::dataRow($debtor);
                        // The latest document of the run wins (same account, newer address)
                        $statements[] = [
                            'INSERT INTO ' . self::RUN_DEBTORS . ' (run_id, account, data, hash) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE data = VALUES(data), hash = VALUES(hash)',
                            [$runId, $debtor->account, self::json($debtor->toArray()), sha1($row)],
                        ];
                    }
                }
                if ($extf !== null) {
                    $options['extfNumber'] = $extfNumber;
                    $options['extfBookings'] = $extfBookings;
                    $options['extfSize'] = self::size($extf);
                }
                if ($positionFile !== null) {
                    $options['positionsSize'] = self::size($positionFile);
                }
            } catch (DatevFileException $exception) {
                $failure = $exception;
            } finally {
                foreach ([$extf, $positionFile] as $stream) {
                    if ($stream !== null) {
                        fclose($stream);
                    }
                }
                foreach ($zips as $name => $zip) {
                    // The files are written only now; an incomplete ZIP file must not pass as an export
                    if (!@$zip->close()) {
                        $failure ??= new DatevFileException('ZIP file ' . $name . ' of the DATEV export could not be written.');
                    }
                }
                foreach ($temporary as $file) {
                    @unlink($file);
                }
            }

            if ($failure !== null) {
                $this->failWriting($runId, $failure);

                return 0;
            }
            if ($export && $withOriginals) {
                $options['package'] = $package;
                $options['xmlPackage'] = $xmlPackage;
            }
            $this->connection->transactional(function () use ($runId, $run, $ids, $statements, $options, $summary): void {
                foreach ($statements as [$sql, $parameters]) {
                    $this->connection->executeStatement($sql, $parameters);
                }
                $this->connection->update(self::RUNS, [
                    'options' => self::json($options),
                    'processed' => (int) $run['processed'] + \count($ids),
                    'summary' => self::json($summary),
                ], ['id' => $runId]);
            });
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, self::STATE_OPEN]) === 0) {
                $this->finish($runId);
            }

            return \count($ids);
        });
    }

    /**
     * Cancels an open run; its files are deleted, nothing is locked. A cancelled final export is logged.
     */
    public function cancel(int $runId, string $userName = ''): void
    {
        $this->locked($runId, function () use ($runId, $userName): void {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw new DatevException('closed', 'Der Lauf ist bereits beendet.');
            }
            $this->connection->update(self::RUNS, ['status' => 'cancelled', 'finished_at' => self::now(), 'files' => null], ['id' => $runId]);
            if ($run['kind'] === self::KIND_FINAL) {
                $this->store->log('cancelled', $userName !== '' ? $userName : (string) $run['user_name'], null, self::attempt($run) . sprintf('abgebrochen nach %d von %d Belegen.', $run['processed'], $run['total']), LogMessage::CANCELLED, self::attemptValues($run));
            }
            $this->removeFiles($runId);
        });
    }

    /**
     * Deletes a run with its files. A finished final export stays: its documents, messages and files prove what was
     * handed over, even after the export was reversed. Deleting one that is still open is logged like cancelling it.
     */
    public function delete(int $runId, string $userName = ''): void
    {
        $this->locked($runId, function () use ($runId, $userName): void {
            $run = $this->run($runId);
            if ($run['kind'] === self::KIND_FINAL && $run['status'] === 'done') {
                throw new DatevException('final_kept', 'Ein endgültiger Export lässt sich nicht löschen. Er gehört zum Nachweis der Übergabe.');
            }
            if ($run['kind'] === self::KIND_FINAL && $run['status'] === 'open') {
                $this->store->log('cancelled', $userName !== '' ? $userName : (string) $run['user_name'], null, self::attempt($run) . sprintf('gelöscht nach %d von %d Belegen.', $run['processed'], $run['total']), LogMessage::DELETED, self::attemptValues($run));
            }
            $this->removeFiles($runId);
            $this->connection->delete(self::ITEMS, ['run_id' => $runId]);
            $this->connection->delete(self::RUNS, ['id' => $runId]);
        });
    }

    /**
     * Runs older than the retention period of the settings: previews, trial exports, cancelled and failed runs.
     * Successful final exports are kept with their files (they are the delivered batches). Returns the IDs (deleted
     * unless $dryRun).
     *
     * @return list<int>
     */
    public function cleanup(?int $days = null, bool $dryRun = false): array
    {
        $days ??= $this->store->load()->retentionDays;
        if ($days <= 0) {
            return [];
        }
        $before = (new DateTimeImmutable(sprintf('-%d days', $days)))->format('Y-m-d H:i:s');
        $ids = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM ' . self::RUNS . " WHERE COALESCE(finished_at, created_at) < ? AND NOT (kind = 'final' AND status = 'done') ORDER BY id",
            [$before]
        ));
        $deleted = [];
        foreach ($ids as $id) {
            if ($dryRun) {
                $deleted[] = $id;
                continue;
            }
            try {
                $this->delete($id, LogMessage::USER_CLEANUP);
                $deleted[] = $id;
            } catch (DatevException) {
                // Being worked on: next time
            }
        }

        return $deleted;
    }

    /**
     * @return array<string, mixed>
     */
    public function run(int $runId): array
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::RUNS . ' WHERE id = ?', [$runId]);
        if ($run === false) {
            throw new DatevException('not_found', 'Unbekannter Lauf.');
        }

        return $run;
    }

    /**
     * Latest runs, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(int $limit): array
    {
        return array_map(
            fn (array $run): array => $this->present($run),
            $this->connection->fetchAllAssociative('SELECT * FROM ' . self::RUNS . ' ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)))
        );
    }

    /**
     * Run for the Admin API and the console.
     *
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    public function present(array $run): array
    {
        $files = [];
        foreach (self::decode($run['files'] ?? null) as $key => $file) {
            if (\is_array($file)) {
                $files[] = ['key' => (string) $key] + $file;
            }
        }
        $summary = self::decode($run['summary'] ?? null) + self::emptySummary();
        $accounts = array_values(\is_array($summary['accounts']) ? $summary['accounts'] : []);
        usort($accounts, static fn (array $a, array $b): int => [$a['account'], $a['rate']] <=> [$b['account'], $b['rate']]);
        $summary['accounts'] = $accounts;

        return [
            'id' => (int) $run['id'],
            'kind' => (string) $run['kind'],
            'status' => (string) $run['status'],
            'from' => (string) $run['period_from'],
            'to' => (string) $run['period_to'],
            'options' => array_intersect_key(self::decode($run['options']), array_flip(['pdfs', 'debtors'])),
            'userName' => (string) $run['user_name'],
            'createdAt' => self::dateTime($run['created_at']),
            'finishedAt' => self::dateTime($run['finished_at']),
            'total' => (int) $run['total'],
            'processed' => (int) $run['processed'],
            'summary' => $summary,
            'files' => $files,
            'message' => $run['message'] !== null ? (string) $run['message'] : null,
            'exportId' => $run['export_id'] !== null ? (int) $run['export_id'] : null,
            'background' => (int) ($run['background'] ?? 0) === 1,
            'backgroundError' => \is_string($run['background_error'] ?? null) && $run['background_error'] !== '' ? $run['background_error'] : null,
        ];
    }

    /**
     * Hands an open run to the common background worker ({@see DatevBackgroundRunHandler}) or takes it out; clears
     * the reason of an earlier stop.
     */
    public function hand(int $runId, bool $background): void
    {
        $this->run($runId);
        $this->connection->update(self::RUNS, ['background' => $background ? 1 : 0, 'background_error' => null], ['id' => $runId]);
    }

    /**
     * Documents of a run with their bookings and messages, by date (a page). The documents a final export does not
     * contain are only listed if their state is asked for.
     *
     * @param list<int> $states
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function items(int $runId, array $states, int $page, int $limit): array
    {
        $this->run($runId);
        $where = 'i.run_id = :run' . ($states !== [] ? ' AND i.state IN (' . implode(',', array_map('intval', $states)) . ')' : ' AND i.state <> ' . self::STATE_LEFT);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' i WHERE ' . $where, ['run' => $runId]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT i.document_id, i.state, i.bookings, i.messages, i.doc_number, i.doc_date, i.doc_amount, i.booked_cents, i.reference_number, i.files, i.printed_date,
                    COALESCE(i.type_key, t.`key`) AS type_key, COALESCE(i.type_name, t.name) AS type_name, COALESCE(i.currency, o.currency) AS currency, d.orderID, COALESCE(i.order_number, o.ordernumber) AS ordernumber
             FROM ' . self::ITEMS . ' i
             LEFT JOIN s_order_documents d ON d.id = i.document_id
             LEFT JOIN s_core_documents t ON t.id = d.type
             LEFT JOIN s_order o ON o.id = d.orderID
             WHERE ' . $where . '
             ORDER BY i.doc_date, i.document_id
             LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            ['run' => $runId]
        );

        return ['total' => $total, 'items' => array_map(static function (array $row): array {
            $bookings = self::decode($row['bookings']);
            $messages = self::decode($row['messages']);

            return [
                'documentId' => (int) $row['document_id'],
                'type' => $row['type_key'] !== null ? (string) $row['type_key'] : null,
                'number' => (string) $row['doc_number'],
                'date' => $row['doc_date'] !== null ? substr((string) $row['doc_date'], 0, 10) : null,
                'printedDate' => $row['printed_date'] !== null ? (string) $row['printed_date'] : null,
                'orderId' => $row['orderID'] !== null ? (int) $row['orderID'] : null,
                'orderNumber' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
                'state' => self::STATE_NAMES[(int) $row['state']] ?? 'open',
                'bookings' => \is_array($bookings['bookings'] ?? null) ? $bookings['bookings'] : [],
                'details' => \is_array($bookings['details'] ?? null) ? $bookings['details'] : [],
                'zeroPositions' => \is_array($bookings['zeroPositions'] ?? null) ? $bookings['zeroPositions'] : [],
                'errors' => \is_array($messages['errors'] ?? null) ? $messages['errors'] : [],
                'warnings' => \is_array($messages['warnings'] ?? null) ? $messages['warnings'] : [],
                'warningCodes' => self::warningCodes($messages),
                'typeName' => (string) $row['type_name'],
                'amountCents' => (int) round(abs((float) $row['doc_amount']) * 100),
                'currency' => (string) $row['currency'],
                'referenceNumber' => (string) $row['reference_number'] !== '' ? (string) $row['reference_number'] : null,
                'bookedCents' => $row['booked_cents'] !== null ? (int) $row['booked_cents'] : null,
                'files' => (object) self::decode($row['files']),
                'leftReason' => (int) $row['state'] === self::STATE_LEFT ? (string) ($messages['reason'] ?? '') : null,
            ];
        }, $rows)];
    }

    /**
     * Path and download name of a file of a finished export run.
     *
     * @return array{path: string, name: string, type: string}
     */
    public function file(int $runId, string $key): array
    {
        $run = $this->run($runId);
        $file = self::decode($run['files'])[$key] ?? null;
        $path = $this->directory . '/' . $runId . '/' . (\is_array($file) ? (string) ($file['file'] ?? '') : '');
        if (!\is_array($file) || !is_file($path)) {
            throw new DatevException('not_found', 'Datei nicht vorhanden (Lauf nicht abgeschlossen oder gelöscht).');
        }

        return ['path' => $path, 'name' => (string) $file['name'], 'type' => (string) $file['type']];
    }

    /**
     * Code and values of the hints of a document that have them, in the order of the hints; null for the others.
     *
     * @param array<mixed> $messages as stored with the document of the run
     *
     * @return list<array<mixed>|null>
     */
    public static function warningCodes(array $messages): array
    {
        $codes = \is_array($messages['warningCodes'] ?? null) ? $messages['warningCodes'] : [];

        return array_map(
            static fn (int $index): ?array => \is_array($codes[$index] ?? null) ? $codes[$index] : null,
            array_keys(\is_array($messages['warnings'] ?? null) ? array_values($messages['warnings']) : [])
        );
    }

    /**
     * Protected for the tests only (ZIP files that cannot be written).
     */
    protected function zip(int $runId, string $file): ZipArchive
    {
        $zip = new ZipArchive();
        if (@$zip->open($this->directory . '/' . $runId . '/' . $file, ZipArchive::CREATE) !== true) {
            throw new DatevFileException('ZIP file of the DATEV export could not be opened.');
        }

        return $zip;
    }

    /**
     * Finishes a run whose documents are all processed: files, and for a final export the lock.
     */
    private function finish(int $runId): void
    {
        $run = $this->run($runId);
        $summary = self::decode($run['summary']) + self::emptySummary();
        $summary['gaps'] = $this->reconciliation->gapList((string) $run['period_from'], (string) $run['period_to']);
        $this->connection->update(self::RUNS, ['summary' => self::json($summary)], ['id' => $runId]);
        $files = [];
        if ($run['kind'] !== self::KIND_PREVIEW) {
            try {
                $files = $this->closeFiles($runId, $run);
            } catch (DatevFileException $exception) {
                $this->failWriting($runId, $exception);

                return;
            }
        }
        if ($run['kind'] !== self::KIND_FINAL) {
            $this->connection->update(self::RUNS, ['status' => 'done', 'finished_at' => self::now(), 'files' => self::json($files)], ['id' => $runId]);

            return;
        }

        if ($this->connection->fetchOne('SELECT 1 FROM ' . self::ITEMS . ' WHERE run_id = ? AND type_key IS NULL LIMIT 1', [$runId]) !== false) {
            // Its documents lack what the evidence needs (migration 3395)
            $this->fail($runId, 'Der Export wurde vor einem Update des Shops begonnen. Kein Beleg gilt als übergeben; bitte den Export neu starten.');

            return;
        }
        $errors = (int) ($summary['states']['error'] ?? 0);
        if ($errors > 0) {
            $this->fail($runId, sprintf('%d Belege mit Fehlern. Kein Beleg gilt als übergeben; bitte die Fehler beheben und den Export neu starten.', $errors));

            return;
        }
        $changed = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::ITEMS . ' i LEFT JOIN s_order_documents d ON d.id = i.document_id
             WHERE i.run_id = ? AND i.state IN (?, ?)
               AND (d.id IS NULL OR NOT (d.docID <=> i.doc_number) OR NOT (d.date <=> i.doc_date) OR NOT (d.amount <=> i.doc_amount))',
            [$runId, self::STATE_OK, self::STATE_WARNING]
        );
        if ($changed > 0) {
            $this->fail($runId, sprintf('%d Belege wurden während des Laufs geändert oder gelöscht. Kein Beleg gilt als übergeben; bitte den Export neu starten.', $changed));

            return;
        }

        // With the debtors counted by closeFiles()
        $summary = self::decode($this->connection->fetchOne('SELECT summary FROM ' . self::RUNS . ' WHERE id = ?', [$runId])) + self::emptySummary();
        $now = self::now();
        $extf = $files[self::FILE_EXTF] ?? ['name' => '', 'sha256' => ''];
        $userName = (string) $run['user_name'];
        $this->connection->beginTransaction();
        try {
            $this->connection->insert(DatevLock::EXPORTS, [
                'run_id' => $runId,
                'period_from' => (string) $run['period_from'],
                'period_to' => (string) $run['period_to'],
                'created_at' => $now,
                'user_id' => $run['user_id'] !== null ? (int) $run['user_id'] : null,
                'user_name' => $userName,
                'documents' => (int) ($summary['states']['ok'] ?? 0) + (int) ($summary['states']['warning'] ?? 0),
                'bookings' => (int) $summary['bookings'],
                'file_name' => (string) $extf['name'],
                'sha256' => (string) $extf['sha256'],
            ]);
            $exportId = (int) $this->connection->lastInsertId();
            $this->connection->executeStatement(
                'INSERT INTO ' . DatevLock::DOCUMENTS . ' (document_id, export_id, exported_at)
                 SELECT document_id, ?, ? FROM ' . self::ITEMS . ' WHERE run_id = ? AND state IN (?, ?)',
                [$exportId, $now, $runId, self::STATE_OK, self::STATE_WARNING]
            );
            $this->documentLog?->write(
                DocumentLog::EXPORTED,
                array_map(intval(...), $this->connection->fetchFirstColumn('SELECT document_id FROM ' . DatevLock::DOCUMENTS . ' WHERE export_id = ?', [$exportId])),
                'DATEV ' . $exportId,
                $userName
            );
            // Customer accounts as delivered: later exports only contain new or changed ones. An unchanged account keeps
            // the export that delivered it, so that reversing that export delivers it again.
            $this->connection->executeStatement(
                'INSERT INTO ' . self::DEBTORS . ' (account, hash, export_id, exported_at)
                 SELECT account, hash, ?, ? FROM ' . self::RUN_DEBTORS . ' WHERE run_id = ?
                 ON DUPLICATE KEY UPDATE export_id = IF(' . self::DEBTORS . '.hash = VALUES(hash), ' . self::DEBTORS . '.export_id, VALUES(export_id)),
                     exported_at = IF(' . self::DEBTORS . '.hash = VALUES(hash), ' . self::DEBTORS . '.exported_at, VALUES(exported_at)), hash = VALUES(hash)',
                [$exportId, $now, $runId]
            );
            $described = array_map(
                static fn (array $file): string => sprintf('Datei %s (%d Byte), SHA-256 %s', $file['name'], $file['size'], $file['sha256']),
                array_filter($files, static fn (string $key): bool => $key === self::FILE_POSITIONS || str_starts_with($key, self::FILE_EXTF), \ARRAY_FILTER_USE_KEY)
            );
            $this->connection->update(self::RUNS, ['status' => 'done', 'finished_at' => $now, 'files' => self::json($files), 'export_id' => $exportId], ['id' => $runId]);
            $this->evidence->store($exportId, $run, $summary, DatevSettings::fromStored(self::decode($run['settings'])), $files, $now);
            $this->store->log('finalize', $userName, $exportId, sprintf('Zeitraum %s bis %s, %s', $run['period_from'], $run['period_to'], implode(', ', $described)), LogMessage::FINALIZE, ['from' => $run['period_from'], 'to' => $run['period_to'], 'files' => str_replace(' Byte), SHA', ' B), SHA', implode(', ', array_map(static fn (string $text): string => substr($text, \strlen('Datei ')), $described)))]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->logger->error('DATEV export: final export could not be locked.', ['run' => $runId, 'exception' => $exception]);
            $this->fail($runId, 'Der Export konnte nicht als endgültig vermerkt werden (z. B. weil ein anderer Export dieselben Belege übernommen hat oder der Nachweis nicht geschrieben werden konnte). Kein Beleg gilt als übergeben.');
        }
    }

    /**
     * Ends a run as failed. Its files are of no use any more and are deleted at once: after a full disk the next export
     * needs their space. The run stays with its documents and messages until the cleanup; a failed final export is logged for
     * good, with the first documents that had errors.
     */
    private function fail(int $runId, string $message): void
    {
        $this->connection->update(self::RUNS, ['status' => 'failed', 'finished_at' => self::now(), 'message' => $message], ['id' => $runId]);
        $run = $this->run($runId);
        if ($run['kind'] === self::KIND_FINAL) {
            $errors = $this->items($runId, [self::STATE_ERROR], 1, self::LOGGED_ERRORS);
            $documents = array_map(static fn (array $item): string => "\n" . (ExportDocumentList::TYPE_NAMES[$item['type']] ?? $item['typeName']) . ' ' . $item['number'] . ': ' . implode(' ', $item['errors']), $errors['items']);
            $text = $message . implode('', $documents) . ($errors['total'] > self::LOGGED_ERRORS ? "\n…" : '');
            $this->store->log('failed', (string) $run['user_name'], null, self::attempt($run) . $text, LogMessage::FAILED, ['text' => $text] + self::attemptValues($run));
        }
        $this->removeFiles($runId);
    }

    /**
     * The date on a document can be chosen, the shop stores the day it was created. That day decides on the period and is
     * the date of the booking.
     *
     * @return array{text: string, message: array{code: string, values: array<string, string>}}|null
     */
    private static function dateWarning(string $stored, string $printed): ?array
    {
        if ($printed === '' || $printed === substr($stored, 0, 10)) {
            return null;
        }

        return [
            'text' => sprintf('Auf dem Beleg steht das Datum %s. Für Zeitraum und Buchung gilt der Tag der Erstellung, %s.', (new DateTimeImmutable($printed))->format('d.m.Y'), (new DateTimeImmutable($stored))->format('d.m.Y')),
            'message' => ['code' => LogMessage::PRINTED_DATE, 'values' => ['printed' => $printed, 'created' => substr($stored, 0, 10)]],
        ];
    }

    /**
     * @param array<string, mixed> $run
     */
    private static function attempt(array $run): string
    {
        return sprintf('Lauf %d, Zeitraum %s bis %s: ', $run['id'], $run['period_from'], $run['period_to']);
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, int|string>
     */
    private static function attemptValues(array $run): array
    {
        return ['run' => (int) $run['id'], 'from' => (string) $run['period_from'], 'to' => (string) $run['period_to'], 'processed' => (int) $run['processed'], 'total' => (int) $run['total']];
    }

    private function failWriting(int $runId, DatevFileException $exception): void
    {
        $this->logger->error('DATEV export: a file could not be written.', ['run' => $runId, 'exception' => $exception]);
        $this->fail($runId, self::WRITE_FAILED);
    }

    /**
     * Starts the first booking file and the file with the positions.
     *
     * @return array{extfNumber: int, extfBookings: int, extfSize: int, positionsSize: int}
     */
    private function startFiles(int $runId, string $kind, DateTimeImmutable $from, DateTimeImmutable $to, DatevSettings $settings): array
    {
        $directory = $this->directory . '/' . $runId;
        if (!is_dir($directory) && !@mkdir($directory, 0o770, true) && !is_dir($directory)) {
            throw new DatevFileException('Directory of the DATEV export could not be created.');
        }
        $extf = $this->startExtf($runId, 1, $kind, $from, $to, $settings);
        $extfSize = self::size($extf);
        fclose($extf);
        $positions = $this->open($runId, self::POSITIONS, 'wb');
        try {
            self::put($positions, PositionFile::header());

            return ['extfNumber' => 1, 'extfBookings' => 0, 'extfSize' => $extfSize, 'positionsSize' => self::size($positions)];
        } finally {
            fclose($positions);
        }
    }

    /**
     * Starts a booking file with its header. Every file is a booking batch of its own; from the second on, the label
     * ends with the number of the part.
     *
     * @return resource
     */
    private function startExtf(int $runId, int $number, string $kind, DateTimeImmutable $from, DateTimeImmutable $to, DatevSettings $settings)
    {
        [$month, $day] = $settings->fiscalYearStartParts();
        $label = ($kind === self::KIND_TRIAL ? 'Probe ' : '') . $settings->batchLabel;
        $part = $number > 1 ? ' Teil ' . $number : '';
        $header = new ExtfHeader(
            consultantNumber: $settings->consultantNumber,
            clientNumber: $settings->clientNumber,
            fiscalYearStart: ExtfFormat::fiscalYearStartFor($from, $month, $day),
            accountLength: $settings->accountLength,
            from: $from,
            to: $to,
            label: mb_substr($label, 0, ExtfFormat::LABEL_MAX - \strlen($part)) . $part,
            chart: $settings->chart,
            dictationCode: $settings->dictationCode,
        );
        $stream = $this->open($runId, self::extfFile($number), 'wb');
        try {
            ExtfWriter::start($stream, $header);
        } catch (DatevFileException $exception) {
            fclose($stream);

            throw $exception;
        }

        return $stream;
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, array{name: string, file: string, type: string, size: int, sha256: string}>
     */
    private function closeFiles(int $runId, array $run): array
    {
        $directory = $this->directory . '/' . $runId;
        $suffix = str_replace('-', '', (string) $run['period_from']) . '_' . str_replace('-', '', (string) $run['period_to']) . ($run['kind'] === self::KIND_TRIAL ? '_Probe' : '');
        $options = self::decode($run['options']);
        $settings = DatevSettings::fromStored(self::decode($run['settings']));
        $files = [];
        $batches = (int) ($options['extfNumber'] ?? 1);
        for ($number = 1; $number <= $batches; ++$number) {
            $key = $number === 1 ? self::FILE_EXTF : self::FILE_EXTF . '_' . $number;
            $files[$key] = self::describeFile($directory, self::extfFile($number), 'EXTF_Buchungsstapel_' . $suffix . ($batches > 1 ? '_Teil' . $number : '') . '.csv', 'text/csv');
        }
        if (is_file($directory . '/' . self::POSITIONS)) {
            $files[self::FILE_POSITIONS] = self::describeFile($directory, self::POSITIONS, 'Positionen_' . $suffix . '.csv', 'text/csv');
        }
        if ((bool) ($options['pdfs'] ?? false)) {
            $packages = array_map('intval', $this->connection->fetchFirstColumn('SELECT DISTINCT package FROM ' . self::RUN_FILES . ' WHERE run_id = ? ORDER BY package', [$runId]));
            foreach ($packages as $number) {
                $this->closePackage($runId, $number);
                $key = $number === 1 ? self::FILE_PDFS : self::FILE_PDFS . '_' . $number;
                $name = 'Belege_' . $suffix . (\count($packages) > 1 ? '_Teil' . $number : '') . '.zip';
                $files[$key] = self::describeFile($directory, self::packageFile($number), $name, 'application/zip');
            }
            $xmlPackages = 0;
            while (is_file($directory . '/' . self::xmlPackageFile($xmlPackages + 1))) {
                ++$xmlPackages;
            }
            for ($number = 1; $number <= $xmlPackages; ++$number) {
                $key = $number === 1 ? self::FILE_XMLS : self::FILE_XMLS . '_' . $number;
                $name = 'E-Rechnungen_' . $suffix . ($xmlPackages > 1 ? '_Teil' . $number : '') . '.zip';
                $files[$key] = self::describeFile($directory, self::xmlPackageFile($number), $name, 'application/zip');
            }
        }
        if ((bool) ($options['debtors'] ?? false)) {
            [$written, $unchanged] = $this->writeDebtors($runId, $run, $settings);
            $summary = self::decode($this->connection->fetchOne('SELECT summary FROM ' . self::RUNS . ' WHERE id = ?', [$runId])) + self::emptySummary();
            $summary['debtors'] = ['written' => $written, 'unchanged' => $unchanged];
            $this->connection->update(self::RUNS, ['summary' => self::json($summary)], ['id' => $runId]);
            if ($written > 0) {
                $files[self::FILE_DEBTORS] = self::describeFile($directory, 'debitoren.csv', 'EXTF_Debitoren_' . $suffix . '.csv', 'text/csv');
            }
        }

        return $files;
    }

    /**
     * Adds the document.xml to a package (ZIP file) and closes it.
     */
    private function closePackage(int $runId, int $number): void
    {
        $xmlPath = $this->directory . '/' . $runId . '/document-' . $number . '.xml';
        DocumentPackage::writeDocumentXml($xmlPath, $this->packageDocuments($runId, $number), new DateTimeImmutable());
        $zip = $this->zip($runId, self::packageFile($number));
        $added = $zip->addFile($xmlPath, DocumentPackage::FILE);
        // Written only now; without document.xml the package must not pass as an export
        $closed = @$zip->close();
        @unlink($xmlPath);
        if (!$added || !$closed) {
            throw new DatevFileException('document.xml could not be added to package ' . $number . ' of the DATEV export.');
        }
    }

    /**
     * Files of a package, a block at a time.
     *
     * @return Generator<array{guid: string, file: string}>
     */
    private function packageDocuments(int $runId, int $number): Generator
    {
        $last = -1;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT document_id, guid, file_name FROM ' . self::RUN_FILES . ' WHERE run_id = ? AND package = ? AND document_id > ? ORDER BY document_id LIMIT ' . self::BLOCK,
                [$runId, $number, $last]
            );
            foreach ($rows as $row) {
                $last = (int) $row['document_id'];
                yield ['guid' => (string) $row['guid'], 'file' => (string) $row['file_name']];
            }
        } while (\count($rows) === self::BLOCK);
    }

    /**
     * Customer master data in the DATEV format "Debitoren/Kreditoren", one row per account of the run; with the
     * setting "only new or changed" without accounts delivered unchanged by an earlier final export.
     *
     * @param array<string, mixed> $run
     *
     * @return array{0: int, 1: int} rows written, accounts left out as unchanged
     */
    private function writeDebtors(int $runId, array $run, DatevSettings $settings): array
    {
        $from = new DateTimeImmutable((string) $run['period_from']);
        [$month, $day] = $settings->fiscalYearStartParts();
        $header = new ExtfHeader(
            consultantNumber: $settings->consultantNumber,
            clientNumber: $settings->clientNumber,
            fiscalYearStart: ExtfFormat::fiscalYearStartFor($from, $month, $day),
            accountLength: $settings->accountLength,
            from: $from,
            to: new DateTimeImmutable((string) $run['period_to']),
            label: '',
            chart: $settings->chart,
        );
        $out = $this->open($runId, 'debitoren.csv', 'wb');
        $written = 0;
        $unchanged = 0;
        try {
            self::put($out, ExtfFormat::encode(DebtorFormat::headerRow($header)));
            self::put($out, ExtfFormat::encode(DebtorFormat::columnRow()));
            $last = '';
            do {
                $rows = $this->connection->fetchAllAssociative(
                    'SELECT r.account, r.data, r.hash, d.hash AS exported_hash FROM ' . self::RUN_DEBTORS . ' r
                     LEFT JOIN ' . self::DEBTORS . ' d ON d.account = r.account
                     WHERE r.run_id = ? AND r.account > ? ORDER BY r.account LIMIT ' . self::BLOCK,
                    [$runId, $last]
                );
                foreach ($rows as $row) {
                    $last = (string) $row['account'];
                    if ($settings->debtorsOnlyChanged && $row['exported_hash'] === $row['hash']) {
                        ++$unchanged;
                        continue;
                    }
                    self::put($out, ExtfFormat::encode(DebtorFormat::dataRow(Debtor::fromArray(self::decode($row['data'])))));
                    ++$written;
                }
            } while (\count($rows) === self::BLOCK);
        } finally {
            fclose($out);
        }
        if ($written === 0) {
            unlink($this->directory . '/' . $runId . '/debitoren.csv');
        }

        return [$written, $unchanged];
    }

    /**
     * Hash (file name) of the documents and the state of their e-invoice (empty without one).
     *
     * @param list<int> $ids
     *
     * @return array<int, array{hash: string, status: string, pdf: string}>
     */
    private function originals(array $ids): array
    {
        $originals = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.hash, e.status, e.pdf FROM s_order_documents d
             LEFT JOIN s_nuevo5_e_invoice e ON e.document_id = d.id
             WHERE d.id IN (' . implode(',', array_map('intval', $ids)) . ')'
        );
        foreach ($rows as $row) {
            $originals[(int) $row['id']] = ['hash' => (string) $row['hash'], 'status' => (string) $row['status'], 'pdf' => (string) $row['pdf']];
        }

        return $originals;
    }

    /**
     * Warning if the PDF of a document cannot go into the package, otherwise null.
     */
    private function checkPdf(string $hash, int $documentId): ?string
    {
        try {
            $path = EInvoiceService::pdfPath($hash);
            if ($hash === '' || !$this->privateFiles->fileExists($path)) {
                return 'PDF des Belegs nicht gefunden; der Beleg steht ohne Bild im Export.';
            }
            if ($this->privateFiles->fileSize($path) > DocumentPackage::MAX_FILE_BYTES) {
                return 'PDF größer als 20 MB (Grenze von DATEV); der Beleg steht ohne Bild im Export.';
            }
        } catch (Throwable $exception) {
            $this->logger->warning('DATEV export: PDF of a document could not be read.', ['document' => $documentId, 'exception' => $exception]);

            return self::PDF_UNREADABLE;
        }

        return null;
    }

    /**
     * Warning if the e-invoice of a document that should be an XML file of its own is missing, otherwise null.
     */
    private function checkXml(string $hash, string $status, int $documentId): ?string
    {
        if ($status !== EInvoiceResult::STATUS_CREATED) {
            return 'E-Rechnung wurde beim Erstellen des Belegs nicht erzeugt; der Beleg steht ohne E-Rechnung im Export.';
        }
        try {
            if ($hash === '' || !$this->privateFiles->fileExists(EInvoiceService::path($hash))) {
                return 'E-Rechnung (XML) des Belegs nicht gefunden; das Original fehlt im Export.';
            }
        } catch (Throwable $exception) {
            $this->logger->warning('DATEV export: e-invoice of a document could not be read.', ['document' => $documentId, 'exception' => $exception]);

            return self::XML_UNREADABLE;
        }

        return null;
    }

    /**
     * Copies the PDF of a document into a temporary file and adds it to the ZIP file of the current package (written
     * when the ZIP file is closed at the end of the step); a new package when the current one is full. The document
     * gets its GUID. Returns the temporary file and the GUID, or null with a warning.
     *
     * @param array<string, ZipArchive>                  $zips
     * @param array{number: int, count: int, bytes: int} $package
     * @param list<array{string, list<mixed>}>           $statements
     *
     * @return array{temp: string, guid: string, file: array{package: int, name: string, size: int, sha256: string}}|null
     */
    private function addPdf(array &$zips, array &$package, array &$statements, int $runId, DatevDocument $document, string $hash, ?string &$warning): ?array
    {
        $temp = $this->copy(EInvoiceService::pdfPath($hash), $runId, 'pdf-' . $document->id . '.tmp');
        if ($temp === null) {
            $warning = self::PDF_UNREADABLE;

            return null;
        }
        $guid = $this->guidFor($document->id);
        $file = DocumentPackage::fileName($document->type, $document->number, $document->id);
        $this->addToPackage($zips, $package, $runId, self::packageFile(...), $temp['path'], $file);
        $statements[] = [
            'INSERT INTO ' . self::RUN_FILES . ' (run_id, document_id, package, file_name, guid) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE package = VALUES(package), file_name = VALUES(file_name), guid = VALUES(guid)',
            [$runId, $document->id, $package['number'], $file, $guid],
        ];

        return ['temp' => $temp['path'], 'guid' => $guid, 'file' => ['package' => $package['number'], 'name' => $file, 'size' => $temp['size'], 'sha256' => $temp['sha256']]];
    }

    /**
     * Adds the e-invoice of a document unchanged to the ZIP file of the e-invoices, with the name of its PDF. Returns
     * the temporary file, or null with a warning.
     *
     * @param array<string, ZipArchive>                  $zips
     * @param array{number: int, count: int, bytes: int} $package
     *
     * @return array{temp: string, file: array{package: int, name: string, size: int, sha256: string}}|null
     */
    private function addXml(array &$zips, array &$package, int $runId, DatevDocument $document, string $hash, ?string &$warning): ?array
    {
        $temp = $this->copy(EInvoiceService::path($hash), $runId, 'xml-' . $document->id . '.tmp');
        if ($temp === null) {
            $warning = self::XML_UNREADABLE;

            return null;
        }
        $file = DocumentPackage::fileName($document->type, $document->number, $document->id, 'xml');
        $this->addToPackage($zips, $package, $runId, self::xmlPackageFile(...), $temp['path'], $file);

        return ['temp' => $temp['path'], 'file' => ['package' => $package['number'], 'name' => $file, 'size' => $temp['size'], 'sha256' => $temp['sha256']]];
    }

    /**
     * @param array<string, ZipArchive>                  $zips
     * @param array{number: int, count: int, bytes: int} $package
     * @param callable(int): string                      $zipName
     */
    private function addToPackage(array &$zips, array &$package, int $runId, callable $zipName, string $temp, string $file): void
    {
        $size = (int) filesize($temp);
        if (!DocumentPackage::fits($package['count'], $package['bytes'], $size)) {
            $package = ['number' => $package['number'] + 1, 'count' => 0, 'bytes' => 0];
        }
        $name = $zipName($package['number']);
        $zips[$name] ??= $this->zip($runId, $name);
        if (!@$zips[$name]->addFile($temp, $file)) {
            throw new DatevFileException('File could not be added to a ZIP file of the DATEV export.');
        }
        ++$package['count'];
        $package['bytes'] += $size;
    }

    /**
     * Copies a private file into the directory of the run; null (logged) if it cannot be read completely. If the copy
     * cannot be written, that is no fault of the document: the run fails (DatevFileException).
     *
     * @return array{path: string, size: int, sha256: string}|null
     */
    private function copy(string $path, int $runId, string $name): ?array
    {
        $hash = hash_init('sha256');
        $temp = $this->directory . '/' . $runId . '/' . $name;
        $target = $this->open($runId, $name, 'wb');
        try {
            $source = $this->privateFiles->readStream($path);
            try {
                $bytes = 0;
                while (!feof($source)) {
                    $data = fread($source, self::COPY_BYTES);
                    if ($data === false) {
                        break;
                    }
                    self::put($target, $data);
                    hash_update($hash, $data);
                    $bytes += \strlen($data);
                }
            } finally {
                fclose($source);
            }
            if ($bytes !== $this->privateFiles->fileSize($path)) {
                throw new RuntimeException('File was not read completely.');
            }
        } catch (DatevFileException $exception) {
            @unlink($temp);

            throw $exception;
        } catch (Throwable $exception) {
            $this->logger->warning('DATEV export: file of a document could not be read.', ['run' => $runId, 'path' => $path, 'exception' => $exception]);
            @unlink($temp);

            return null;
        } finally {
            fclose($target);
        }

        return ['path' => $temp, 'size' => $bytes, 'sha256' => hash_final($hash)];
    }

    /**
     * @return array{number: int, count: int, bytes: int}
     */
    private static function packageState(mixed $stored): array
    {
        $stored = \is_array($stored) ? $stored : [];

        return ['number' => max(1, (int) ($stored['number'] ?? 1)), 'count' => (int) ($stored['count'] ?? 0), 'bytes' => (int) ($stored['bytes'] ?? 0)];
    }

    /**
     * GUID of a document; created once and kept, so a document exported again keeps its link in DATEV.
     */
    private function guidFor(int $documentId): string
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO ' . self::GUIDS . ' (document_id, guid, created_at) VALUES (?, ?, ?)',
            [$documentId, DocumentPackage::newGuid(), self::now()]
        );

        return (string) $this->connection->fetchOne('SELECT guid FROM ' . self::GUIDS . ' WHERE document_id = ?', [$documentId]);
    }

    private static function packageFile(int $number): string
    {
        return 'belege-' . $number . '.zip';
    }

    private static function xmlPackageFile(int $number): string
    {
        return 'e-rechnungen-' . $number . '.zip';
    }

    private static function extfFile(int $number): string
    {
        return $number === 1 ? 'extf.csv' : 'extf-' . $number . '.csv';
    }

    /**
     * File written by several steps, opened for appending and cut back to the size after the last finished step (rows
     * of a killed step).
     *
     * @return resource
     */
    private function openPart(int $runId, string $file, mixed $stored)
    {
        $stream = $this->open($runId, $file);
        // Runs started before the size was stored: nothing to compare with
        if (\is_int($stored)) {
            $size = self::size($stream);
            if ($size < $stored || ($size > $stored && !ftruncate($stream, max(0, $stored)))) {
                fclose($stream);

                throw new DatevFileException('File ' . $file . ' of the DATEV export is incomplete.');
            }
        }

        return $stream;
    }

    /**
     * @param resource $stream
     */
    private static function size($stream): int
    {
        return (int) (fstat($stream)['size'] ?? 0);
    }

    /**
     * @return resource
     */
    private function open(int $runId, string $name, string $mode = 'ab')
    {
        $stream = @fopen($this->directory . '/' . $runId . '/' . $name, $mode);
        if ($stream === false) {
            throw new DatevFileException('File of the DATEV export could not be opened.');
        }

        return $stream;
    }

    private function removeFiles(int $runId): void
    {
        $directory = $this->directory . '/' . $runId;
        if (!is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..' && is_file($directory . '/' . $entry)) {
                // What cannot be deleted now is left to the cleanup, it must not hide why the run failed
                @unlink($directory . '/' . $entry);
            }
        }
        @rmdir($directory);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(int $runId, callable $work): mixed
    {
        $name = self::LOCK_PREFIX . $runId;
        if (!ShopLock::acquire($this->connection, $name)) {
            throw new DatevException('busy', 'Der Lauf wird gerade von einer anderen Anfrage bearbeitet.');
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, $name);
        }
    }

    /**
     * @return array{name: string, file: string, type: string, size: int, sha256: string}
     */
    private static function describeFile(string $directory, string $file, string $name, string $type): array
    {
        $path = $directory . '/' . $file;
        $size = @filesize($path);
        $hash = @hash_file('sha256', $path);
        if ($size === false || $hash === false) {
            throw new DatevFileException('File ' . $file . ' of the DATEV export could not be read.');
        }

        return ['name' => $name, 'file' => $file, 'type' => $type, 'size' => $size, 'sha256' => $hash];
    }

    /**
     * @return array{states: array<string, int>, accounts: array<string, mixed>, bookings: int, debitCents: int, creditCents: int, zeroPositions: array{count: int, list: list<array<string, mixed>>}, notBooked: array{documents: int, positions: int, amounts: array<string, int>}, gaps: list<array{type: string, from: int, to: int}>, debtors: array{written: int, unchanged: int}, eInvoices: array{files: int, missing: int}}
     */
    private static function emptySummary(): array
    {
        return ['states' => ['ok' => 0, 'warning' => 0, 'error' => 0], 'accounts' => [], 'bookings' => 0, 'debitCents' => 0, 'creditCents' => 0, 'zeroPositions' => ['count' => 0, 'list' => []], 'notBooked' => ['documents' => 0, 'positions' => 0, 'amounts' => []], 'gaps' => [], 'debtors' => ['written' => 0, 'unchanged' => 0], 'eInvoices' => ['files' => 0, 'missing' => 0]];
    }

    /**
     * Totals per contra account, tax key, case and rate (in euro cents; foreign currency with the base amount). The
     * amounts that are not booked are added up without sign, in cents of the currency of the document.
     *
     * @param array<string, mixed> $summary
     *
     * @return array<string, mixed>
     */
    private static function addToSummary(array $summary, int $state, DocumentResult $result, string $currency): array
    {
        $name = self::STATE_NAMES[$state];
        $summary['states'][$name] = (int) ($summary['states'][$name] ?? 0) + 1;
        if ($state === self::STATE_ERROR) {
            return $summary;
        }
        foreach ($result->bookings as $index => $booking) {
            $detail = $result->details[$index] ?? ['slot' => '', 'case' => '', 'rate' => 0.0, 'net' => 0, 'tax' => 0];
            $euro = $booking->baseAmountCents ?? $booking->amountCents;
            $key = implode('|', [$booking->contraAccount, $booking->taxKey, $detail['case'], AccountSlots::rate($detail['rate'])]);
            $entry = $summary['accounts'][$key] ?? ['account' => $booking->contraAccount, 'taxKey' => $booking->taxKey, 'slot' => $detail['slot'], 'case' => $detail['case'], 'rate' => $detail['rate'], 'debitCents' => 0, 'creditCents' => 0, 'count' => 0];
            // From the view of the contra account: a debit of the customer is a credit of the revenue account
            if ($booking->debitCredit === Booking::DEBIT) {
                $entry['creditCents'] += $euro;
                $summary['debitCents'] += $euro;
            } else {
                $entry['debitCents'] += $euro;
                $summary['creditCents'] += $euro;
            }
            ++$entry['count'];
            $summary['accounts'][$key] = $entry;
            ++$summary['bookings'];
        }
        // Handed over, but without a booking: all positions are 0.00
        $notBooked = array_filter($result->positions, static fn (array $position): bool => !$position['booked']);
        $cents = array_sum(array_map(static fn (array $position): int => abs($position['gross']), $notBooked));
        $amounts = \is_array($summary['notBooked']['amounts'] ?? null) ? $summary['notBooked']['amounts'] : [];
        if ($cents > 0) {
            $amounts[$currency] = (int) ($amounts[$currency] ?? 0) + $cents;
        }
        $summary['notBooked'] = [
            'documents' => (int) ($summary['notBooked']['documents'] ?? 0) + ($result->bookings === [] ? 1 : 0),
            'positions' => (int) ($summary['notBooked']['positions'] ?? 0) + \count($notBooked),
            'amounts' => $amounts,
        ];

        return $summary;
    }

    /**
     * Positions of a document that are not booked because their amount is 0.00 (e.g. free articles).
     *
     * @return list<array{position: int|null, code: string, name: string, quantity: float}>
     */
    private static function zeroPositions(DocumentResult $result): array
    {
        $zero = [];
        foreach ($result->positions as $position) {
            if ($position['gross'] === 0) {
                $zero[] = array_intersect_key($position, ['position' => 0, 'code' => 0, 'name' => 0, 'quantity' => 0]);
            }
        }

        return $zero;
    }

    /**
     * Counts the positions that are not booked and lists the first ones, so that the run shows them.
     *
     * @param array<string, mixed>                                                         $summary
     * @param list<array{position: int|null, code: string, name: string, quantity: float}> $zero
     *
     * @return array<string, mixed>
     */
    private static function addZeroPositions(array $summary, DatevDocument $document, array $zero): array
    {
        foreach ($zero as $position) {
            ++$summary['zeroPositions']['count'];
            if (\count($summary['zeroPositions']['list']) < self::ZERO_LIMIT) {
                $summary['zeroPositions']['list'][] = ['type' => $document->type, 'number' => $document->number] + $position;
            }
        }

        return $summary;
    }

    /**
     * @param resource $stream
     */
    private static function put($stream, string $data): void
    {
        if (@fwrite($stream, $data) !== \strlen($data)) {
            throw new DatevFileException('File of the DATEV export could not be written.');
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @return array<mixed>
     */
    private static function decode(mixed $value): array
    {
        if (!\is_string($value) || $value === '') {
            return [];
        }
        $data = json_decode($value, true);

        return \is_array($data) ? $data : [];
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    private static function dateTime(mixed $value): ?string
    {
        $date = \is_string($value) ? date_create_immutable($value) : false;

        return $date === false ? null : $date->format(DATE_ATOM);
    }
}
