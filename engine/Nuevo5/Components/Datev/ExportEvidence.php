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
use RuntimeException;

/**
 * The evidence of a final export: period, files with SHA-256, totals, comparison with the shop, number ranges and the
 * checksum of the list of the documents. Written once, as JSON with its own SHA-256, in the transaction that marks the
 * documents as exported: there is no final export without it. Nothing in the shop changes it later.
 */
final class ExportEvidence
{
    public const VERSION = 1;

    private readonly ExportReconciliation $reconciliation;

    private readonly ExportDocumentList $list;

    private readonly ExportHistory $history;

    public function __construct(private readonly Connection $connection)
    {
        $this->reconciliation = new ExportReconciliation($connection);
        $this->list = new ExportDocumentList($connection);
        $this->history = new ExportHistory($connection);
    }

    /**
     * @param array<string, mixed>                                                                      $run     row of the run, its files already stored
     * @param array<string, mixed>                                                                      $summary
     * @param array<string, array{name: string, file: string, type: string, size: int, sha256: string}> $files
     */
    public function store(int $exportId, array $run, array $summary, DatevSettings $settings, array $files, string $finishedAt): void
    {
        $runId = (int) $run['id'];
        $from = (string) $run['period_from'];
        $to = (string) $run['period_to'];
        $this->reconciliation->storeRest($runId, $from, $to);
        $this->history->store($runId, $exportId);
        $options = json_decode((string) $run['options'], true);
        $listed = [];
        foreach ($files as $key => $file) {
            $listed[] = ['key' => $key, 'name' => $file['name'], 'type' => $file['type'], 'size' => $file['size'], 'sha256' => $file['sha256']];
        }
        $shop = $this->connection->fetchOne('SELECT name FROM s_core_shops WHERE `default` = 1 ORDER BY id LIMIT 1');

        $json = json_encode([
            'version' => self::VERSION,
            'export' => [
                'id' => $exportId, 'runId' => $runId, 'from' => $from, 'to' => $to, 'startedAt' => (string) $run['created_at'], 'finishedAt' => $finishedAt,
                'userName' => (string) $run['user_name'], 'shop' => (string) $shop,
            ],
            'settings' => [
                'consultantNumber' => $settings->consultantNumber, 'clientNumber' => $settings->clientNumber, 'chart' => $settings->chart,
                'pdfs' => (bool) ($options['pdfs'] ?? false), 'debtors' => (bool) ($options['debtors'] ?? false), 'debtorsOnlyChanged' => $settings->debtorsOnlyChanged,
            ],
            'files' => $listed,
            'list' => $this->describeList($runId, $exportId),
            'documents' => (int) ($summary['states']['ok'] ?? 0) + (int) ($summary['states']['warning'] ?? 0),
            'withMessages' => (int) ($summary['states']['warning'] ?? 0),
            'bookings' => (int) ($summary['bookings'] ?? 0),
            'debitCents' => (int) ($summary['debitCents'] ?? 0),
            'creditCents' => (int) ($summary['creditCents'] ?? 0),
            'notBooked' => ['documents' => (int) ($summary['notBooked']['documents'] ?? 0), 'positions' => (int) ($summary['notBooked']['positions'] ?? 0)]
                // Missing in exports that were started before the amounts were added up
                + (isset($summary['notBooked']['amounts']) ? ['amounts' => array_map(static fn (int|string $currency, mixed $cents): array => ['currency' => (string) $currency, 'cents' => (int) $cents], array_keys($summary['notBooked']['amounts']), array_values($summary['notBooked']['amounts']))] : []),
            'missingEInvoices' => (int) ($summary['eInvoices']['missing'] ?? 0),
            'missingPdfs' => (bool) ($options['pdfs'] ?? false) ? $this->withoutPdf($runId) : null,
            'comparison' => $this->reconciliation->compare($runId, $exportId, $from, $to),
            'balances' => $this->reconciliation->balances($runId),
            'numberRanges' => $this->reconciliation->numberRanges($from, $to),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->connection->update(DatevLock::EXPORTS, ['evidence' => $json, 'evidence_sha256' => hash('sha256', $json)], ['id' => $exportId]);
    }

    /**
     * @return array{data: array<string, mixed>, sha256: string, intact: bool}|null null for exports made before the evidence
     */
    public function load(int $exportId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT evidence, evidence_sha256 FROM ' . DatevLock::EXPORTS . ' WHERE id = ?', [$exportId]);
        if ($row === false || $row['evidence'] === null) {
            return null;
        }
        $data = json_decode((string) $row['evidence'], true);

        return ['data' => \is_array($data) ? $data : [], 'sha256' => (string) $row['evidence_sha256'], 'intact' => \is_array($data) && hash_equals((string) $row['evidence_sha256'], hash('sha256', (string) $row['evidence']))];
    }

    /**
     * Name, size and SHA-256 of the CSV with the documents.
     *
     * @return array{name: string, size: int, sha256: string}
     */
    public function describeList(int $runId, int $exportId): array
    {
        $path = $this->list->csv($runId, $exportId);
        try {
            $size = filesize($path);
            $hash = hash_file('sha256', $path);
        } finally {
            unlink($path);
        }
        if ($size === false || $hash === false) {
            throw new RuntimeException('The list of the documents could not be read.');
        }

        return ['name' => self::listName($exportId), 'size' => $size, 'sha256' => $hash];
    }

    public static function listName(int $exportId): string
    {
        return 'Uebergabe_' . $exportId . '_Belege.csv';
    }

    private function withoutPdf(int $runId): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . DatevRuns::ITEMS . ' WHERE run_id = ? AND state IN (?, ?) AND (files IS NULL OR files NOT LIKE \'%"pdf":%\')',
            [$runId, DatevRuns::STATE_OK, DatevRuns::STATE_WARNING]
        );
    }
}
