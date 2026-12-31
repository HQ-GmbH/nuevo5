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
 * of export runs are appended to the EXTF file, the PDFs to the ZIP files of the document package (DocumentPackage),
 * the customer accounts into a table of the run (one row per account). At the end the document.xml of each package
 * and the file "Debitoren/Kreditoren" are written from the tables, a block at a time. Memory stays constant: nothing
 * of the whole period is kept in PHP. A run is worked on by one request at a time (MySQL lock) and can be cancelled.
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

    public const STATE_NAMES = [
        self::STATE_OPEN => 'open',
        self::STATE_OK => 'ok',
        self::STATE_WARNING => 'warning',
        self::STATE_ERROR => 'error',
        self::STATE_EXPORTED => 'exported',
    ];

    public const DEFAULT_STEP = 100;

    /**
     * Gaps in the numbers of the documents listed at most.
     */
    public const GAP_LIMIT = 50;

    public const MAX_STEP = 500;

    public const FILE_EXTF = 'extf';

    public const FILE_PDFS = 'pdfs';

    public const FILE_DEBTORS = 'debtors';

    public const RUN_FILES = 's_nuevo5_datev_run_files';

    public const RUN_DEBTORS = 's_nuevo5_datev_run_debtors';

    public const DEBTORS = 's_nuevo5_datev_debtors';

    public const GUIDS = 's_nuevo5_datev_document_guids';

    /**
     * Rows read at a time when the files are written at the end.
     */
    private const BLOCK = 1000;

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
            throw new DatevException('period_open', 'Festschreiben geht nur für abgeschlossene Zeiträume (Ende vor heute), damit danach keine neuen Belege mit Datum darin entstehen.');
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
            $this->connection->insert(self::RUNS, [
                'kind' => $kind,
                'status' => 'open',
                'period_from' => $from->format('Y-m-d'),
                'period_to' => $to->format('Y-m-d'),
                'options' => self::json([
                    'pdfs' => $pdfs && $kind !== self::KIND_PREVIEW,
                    'debtors' => $debtors && $kind !== self::KIND_PREVIEW,
                    'sellerCountry' => strtoupper($taxSettings->sellerCountry),
                    'ossCountries' => $this->loader->ossCountries($taxSettings->sellerCountry),
                ]),
                'settings' => self::json($settings->toArray()),
                'user_id' => $userId,
                'user_name' => mb_substr($userName, 0, 255),
                'created_at' => $now,
                'background' => $background ? 1 : 0,
            ]);
            $runId = (int) $this->connection->lastInsertId();
            $total = (int) $this->connection->executeStatement(
                'INSERT INTO ' . self::ITEMS . " (run_id, position, document_id, doc_number, doc_date, doc_amount, state)
                 SELECT :run, d.id, d.id, d.docID, d.date, d.amount, IF(x.document_id IS NULL, 0, 4)
                 FROM s_order_documents d
                 JOIN s_core_documents t ON t.id = d.type AND t.`key` IN ('invoice', 'credit', 'cancellation')
                 LEFT JOIN " . DatevLock::DOCUMENTS . ' x ON x.document_id = d.id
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
                $this->startFiles($runId, $kind, $from, $to, $settings);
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
     * Processes the next $limit open documents of a run. Returns the number processed in this step.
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

            $ids = array_map('intval', $this->connection->fetchFirstColumn(
                'SELECT document_id FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ? ORDER BY position LIMIT ' . $limit,
                [$runId, self::STATE_OPEN]
            ));
            if ($ids === []) {
                $this->finish($runId);

                return 0;
            }
            $loaded = $this->loader->load($ids);
            $summary = self::decode($run['summary']) + self::emptySummary();
            $extf = $export ? $this->open($runId, 'extf.csv') : null;
            $withDebtors = $export && (bool) ($options['debtors'] ?? false);
            $withPdfs = $export && (bool) ($options['pdfs'] ?? false);
            $stored = \is_array($options['package'] ?? null) ? $options['package'] : [];
            $package = ['number' => max(1, (int) ($stored['number'] ?? 1)), 'count' => (int) ($stored['count'] ?? 0), 'bytes' => (int) ($stored['bytes'] ?? 0)];
            /** @var array<int, ZipArchive> $zips */
            $zips = [];
            $pdfTemp = [];

            try {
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
                    if ($export && $document !== null && !$result->hasErrors()) {
                        $warnings = $result->warnings;
                        $bookings = $result->bookings;
                        if ($withPdfs) {
                            $pdf = $this->addPdf($zips, $package, $runId, $document, $warnings);
                            if ($pdf !== null) {
                                $pdfTemp[] = $pdf['temp'];
                                if ($settings->documentLinks) {
                                    $link = DocumentPackage::link($pdf['guid']);
                                    $bookings = array_map(static fn (Booking $booking): Booking => $booking->withDocumentLink($link), $bookings);
                                }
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
                        $result = new DocumentResult($bookings, $result->details, $result->errors, $warnings);
                    }
                    $state = $result->hasErrors() ? self::STATE_ERROR : ($result->warnings !== [] ? self::STATE_WARNING : self::STATE_OK);
                    $this->connection->update(self::ITEMS, [
                        'state' => $state,
                        'bookings' => self::json(['bookings' => array_map(static fn (Booking $booking): array => $booking->toArray(), $result->bookings), 'details' => $result->details]),
                        'messages' => $result->errors !== [] || $result->warnings !== [] ? self::json(['errors' => $result->errors, 'warnings' => $result->warnings]) : null,
                    ], ['run_id' => $runId, 'position' => $id]);
                    $summary = self::addToSummary($summary, $state, $result);

                    if (!$export || $state === self::STATE_ERROR || $document === null) {
                        continue;
                    }
                    if ($extf !== null) {
                        ExtfWriter::append($extf, $result->bookings, $settings->serviceDate);
                    }
                    if ($debtor !== null) {
                        $row = DebtorFormat::dataRow($debtor);
                        // The latest document of the run wins (same account, newer address)
                        $this->connection->executeStatement(
                            'INSERT INTO ' . self::RUN_DEBTORS . ' (run_id, account, data, hash) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE data = VALUES(data), hash = VALUES(hash)',
                            [$runId, $debtor->account, self::json($debtor->toArray()), sha1($row)]
                        );
                    }
                }
            } finally {
                if ($extf !== null) {
                    fclose($extf);
                }
                foreach ($zips as $zip) {
                    $zip->close();
                }
                foreach ($pdfTemp as $file) {
                    @unlink($file);
                }
            }

            if ($withPdfs) {
                $options['package'] = $package;
                $this->connection->update(self::RUNS, ['options' => self::json($options)], ['id' => $runId]);
            }
            $this->connection->update(self::RUNS, ['processed' => (int) $run['processed'] + \count($ids), 'summary' => self::json($summary)], ['id' => $runId]);
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' WHERE run_id = ? AND state = ?', [$runId, self::STATE_OPEN]) === 0) {
                $this->finish($runId);
            }

            return \count($ids);
        });
    }

    /**
     * Cancels an open run; its files are deleted, nothing is locked.
     */
    public function cancel(int $runId): void
    {
        $this->locked($runId, function () use ($runId): void {
            $run = $this->run($runId);
            if ($run['status'] !== 'open') {
                throw new DatevException('closed', 'Der Lauf ist bereits beendet.');
            }
            $this->connection->update(self::RUNS, ['status' => 'cancelled', 'finished_at' => self::now(), 'files' => null], ['id' => $runId]);
            $this->removeFiles($runId);
        });
    }

    /**
     * Deletes a run with its files. The protocol of a final export (s_nuevo5_datev_exports) and the lock stay.
     */
    public function delete(int $runId): void
    {
        $this->locked($runId, function () use ($runId): void {
            $this->run($runId);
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
                $this->delete($id);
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
     * Documents of a run with their bookings and messages, by date (a page).
     *
     * @param list<int> $states
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function items(int $runId, array $states, int $page, int $limit): array
    {
        $this->run($runId);
        $where = 'i.run_id = :run' . ($states !== [] ? ' AND i.state IN (' . implode(',', array_map('intval', $states)) . ')' : '');
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::ITEMS . ' i WHERE ' . $where, ['run' => $runId]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT i.document_id, i.state, i.bookings, i.messages, i.doc_number, i.doc_date, t.`key` AS type_key, d.orderID, o.ordernumber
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
                'orderId' => $row['orderID'] !== null ? (int) $row['orderID'] : null,
                'orderNumber' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
                'state' => self::STATE_NAMES[(int) $row['state']] ?? 'open',
                'bookings' => \is_array($bookings['bookings'] ?? null) ? $bookings['bookings'] : [],
                'details' => \is_array($bookings['details'] ?? null) ? $bookings['details'] : [],
                'errors' => \is_array($messages['errors'] ?? null) ? $messages['errors'] : [],
                'warnings' => \is_array($messages['warnings'] ?? null) ? $messages['warnings'] : [],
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
     * Finishes a run whose documents are all processed: files, and for a final export the lock.
     */
    private function finish(int $runId): void
    {
        $run = $this->run($runId);
        $summary = self::decode($run['summary']) + self::emptySummary();
        $summary['gaps'] = $this->gaps($runId);
        $this->connection->update(self::RUNS, ['summary' => self::json($summary)], ['id' => $runId]);
        $files = [];
        if ($run['kind'] !== self::KIND_PREVIEW) {
            $files = $this->closeFiles($runId, $run);
        }
        if ($run['kind'] !== self::KIND_FINAL) {
            $this->connection->update(self::RUNS, ['status' => 'done', 'finished_at' => self::now(), 'files' => self::json($files)], ['id' => $runId]);

            return;
        }

        $errors = (int) ($summary['states']['error'] ?? 0);
        if ($errors > 0) {
            $this->fail($runId, sprintf('%d Belege mit Fehlern. Nichts wurde festgeschrieben; bitte die Fehler beheben und den Export neu starten.', $errors));

            return;
        }
        $changed = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::ITEMS . ' i LEFT JOIN s_order_documents d ON d.id = i.document_id
             WHERE i.run_id = ? AND i.state IN (?, ?)
               AND (d.id IS NULL OR NOT (d.docID <=> i.doc_number) OR NOT (d.date <=> i.doc_date) OR NOT (d.amount <=> i.doc_amount))',
            [$runId, self::STATE_OK, self::STATE_WARNING]
        );
        if ($changed > 0) {
            $this->fail($runId, sprintf('%d Belege wurden während des Laufs geändert oder gelöscht. Nichts wurde festgeschrieben; bitte den Export neu starten.', $changed));

            return;
        }

        $extf = $files[self::FILE_EXTF] ?? ['name' => '', 'sha256' => ''];
        $userName = (string) $run['user_name'];
        $this->connection->beginTransaction();
        try {
            $this->connection->insert(DatevLock::EXPORTS, [
                'run_id' => $runId,
                'period_from' => (string) $run['period_from'],
                'period_to' => (string) $run['period_to'],
                'created_at' => self::now(),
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
                [$exportId, self::now(), $runId, self::STATE_OK, self::STATE_WARNING]
            );
            $this->documentLog?->write(
                DocumentLog::EXPORTED,
                array_map(intval(...), $this->connection->fetchFirstColumn('SELECT document_id FROM ' . DatevLock::DOCUMENTS . ' WHERE export_id = ?', [$exportId])),
                'DATEV ' . $exportId,
                $userName
            );
            // Customer accounts as delivered: later exports only contain new or changed ones
            $this->connection->executeStatement(
                'INSERT INTO ' . self::DEBTORS . ' (account, hash, export_id, exported_at)
                 SELECT account, hash, ?, ? FROM ' . self::RUN_DEBTORS . ' WHERE run_id = ?
                 ON DUPLICATE KEY UPDATE hash = VALUES(hash), export_id = VALUES(export_id), exported_at = VALUES(exported_at)',
                [$exportId, self::now(), $runId]
            );
            $this->connection->update(self::RUNS, ['status' => 'done', 'finished_at' => self::now(), 'files' => self::json($files), 'export_id' => $exportId], ['id' => $runId]);
            $this->store->log('finalize', $userName, $exportId, sprintf('Zeitraum %s bis %s, Datei %s, SHA-256 %s', $run['period_from'], $run['period_to'], $extf['name'], $extf['sha256']));
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->logger->error('DATEV export: final export could not be locked.', ['run' => $runId, 'exception' => $exception]);
            $this->fail($runId, 'Festschreiben fehlgeschlagen (z. B. Belege gleichzeitig von einem anderen Export festgeschrieben). Nichts wurde festgeschrieben.');
        }
    }

    /**
     * Gaps in the numbers of the documents of a run, per document type (only numbers without letters; numbers of
     * documents outside the period cannot be seen). At most GAP_LIMIT gaps.
     *
     * @return list<array{type: string, from: int, to: int}>
     */
    private function gaps(int $runId): array
    {
        $result = $this->connection->executeQuery(
            'SELECT t.`key` AS type_key, CAST(i.doc_number AS UNSIGNED) AS number
             FROM ' . self::ITEMS . " i
             JOIN s_order_documents d ON d.id = i.document_id
             JOIN s_core_documents t ON t.id = d.type
             WHERE i.run_id = ? AND i.doc_number REGEXP '^[0-9]{1,18}$'
             ORDER BY t.`key`, number",
            [$runId]
        );
        $gaps = [];
        $type = '';
        $previous = null;
        foreach ($result->iterateAssociative() as $row) {
            $number = (int) $row['number'];
            if ((string) $row['type_key'] !== $type || $previous === null) {
                $type = (string) $row['type_key'];
                $previous = $number;
                continue;
            }
            if ($number > $previous + 1) {
                $gaps[] = ['type' => $type, 'from' => $previous + 1, 'to' => $number - 1];
                if (\count($gaps) >= self::GAP_LIMIT) {
                    break;
                }
            }
            $previous = $number;
        }
        $result->free();

        return $gaps;
    }

    private function fail(int $runId, string $message): void
    {
        $this->connection->update(self::RUNS, ['status' => 'failed', 'finished_at' => self::now(), 'message' => $message], ['id' => $runId]);
    }

    private function startFiles(int $runId, string $kind, DateTimeImmutable $from, DateTimeImmutable $to, DatevSettings $settings): void
    {
        $directory = $this->directory . '/' . $runId;
        if (!is_dir($directory) && !mkdir($directory, 0o770, true) && !is_dir($directory)) {
            throw new RuntimeException('Directory of the DATEV export could not be created.');
        }
        [$month, $day] = $settings->fiscalYearStartParts();
        $header = new ExtfHeader(
            consultantNumber: $settings->consultantNumber,
            clientNumber: $settings->clientNumber,
            fiscalYearStart: ExtfFormat::fiscalYearStartFor($from, $month, $day),
            accountLength: $settings->accountLength,
            from: $from,
            to: $to,
            label: ($kind === self::KIND_TRIAL ? 'Probe ' : '') . $settings->batchLabel,
            chart: $settings->chart,
            dictationCode: $settings->dictationCode,
        );
        $stream = $this->open($runId, 'extf.csv', 'wb');
        try {
            ExtfWriter::start($stream, $header);
        } finally {
            fclose($stream);
        }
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
        if (is_file($directory . '/extf.csv')) {
            $files[self::FILE_EXTF] = self::describeFile($directory, 'extf.csv', 'EXTF_Buchungsstapel_' . $suffix . '.csv', 'text/csv');
        }
        if ((bool) ($options['pdfs'] ?? false)) {
            $packages = array_map('intval', $this->connection->fetchFirstColumn('SELECT DISTINCT package FROM ' . self::RUN_FILES . ' WHERE run_id = ? ORDER BY package', [$runId]));
            foreach ($packages as $number) {
                $this->closePackage($runId, $number);
                $key = $number === 1 ? self::FILE_PDFS : self::FILE_PDFS . '_' . $number;
                $name = 'Belege_' . $suffix . (\count($packages) > 1 ? '_Teil' . $number : '') . '.zip';
                $files[$key] = self::describeFile($directory, self::packageFile($number), $name, 'application/zip');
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
        $zip = $this->zip($runId, $number);
        $zip->addFile($xmlPath, DocumentPackage::FILE);
        $zip->close();
        @unlink($xmlPath);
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
     * Copies the PDF of a document into a temporary file and adds it to the ZIP file of the current package (written
     * when the ZIP file is closed at the end of the step); a new package when the current one is full. The document
     * gets its GUID. Returns the temporary file and the GUID, or null with a warning.
     *
     * @param array<int, ZipArchive>                     $zips
     * @param array{number: int, count: int, bytes: int} $package
     * @param list<string>                               $warnings
     *
     * @return array{temp: string, guid: string}|null
     */
    private function addPdf(array &$zips, array &$package, int $runId, DatevDocument $document, array &$warnings): ?array
    {
        $hash = (string) $this->connection->fetchOne('SELECT hash FROM s_order_documents WHERE id = ?', [$document->id]);
        $path = sprintf('documents/%s.pdf', basename($hash));
        $temp = $this->directory . '/' . $runId . '/pdf-' . $document->id . '.tmp';
        try {
            if ($hash === '' || !$this->privateFiles->fileExists($path)) {
                $warnings[] = 'PDF des Belegs nicht gefunden; der Beleg steht ohne Bild im Export.';

                return null;
            }
            $source = $this->privateFiles->readStream($path);
            $target = fopen($temp, 'wb');
            if ($target === false) {
                throw new RuntimeException('Temporary file could not be opened.');
            }
            stream_copy_to_stream($source, $target);
            fclose($target);
            fclose($source);
        } catch (Throwable $exception) {
            $this->logger->warning('DATEV export: PDF of a document could not be read.', ['document' => $document->id, 'exception' => $exception]);
            @unlink($temp);
            $warnings[] = 'PDF des Belegs nicht lesbar; der Beleg steht ohne Bild im Export.';

            return null;
        }
        $size = (int) filesize($temp);
        if ($size > DocumentPackage::MAX_FILE_BYTES) {
            @unlink($temp);
            $warnings[] = 'PDF größer als 20 MB (Grenze von DATEV); der Beleg steht ohne Bild im Export.';

            return null;
        }
        if (!DocumentPackage::fits($package['count'], $package['bytes'], $size)) {
            $package = ['number' => $package['number'] + 1, 'count' => 0, 'bytes' => 0];
        }
        $guid = $this->guidFor($document->id);
        $file = DocumentPackage::fileName($document->type, $document->number, $document->id);
        $zips[$package['number']] ??= $this->zip($runId, $package['number']);
        $zips[$package['number']]->addFile($temp, $file);
        $this->connection->executeStatement(
            'INSERT INTO ' . self::RUN_FILES . ' (run_id, document_id, package, file_name, guid) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE package = VALUES(package), file_name = VALUES(file_name), guid = VALUES(guid)',
            [$runId, $document->id, $package['number'], $file, $guid]
        );
        ++$package['count'];
        $package['bytes'] += $size;

        return ['temp' => $temp, 'guid' => $guid];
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

    private function zip(int $runId, int $number): ZipArchive
    {
        $zip = new ZipArchive();
        if ($zip->open($this->directory . '/' . $runId . '/' . self::packageFile($number), ZipArchive::CREATE) !== true) {
            throw new RuntimeException('ZIP file of the DATEV export could not be opened.');
        }

        return $zip;
    }

    /**
     * @return resource
     */
    private function open(int $runId, string $name, string $mode = 'ab')
    {
        $stream = fopen($this->directory . '/' . $runId . '/' . $name, $mode);
        if ($stream === false) {
            throw new RuntimeException('File of the DATEV export could not be opened.');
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
                unlink($directory . '/' . $entry);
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

        return ['name' => $name, 'file' => $file, 'type' => $type, 'size' => (int) filesize($path), 'sha256' => (string) hash_file('sha256', $path)];
    }

    /**
     * @return array{states: array<string, int>, accounts: array<string, mixed>, bookings: int, debitCents: int, creditCents: int, gaps: list<array{type: string, from: int, to: int}>, debtors: array{written: int, unchanged: int}}
     */
    private static function emptySummary(): array
    {
        return ['states' => ['ok' => 0, 'warning' => 0, 'error' => 0], 'accounts' => [], 'bookings' => 0, 'debitCents' => 0, 'creditCents' => 0, 'gaps' => [], 'debtors' => ['written' => 0, 'unchanged' => 0]];
    }

    /**
     * Totals per contra account, tax key, case and rate (in euro cents; foreign currency with the base amount).
     *
     * @param array<string, mixed> $summary
     *
     * @return array<string, mixed>
     */
    private static function addToSummary(array $summary, int $state, DocumentResult $result): array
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

        return $summary;
    }

    /**
     * @param resource $stream
     */
    private static function put($stream, string $data): void
    {
        if (fwrite($stream, $data) !== \strlen($data)) {
            throw new RuntimeException('File of the DATEV export could not be written.');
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
