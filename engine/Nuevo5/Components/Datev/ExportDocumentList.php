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

use Doctrine\DBAL\Connection;
use Generator;
use Nuevo5\AdminApi\ImportExport\TableWriter;
use RuntimeException;

/**
 * List of the documents of an export as the run stored them, and the CSV file made from it. The CSV is always German
 * and has the same bytes whenever it is made; its SHA-256 is part of the evidence of the export. Its columns and texts
 * must therefore not change: a new column would make the file of older exports look changed.
 *
 * @phpstan-type HandedOverFile array{package: int, name: string, size: int, sha256: string}
 * @phpstan-type ListedDocument array{documentId: int, left: string|null, type: string|null, typeName: string, number: string, date: string, printedDate: string|null, cents: int, currency: string, reference: string, order: string, bookedCents: int|null, pdf: HandedOverFile|null, xml: HandedOverFile|null, createdPdf: string, createdXml: string, messages: list<string>, messageCodes: list<array<mixed>|null>, previousExports: list<int>, uncertainExports: list<int>}
 */
final class ExportDocumentList
{
    public const TYPE_NAMES = ['invoice' => 'Rechnung', 'credit' => 'Gutschrift', 'cancellation' => 'Stornorechnung'];

    private const BLOCK = 500;

    private const HEADER = [
        'Export', 'Übergeben', 'Belegart', 'Belegnummer', 'Tag der Erstellung', 'Datum auf dem Beleg', 'Betrag', 'Währung', 'Bezug', 'Bestellnummer', 'Gebucht EUR (Soll minus Haben)',
        'PDF-Datei', 'PDF im Paket', 'PDF-Größe (Byte)', 'PDF SHA-256', 'PDF wie erstellt', 'XML-Datei', 'XML im Paket', 'XML-Größe (Byte)', 'XML SHA-256', 'XML wie erstellt',
        'Hinweise', 'Zuvor übergeben in Export',
    ];

    private readonly ExportHistory $history;

    public function __construct(private readonly Connection $connection)
    {
        $this->history = new ExportHistory($connection);
    }

    /**
     * Documents of a run by date. For exports made before the evidence, document type, order and currency come from the
     * current state of the shop.
     *
     * @return Generator<ListedDocument>
     */
    public function documents(int $runId, int $exportId): Generator
    {
        $date = '0000-00-00 00:00:00';
        $id = 0;
        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT i.*, COALESCE(i.type_key, t.`key`) AS listed_type, COALESCE(i.type_name, t.name) AS listed_type_name, COALESCE(i.order_number, o.ordernumber) AS listed_order, COALESCE(i.currency, o.currency) AS listed_currency
                 FROM ' . DatevRuns::ITEMS . ' i
                 LEFT JOIN s_order_documents d ON d.id = i.document_id
                 LEFT JOIN s_core_documents t ON t.id = d.type
                 LEFT JOIN s_order o ON o.id = d.orderID
                 WHERE i.run_id = ? AND i.state IN (?, ?, ?) AND (i.doc_date > ? OR (i.doc_date = ? AND i.document_id > ?))
                 ORDER BY i.doc_date, i.document_id LIMIT ' . self::BLOCK,
                [$runId, DatevRuns::STATE_OK, DatevRuns::STATE_WARNING, DatevRuns::STATE_LEFT, $date, $date, $id]
            );
            // Exports made before the evidence did not store which earlier ones had the same documents
            $old = array_values(array_filter($rows, static fn (array $row): bool => $row['type_key'] === null));
            $previous = $this->history->previous(array_map(static fn (array $row): int => (int) $row['document_id'], $old), $exportId);
            foreach ($rows as $row) {
                $date = (string) $row['doc_date'];
                $id = (int) $row['document_id'];
                yield self::document($row, (string) ($row['previous_exports'] ?? $previous[$id] ?? ''));
            }
        } while (\count($rows) === self::BLOCK);
    }

    /**
     * Writes the CSV into a temporary file and returns its path; the caller deletes it.
     */
    public function csv(int $runId, int $exportId): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nuevo5-datev-');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the list of the documents.');
        }
        TableWriter::csv($path, self::HEADER, $this->rows($runId, $exportId), ';', 'UTF-8', ',');

        return $path;
    }

    /**
     * Name of a package in the files of a run, e.g. "pdfs_2".
     */
    public static function packageKey(string $file, int $package): string
    {
        return $file . ($package > 1 ? '_' . $package : '');
    }

    /**
     * @return Generator<list<string|int|float|null>>
     */
    private function rows(int $runId, int $exportId): Generator
    {
        $names = [];
        $files = json_decode((string) $this->connection->fetchOne('SELECT files FROM ' . DatevRuns::RUNS . ' WHERE id = ?', [$runId]), true);
        foreach (\is_array($files) ? $files : [] as $key => $file) {
            $names[$key] = (string) ($file['name'] ?? '');
        }
        foreach ($this->documents($runId, $exportId) as $document) {
            $row = [
                $exportId,
                match ($document['left']) {
                    null => 'ja',
                    ExportReconciliation::LEFT_TYPE => 'nein, Belegart nicht im DATEV-Export',
                    default => 'nein, erst während des Exports hinzugekommen',
                },
                $document['typeName'],
                $document['number'],
                substr($document['date'], 0, 10),
                $document['printedDate'] ?? 'unbekannt',
                $document['cents'] / 100,
                $document['currency'],
                $document['reference'],
                $document['order'],
                $document['bookedCents'] !== null ? $document['bookedCents'] / 100 : null,
            ];
            foreach ([DatevRuns::FILE_PDFS => ['pdf', 'createdPdf'], DatevRuns::FILE_XMLS => ['xml', 'createdXml']] as $key => [$kind, $created]) {
                $file = $document[$kind];
                array_push(
                    $row,
                    $file['name'] ?? '',
                    $file !== null ? ($names[self::packageKey($key, $file['package'])] ?? '') : '',
                    $file['size'] ?? null,
                    $file['sha256'] ?? '',
                    $file === null ? '' : ($document[$created] === '' ? 'unbekannt' : ($document[$created] === $file['sha256'] ? 'ja' : 'nein')),
                );
            }
            $row[] = implode(' | ', $document['messages']);
            $row[] = implode(', ', [...$document['previousExports'], ...array_map(static fn (int $id): string => $id . ' (nicht feststellbar)', $document['uncertainExports'])]);
            yield $row;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param string               $previousExports as {@see ExportHistory::store()} writes them
     *
     * @return ListedDocument
     */
    private static function document(array $row, string $previousExports): array
    {
        $decode = static function (mixed $value): array {
            $data = \is_string($value) ? json_decode($value, true) : null;

            return \is_array($data) ? $data : [];
        };
        $messages = $decode($row['messages']);
        $files = $decode($row['files']);
        $file = static fn (mixed $data): ?array => \is_array($data)
            ? ['package' => (int) $data['package'], 'name' => (string) $data['name'], 'size' => (int) $data['size'], 'sha256' => (string) $data['sha256']]
            : null;
        $exports = $previousExports === '' ? [] : explode(',', $previousExports);
        $uncertain = array_filter($exports, static fn (string $id): bool => str_ends_with($id, '?'));
        $type = $row['listed_type'] !== null ? (string) $row['listed_type'] : null;

        return [
            'documentId' => (int) $row['document_id'],
            'left' => (int) $row['state'] === DatevRuns::STATE_LEFT ? (string) ($messages['reason'] ?? '') : null,
            'type' => $type,
            'typeName' => self::TYPE_NAMES[$type ?? ''] ?? (string) $row['listed_type_name'],
            'number' => (string) $row['doc_number'],
            'date' => (string) $row['doc_date'],
            'printedDate' => $row['printed_date'] !== null ? (string) $row['printed_date'] : null,
            'cents' => (int) round(abs((float) $row['doc_amount']) * 100),
            'currency' => (string) $row['listed_currency'],
            'reference' => (string) $row['reference_number'],
            'order' => (string) $row['listed_order'],
            'bookedCents' => $row['booked_cents'] !== null ? (int) $row['booked_cents'] : null,
            'pdf' => $file($files['pdf'] ?? null),
            'xml' => $file($files['xml'] ?? null),
            'createdPdf' => (string) $row['created_pdf_sha256'],
            'createdXml' => (string) $row['created_xml_sha256'],
            'messages' => array_values(array_map(strval(...), \is_array($messages['warnings'] ?? null) ? $messages['warnings'] : [])),
            'messageCodes' => DatevRuns::warningCodes($messages),
            'previousExports' => array_values(array_map(intval(...), array_diff($exports, $uncertain))),
            'uncertainExports' => array_values(array_map(static fn (string $id): int => (int) rtrim($id, '?'), $uncertain)),
        ];
    }
}
