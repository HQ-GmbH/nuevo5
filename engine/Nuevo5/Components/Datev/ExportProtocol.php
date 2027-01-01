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
use Shopware\Components\Pdf\HtmlToPdfRenderer;

/**
 * Protocol of a final export for the operator and the accounting: a PDF and the CSV with all documents
 * ({@see ExportDocumentList}). Part A of the PDF comes only from what was stored with the export and says the same
 * whenever it is made; part B is what happened since and carries the date of the request. The PDF has no names of
 * customers.
 */
final class ExportProtocol
{
    /**
     * Documents listed in the PDF at most; above that it refers to the CSV
     */
    public const LISTED = 500;

    public const LANGUAGES = ['de', 'en'];

    private const TEXTS = [
        'de' => [
            'title' => 'Übergabeprotokoll DATEV-Export Nr. %s',
            'purpose' => 'nuevo5 ist das Vorsystem der Buchhaltung. Dieses Protokoll zeigt, was der Shop übergeben hat. Import, Prüfung und Festschreibung der Buchungen geschehen im Buchhaltungsprogramm.',
            'partA' => 'A. Stand der Übergabe', 'partB' => 'B. Verlauf seither (abgerufen am %s)',
            'oldExport' => 'Dieser Export ist älter als der Nachweis. Gezeigt wird, was der Shop noch weiß; Belegart und Bestellung nach heutigem Stand. Es fehlen: %s.',
            'missing.documents' => 'die Liste der Belege', 'missing.files' => 'die Dateien', 'missing.checksums' => 'die Prüfsummen je Beleg', 'missing.comparison' => 'der Abgleich mit dem Shop', 'missing.downloads' => 'Downloads vor der Umstellung',
            'logged' => 'Im Protokoll der Belege stehen %s Belege mit diesem Export.',
            'shop' => 'Shop', 'period' => 'Zeitraum', 'created' => 'Exportiert', 'by' => '%s von %s', 'client' => 'Berater / Mandant / Kontenrahmen', 'content' => 'Inhalt',
            'content.pdfs' => 'mit Beleg-PDFs und E-Rechnungen', 'content.noPdfs' => 'ohne Beleg-PDFs und E-Rechnungen', 'content.debtors' => 'mit Debitoren', 'content.noDebtors' => 'ohne Debitoren',
            'documents' => 'Belege', 'bookings' => 'Buchungen', 'sums' => 'Soll / Haben / Saldo (EUR)',
            'files' => 'Übergebene Dateien', 'file' => 'Datei', 'size' => 'Größe (Byte)', 'sha256' => 'SHA-256',
            'comparison' => 'Abgleich mit dem Shop', 'comparison.help' => 'Im Shop vorhanden = dieser Export + früher übergeben + nicht übergeben. Anzahl und Summe der Belegbeträge ohne Vorzeichen.',
            'type' => 'Belegart', 'inShop' => 'Im Shop', 'thisExport' => 'Dieser Export', 'earlier' => 'Früher übergeben', 'rest' => 'Nicht übergeben', 'check' => 'Stimmt', 'yes' => 'ja', 'no' => 'nein',
            'balance' => 'Belege %s: Rechnungen minus Gutschriften und Stornorechnungen %s, gebucht %s EUR.',
            'balance.differing' => ' Bei %s Belegen weicht die Buchung vom Belegbetrag ab, z. B. weil der Beleg den Nettobetrag trägt.',
            'numbers' => 'Belegnummern', 'numbers.help' => 'Geprüft von der letzten Nummer vor dem Zeitraum bis zur höchsten im Zeitraum.', 'range' => 'Nummernkreis', 'from' => 'Von', 'to' => 'Bis', 'gaps' => 'Fehlende Nummern', 'none' => 'keine',
            'uncheckable' => 'nicht prüfbar', 'unreadable' => '%s nicht prüfbar (mit Buchstaben)', 'more' => 'und weitere, zusammen %s',
            'messages' => 'Hinweise und fehlende Dateien', 'messages.count' => 'Belege mit Hinweisen: %s.', 'messages.notBooked' => 'Nicht gebuchte Positionen (z. B. Betrag 0,00): %s. Belege ganz ohne Buchung: %s. Sie sind übergeben und stehen in der Datei mit allen Positionen.', 'messages.notBookedSum' => 'Summe der nicht gebuchten Beträge ohne Vorzeichen: %s.', 'messages.pdf' => 'Ohne PDF übergeben: %s.', 'messages.xml' => 'Ohne E-Rechnung übergeben: %s.',
            'left' => 'Nicht übergebene Belege', 'reason' => 'Grund', 'left.type' => 'Belegart nicht im DATEV-Export', 'left.late' => 'erst während des Exports hinzugekommen',
            'list' => 'Übergebene Belege', 'number' => 'Nummer', 'date' => 'Erstellt am', 'amount' => 'Betrag', 'reference' => 'Bezug', 'listFile' => 'Alle Belege stehen in der Datei %s (%s Byte, SHA-256 %s).', 'listCut' => 'Hier stehen die ersten %s.',
            'noFile' => 'ohne Datei', 'repeated' => 'zuvor in Export %s', 'evidence' => 'Prüfsumme des gespeicherten Nachweises (SHA-256): %s', 'evidence.broken' => 'Achtung: Der gespeicherte Nachweis passt nicht zu seiner Prüfsumme. Er wurde verändert.',
            'reversed' => 'Dieser Export wurde am %s von %s aufgehoben. Grund: %s', 'notReversed' => 'Der Export ist nicht aufgehoben.',
            'previous' => 'Dieselben Belege standen schon in Export %s (%s Belege, %s).', 'later' => '%2$s Belege wurden erneut übergeben in Export %1$s (%3$s).', 'valid' => 'gültig', 'isReversed' => 'aufgehoben',
            'uncertain' => 'Nicht feststellbar ist, ob dieselben Belege auch in Export %s (%s) standen: Die Liste der Belege ist nicht mehr vollständig.',
            'confirmations' => 'Import in der Buchhaltung bestätigt', 'noConfirmation' => 'Es ist keine Importbestätigung eingetragen.', 'confirmedBy' => 'Bestätigt', 'reported' => 'Gemeldet', 'difference' => 'Abweichung', 'note' => 'Bemerkung',
            'kind.documents' => 'Belege', 'kind.bookings' => 'Buchungen', 'kind.balance' => 'Saldo', 'kind.debit' => 'Soll', 'kind.credit' => 'Haben',
            'history' => 'Protokoll', 'time' => 'Zeit', 'user' => 'Benutzer', 'action' => 'Vorgang', 'details' => 'Einzelheiten', 'history.help' => '„Heruntergeladen“ heißt: Der Download wurde begonnen. Ob die Datei angekommen ist, weiß der Shop nicht.',
            'history.cut' => 'Hier fehlen %s ältere Downloads. Sie stehen im Shop im Protokoll der Seite „DATEV-Export“.',
            'action.finalize' => 'Endgültig exportiert', 'action.unlock' => 'Aufgehoben', 'action.download' => 'Heruntergeladen', 'action.confirmation' => 'Import bestätigt',
        ],
        'en' => [
            'title' => 'Handover protocol, DATEV export no. %s',
            'purpose' => 'nuevo5 is the system before the accounting. This protocol shows what the shop handed over. Importing, checking and finalising the bookings happen in the accounting software.',
            'partA' => 'A. State of the handover', 'partB' => 'B. What happened since (requested on %s)',
            'oldExport' => 'This export is older than the proof. Shown is what the shop still knows; document type and order as of today. Missing: %s.',
            'missing.documents' => 'the list of documents', 'missing.files' => 'the files', 'missing.checksums' => 'the checksums per document', 'missing.comparison' => 'the comparison with the shop', 'missing.downloads' => 'downloads before the change',
            'logged' => 'The log of the documents names %s documents with this export.',
            'shop' => 'Shop', 'period' => 'Period', 'created' => 'Exported', 'by' => '%s by %s', 'client' => 'Consultant / client / chart of accounts', 'content' => 'Content',
            'content.pdfs' => 'with document PDFs and e-invoices', 'content.noPdfs' => 'without document PDFs and e-invoices', 'content.debtors' => 'with debtors', 'content.noDebtors' => 'without debtors',
            'documents' => 'Documents', 'bookings' => 'Bookings', 'sums' => 'Debit / credit / balance (EUR)',
            'files' => 'Files handed over', 'file' => 'File', 'size' => 'Size (bytes)', 'sha256' => 'SHA-256',
            'comparison' => 'Comparison with the shop', 'comparison.help' => 'In the shop = this export + handed over earlier + not handed over. Number and sum of the document amounts without sign.',
            'type' => 'Document type', 'inShop' => 'In the shop', 'thisExport' => 'This export', 'earlier' => 'Earlier', 'rest' => 'Not handed over', 'check' => 'Matches', 'yes' => 'yes', 'no' => 'no',
            'balance' => 'Documents in %s: invoices minus credit notes and cancellation invoices %s, booked %s EUR.',
            'balance.differing' => ' For %s documents the booking differs from the amount of the document, e.g. because the document shows the net amount.',
            'numbers' => 'Document numbers', 'numbers.help' => 'Checked from the last number before the period to the highest one in it.', 'range' => 'Number range', 'from' => 'From', 'to' => 'To', 'gaps' => 'Missing numbers', 'none' => 'none',
            'uncheckable' => 'cannot be checked', 'unreadable' => '%s cannot be checked (with letters)', 'more' => 'and more, %s in total',
            'messages' => 'Hints and missing files', 'messages.count' => 'Documents with hints: %s.', 'messages.notBooked' => 'Positions not booked (e.g. amount 0.00): %s. Documents without any booking: %s. They are handed over and are in the file with all positions.', 'messages.notBookedSum' => 'Sum of the amounts not booked, without sign: %s.', 'messages.pdf' => 'Handed over without PDF: %s.', 'messages.xml' => 'Handed over without e-invoice: %s.',
            'left' => 'Documents not handed over', 'reason' => 'Reason', 'left.type' => 'document type not in the DATEV export', 'left.late' => 'added while the export was running',
            'list' => 'Documents handed over', 'number' => 'Number', 'date' => 'Created on', 'amount' => 'Amount', 'reference' => 'Refers to', 'listFile' => 'All documents are in the file %s (%s bytes, SHA-256 %s).', 'listCut' => 'These are the first %s.',
            'noFile' => 'without file', 'repeated' => 'before in export %s', 'evidence' => 'Checksum of the stored proof (SHA-256): %s', 'evidence.broken' => 'Attention: the stored proof does not match its checksum. It was changed.',
            'reversed' => 'This export was reversed on %s by %s. Reason: %s', 'notReversed' => 'The export is not reversed.',
            'previous' => 'The same documents were already in export %s (%s documents, %s).', 'later' => '%2$s documents were handed over again in export %1$s (%3$s).', 'valid' => 'valid', 'isReversed' => 'reversed',
            'uncertain' => 'It cannot be said whether the same documents were also in export %s (%s): the list of documents is no longer complete.',
            'confirmations' => 'Import confirmed by the accounting', 'noConfirmation' => 'No confirmation of the import has been entered.', 'confirmedBy' => 'Confirmed', 'reported' => 'Reported', 'difference' => 'Difference', 'note' => 'Note',
            'kind.documents' => 'documents', 'kind.bookings' => 'bookings', 'kind.balance' => 'balance', 'kind.debit' => 'debit', 'kind.credit' => 'credit',
            'history' => 'Log', 'time' => 'Time', 'user' => 'User', 'action' => 'Action', 'details' => 'Details', 'history.help' => '"Downloaded" means that the download was started. The shop does not know whether the file arrived.',
            'history.cut' => '%s older downloads are left out here. They are in the log on the page "DATEV export" in the shop.',
            'action.finalize' => 'Exported finally', 'action.unlock' => 'Reversed', 'action.download' => 'Downloaded', 'action.confirmation' => 'Import confirmed',
        ],
    ];

    private const TYPES_EN = ['invoice' => 'Invoice', 'credit' => 'Credit note', 'cancellation' => 'Cancellation invoice'];

    private const STYLES = 'body { font-family: "dejavu sans condensed", sans-serif; font-size: 8.5pt; color: #000; }
        h1 { font-size: 14pt; margin: 0 0 2mm 0; }
        h2 { font-size: 12pt; margin: 6mm 0 2mm 0; }
        h3 { font-size: 9.5pt; margin: 4mm 0 1mm 0; }
        p { margin: 0 0 1.5mm 0; }
        table { width: 100%; border-collapse: collapse; margin: 0 0 2mm 0; }
        th, td { text-align: left; vertical-align: top; padding: 0.8mm 1mm; border-bottom: 0.2mm solid #999; }
        .number { text-align: right; }
        .hash { font-size: 6pt; }
        .notice { border: 0.3mm solid #000; padding: 2mm; }';

    public function __construct(
        private readonly ExportDetails $details,
        private readonly ExportDocumentList $list,
        private readonly HtmlToPdfRenderer $renderer,
    ) {
    }

    /**
     * @throws DatevException not_found
     *
     * @return array{name: string, content: string}
     */
    public function pdf(int $exportId, string $language): array
    {
        return [
            'name' => ($language === 'en' ? 'Handover_' : 'Uebergabe_') . $exportId . '_' . ($language === 'en' ? 'protocol' : 'Protokoll') . '.pdf',
            'content' => $this->renderer->render($this->html($exportId, $language), ['format' => 'A4', 'orientation' => 'P', 'margin_top' => 15, 'margin_right' => 15, 'margin_bottom' => 15, 'margin_left' => 15]),
        ];
    }

    /**
     * Writes the CSV with all documents into a temporary file; the caller deletes it.
     *
     * @throws DatevException not_found if the run with the documents was deleted
     *
     * @return array{name: string, path: string}
     */
    public function csv(int $exportId): array
    {
        $details = $this->details->of($exportId);
        if (\in_array('documents', $details['missing'], true)) {
            throw new DatevException('not_found', 'Die Liste der Belege dieses Exports ist nicht mehr vorhanden.');
        }

        return ['name' => ExportEvidence::listName($exportId), 'path' => $this->list->csv((int) $details['export']['runId'], $exportId)];
    }

    public function html(int $exportId, string $language): string
    {
        $details = $this->details->of($exportId);
        $language = \in_array($language, self::LANGUAGES, true) ? $language : 'de';
        $t = self::TEXTS[$language];
        $title = sprintf($t['title'], $exportId);

        return '<!DOCTYPE html><html lang="' . ($language === 'en' ? 'en-GB' : 'de-DE') . '"><head><meta charset="UTF-8"><title>' . self::escape($title) . '</title><style>' . self::STYLES . '</style></head><body>'
            . '<h1>' . self::escape($title) . '</h1><p>' . self::escape($t['purpose']) . '</p>'
            . '<h2>' . self::escape($t['partA']) . '</h2>' . $this->handover($details, $t, $language)
            . '<h2>' . self::escape(sprintf($t['partB'], self::time((new DateTimeImmutable())->format('Y-m-d H:i:s'), $language))) . '</h2>' . $this->history($details, $t, $language)
            . '</body></html>';
    }

    /**
     * Part A: only from what was stored with the export.
     *
     * @param array<string, mixed>  $details
     * @param array<string, string> $t
     */
    private function handover(array $details, array $t, string $language): string
    {
        $export = $details['export'];
        $evidence = $details['evidence'];
        $html = '';
        if ($evidence === null) {
            $html .= '<p class="notice">' . self::escape(sprintf($t['oldExport'], implode(', ', array_map(static fn (string $part): string => $t['missing.' . $part], $details['missing']))));
            if ($details['loggedDocuments'] !== null) {
                $html .= ' ' . self::escape(sprintf($t['logged'], $details['loggedDocuments']));
            }
            $html .= '</p>';
        } elseif ($details['evidenceIntact'] !== true) {
            $html .= '<p class="notice"><strong>' . self::escape($t['evidence.broken']) . '</strong></p>';
        }

        $totals = $details['totals'];
        $facts = [
            [$t['period'], self::date((string) $export['from'], $language) . ' – ' . self::date((string) $export['to'], $language)],
            [$t['created'], sprintf($t['by'], self::time((string) ($evidence['export']['finishedAt'] ?? $export['createdAt']), $language), LogMessage::user((string) $export['userName'], $language))],
        ];
        if ($evidence !== null) {
            $settings = $evidence['settings'];
            array_unshift($facts, [$t['shop'], (string) $evidence['export']['shop']]);
            $facts[] = [$t['client'], $settings['consultantNumber'] . ' / ' . $settings['clientNumber'] . ' / ' . $settings['chart']];
            $facts[] = [$t['content'], $t[$settings['pdfs'] ? 'content.pdfs' : 'content.noPdfs'] . ', ' . $t[$settings['debtors'] ? 'content.debtors' : 'content.noDebtors']];
        }
        $facts[] = [$t['documents'], (string) $export['documents']];
        $facts[] = [$t['bookings'], (string) $export['bookings']];
        if ($totals['debitCents'] !== null && $totals['creditCents'] !== null) {
            $facts[] = [$t['sums'], implode(' / ', array_map(static fn (int $cents): string => self::money($cents, $language), [$totals['debitCents'], $totals['creditCents'], $totals['debitCents'] - $totals['creditCents']]))];
        }
        $html .= '<table><tbody>';
        foreach ($facts as [$label, $value]) {
            $html .= '<tr><th scope="row" style="width: 35%">' . self::escape($label) . '</th><td>' . self::escape($value) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        $files = $evidence['files'] ?? $details['files'];
        if ($files === [] && $export['fileName'] !== '') {
            $files = [['name' => $export['fileName'], 'size' => null, 'sha256' => $export['sha256']]];
        }
        $html .= '<h3>' . self::escape($t['files']) . '</h3>' . self::table(
            [$t['file'], $t['size'], $t['sha256']],
            array_map(static fn (array $file): array => [self::escape((string) $file['name']), $file['size'] !== null ? (string) $file['size'] : '', self::hash((string) $file['sha256'])], $files),
            [1]
        );

        if ($evidence !== null) {
            $html .= $this->comparison($evidence, $t, $language) . $this->numbers($evidence, $t, $language);
            $html .= '<h3>' . self::escape($t['messages']) . '</h3><p>' . self::escape(sprintf($t['messages.count'], $evidence['withMessages']));
            if (($evidence['notBooked']['positions'] ?? 0) > 0) {
                $html .= ' ' . self::escape(sprintf($t['messages.notBooked'], $evidence['notBooked']['positions'], $evidence['notBooked']['documents']));
                $amounts = $evidence['notBooked']['amounts'] ?? [];
                if ($amounts !== []) {
                    $html .= ' ' . self::escape(sprintf($t['messages.notBookedSum'], implode(', ', array_map(static fn (array $amount): string => self::money((int) $amount['cents'], $language) . ' ' . $amount['currency'], $amounts))));
                }
            }
            if ($evidence['missingPdfs'] !== null) {
                $html .= ' ' . self::escape(sprintf($t['messages.pdf'], $evidence['missingPdfs']) . ' ' . sprintf($t['messages.xml'], $evidence['missingEInvoices']));
            }
            $html .= '</p>';
        } elseif ($details['withMessages'] !== null) {
            $html .= '<h3>' . self::escape($t['messages']) . '</h3><p>' . self::escape(sprintf($t['messages.count'], $details['withMessages'])) . '</p>';
        }
        if (!\in_array('documents', $details['missing'], true)) {
            $html .= $this->documents($details, $t, $language);
        }

        return $html . ($evidence !== null ? '<p>' . self::escape(sprintf($t['evidence'], $details['evidenceSha256'])) . '</p>' : '');
    }

    /**
     * @param array<string, mixed>  $evidence
     * @param array<string, string> $t
     */
    private function comparison(array $evidence, array $t, string $language): string
    {
        $part = static fn (array $value): string => $value['count'] . '<br>' . self::money((int) $value['cents'], $language);
        $html = '<h3>' . self::escape($t['comparison']) . '</h3><p>' . self::escape($t['comparison.help']) . '</p>' . self::table(
            [$t['type'], $t['inShop'], $t['thisExport'], $t['earlier'], $t['rest'], $t['check']],
            array_map(static fn (array $row): array => [
                self::escape(self::typeName($row['type'], (string) $row['name'], $language) . ($row['currency'] !== '' ? ', ' . $row['currency'] : '')),
                $part($row['shop']), $part($row['exported']), $part($row['earlier']), $part($row['rest']), self::escape($t[$row['balanced'] ? 'yes' : 'no']),
            ], $evidence['comparison']),
            [1, 2, 3, 4]
        );
        foreach ($evidence['balances'] as $balance) {
            $html .= '<p>' . self::escape(sprintf($t['balance'], $balance['currency'], self::money((int) $balance['documentCents'], $language), self::money((int) $balance['bookedCents'], $language))
                . ($balance['differing'] > 0 && $balance['currency'] === 'EUR' ? sprintf($t['balance.differing'], $balance['differing']) : '')) . '</p>';
        }

        return $html;
    }

    /**
     * @param array<string, mixed>  $evidence
     * @param array<string, string> $t
     */
    private function numbers(array $evidence, array $t, string $language): string
    {
        $rows = [];
        foreach ($evidence['numberRanges'] as $range) {
            $gaps = [];
            $named = 0;
            foreach ($range['gaps'] as $gap) {
                $gaps[] = $gap['from'] === $gap['to'] ? (string) $gap['from'] : $gap['from'] . '–' . $gap['to'];
                $named += $gap['to'] - $gap['from'] + 1;
            }
            $text = $range['first'] === null ? '' : ($gaps === [] ? $t['none'] : implode(', ', $gaps));
            if ($range['missing'] > $named) {
                $text .= ' ' . sprintf($t['more'], $range['missing']);
            }
            if (!$range['checkable']) {
                $text = $t['uncheckable'];
            } elseif ($range['unreadable'] > 0) {
                $text = trim($text . '; ' . sprintf($t['unreadable'], $range['unreadable']), '; ');
            }
            $rows[] = [
                self::escape(implode(', ', array_map(static fn (string $type): string => self::typeName($type, $type, $language), $range['types'])) . ' (' . $range['range'] . ')'),
                (string) ($range['previous'] ?? $range['first'] ?? ''), (string) ($range['last'] ?? ''), self::escape($text),
            ];
        }

        return '<h3>' . self::escape($t['numbers']) . '</h3><p>' . self::escape($t['numbers.help']) . '</p>' . self::table([$t['range'], $t['from'], $t['to'], $t['gaps']], $rows, [1, 2]);
    }

    /**
     * @param array<string, mixed>  $details
     * @param array<string, string> $t
     */
    private function documents(array $details, array $t, string $language): string
    {
        $evidence = $details['evidence'];
        $exported = [];
        $left = [];
        $cut = false;
        foreach ($this->list->documents((int) $details['export']['runId'], (int) $details['export']['id']) as $document) {
            $base = [self::escape(self::typeName($document['type'], $document['typeName'], $language)), self::escape($document['number']), self::date($document['date'], $language), self::money($document['cents'], $language) . ' ' . self::escape($document['currency'])];
            if ($document['left'] !== null) {
                if (\count($left) < self::LISTED) {
                    $left[] = [...$base, self::escape($t['left.' . $document['left']] ?? $document['left'])];
                }
                continue;
            }
            if (\count($exported) >= self::LISTED) {
                $cut = true;
                continue;
            }
            $notes = array_map(static fn (string $text, ?array $code): string => self::escape(LogMessage::text($code, $text, $language)), $document['messages'], $document['messageCodes']);
            if ($document['previousExports'] !== []) {
                $notes[] = self::escape(sprintf($t['repeated'], implode(', ', $document['previousExports'])));
            }
            $hashes = [];
            foreach ([$document['pdf'], $document['xml']] as $file) {
                if ($file !== null) {
                    $hashes[] = self::hash($file['sha256']);
                }
            }
            $exported[] = [
                $base[0], $base[1] . ($document['reference'] !== '' ? '<br>' . self::escape($t['reference'] . ' ' . $document['reference']) : ''), $base[2], $base[3],
                implode('<br>', [...($hashes !== [] ? $hashes : [self::escape($t['noFile'])]), ...$notes]),
            ];
        }
        $html = '';
        if ($left !== []) {
            $html .= '<h3>' . self::escape($t['left']) . '</h3>' . self::table([$t['type'], $t['number'], $t['date'], $t['amount'], $t['reason']], $left, [3]);
        }
        $html .= '<h3>' . self::escape($t['list']) . '</h3>';
        if ($evidence !== null) {
            $html .= '<p>' . self::escape(sprintf($t['listFile'], $evidence['list']['name'], $evidence['list']['size'], $evidence['list']['sha256']) . ($cut ? ' ' . sprintf($t['listCut'], self::LISTED) : '')) . '</p>';
        } elseif ($cut) {
            $html .= '<p>' . self::escape(sprintf($t['listCut'], self::LISTED)) . '</p>';
        }

        return $html . self::table([$t['type'], $t['number'], $t['date'], $t['amount'], $t['sha256']], $exported, [3]);
    }

    /**
     * Part B: what happened since.
     *
     * @param array<string, mixed>  $details
     * @param array<string, string> $t
     */
    private function history(array $details, array $t, string $language): string
    {
        $export = $details['export'];
        $lines = [$export['unlockedAt'] !== null
            ? sprintf($t['reversed'], self::time((string) $export['unlockedAt'], $language), LogMessage::user((string) $export['unlockedBy'], $language), $export['unlockReason'])
            : $t['notReversed']];
        foreach (['previousExports' => 'previous', 'laterExports' => 'later'] as $key => $text) {
            foreach ($details[$key] as $other) {
                $lines[] = sprintf($t[$text], $other['id'], $other['documents'], $t[$other['reversed'] ? 'isReversed' : 'valid']);
            }
        }
        foreach ($details['uncertainExports'] as $other) {
            $lines[] = sprintf($t['uncertain'], $other['id'], $t[$other['reversed'] ? 'isReversed' : 'valid']);
        }
        $html = implode('', array_map(static fn (string $line): string => '<p>' . self::escape($line) . '</p>', $lines));

        $html .= '<h3>' . self::escape($t['confirmations']) . '</h3>';
        if ($details['confirmations'] === []) {
            $html .= '<p>' . self::escape($t['noConfirmation']) . '</p>';
        } else {
            $rows = [];
            foreach ($details['confirmations'] as $confirmation) {
                $reported = [];
                $differences = [];
                if ($confirmation['count'] !== null) {
                    $reported[] = $confirmation['count'] . ' ' . $t['kind.' . $confirmation['countKind']];
                    $differences[] = $confirmation['countDifference'] === null ? '–' : sprintf('%+d', $confirmation['countDifference']);
                }
                if ($confirmation['sumCents'] !== null) {
                    $reported[] = $t['kind.' . $confirmation['sumKind']] . ' ' . self::money($confirmation['sumCents'], $language);
                    $differences[] = $confirmation['sumDifferenceCents'] === null ? '–' : ($confirmation['sumDifferenceCents'] > 0 ? '+' : '') . self::money($confirmation['sumDifferenceCents'], $language);
                }
                $rows[] = [
                    self::escape(self::date($confirmation['confirmedOn'], $language) . ', ' . $confirmation['confirmedBy']),
                    implode('<br>', array_map(self::escape(...), $reported)), implode('<br>', array_map(self::escape(...), $differences)), self::escape((string) $confirmation['note']),
                ];
            }
            $html .= self::table([$t['confirmedBy'], $t['reported'], $t['difference'], $t['note']], $rows, []);
        }

        $cut = $details['logTotal'] - \count($details['log']);

        return $html . '<h3>' . self::escape($t['history']) . '</h3><p>' . self::escape($t['history.help'] . ($cut > 0 ? ' ' . sprintf($t['history.cut'], $cut) : '')) . '</p>' . self::table(
            [$t['time'], $t['user'], $t['action'], $t['details']],
            array_map(static fn (array $entry): array => [self::time($entry['createdAt'], $language), self::escape(LogMessage::user($entry['userName'], $language)), self::escape($t['action.' . $entry['action']] ?? $entry['action']), nl2br(self::escape(LogMessage::text($entry['message'], $entry['details'], $language)))], $details['log']),
            []
        );
    }

    /**
     * @param list<string>        $header
     * @param array<list<string>> $rows   cells as HTML
     * @param list<int>           $right  columns aligned to the right
     */
    private static function table(array $header, array $rows, array $right): string
    {
        $class = static fn (int $column): string => \in_array($column, $right, true) ? ' class="number"' : '';
        $html = '<table><thead><tr>';
        foreach ($header as $column => $text) {
            $html .= '<th scope="col"' . $class($column) . '>' . self::escape($text) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $column => $cell) {
                $html .= '<td' . $class($column) . '>' . $cell . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table>';
    }

    private static function typeName(?string $type, string $name, string $language): string
    {
        return ($language === 'en' ? self::TYPES_EN : ExportDocumentList::TYPE_NAMES)[$type ?? ''] ?? $name;
    }

    private static function hash(string $hash): string
    {
        return '<span class="hash">' . self::escape($hash) . '</span>';
    }

    private static function money(int $cents, string $language): string
    {
        return $language === 'en' ? number_format($cents / 100, 2) : number_format($cents / 100, 2, ',', '.');
    }

    private static function date(string $value, string $language): string
    {
        return (new DateTimeImmutable($value))->format($language === 'en' ? 'd/m/Y' : 'd.m.Y');
    }

    private static function time(string $value, string $language): string
    {
        return (new DateTimeImmutable($value))->format($language === 'en' ? 'd/m/Y H:i' : 'd.m.Y H:i');
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
