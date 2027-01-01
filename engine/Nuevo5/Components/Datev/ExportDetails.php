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

/**
 * Everything known about a final export: its evidence as stored with it, and what happened since (downloads, reversal,
 * the exports before and after with the same documents, confirmations of the import). Exports made before the evidence
 * show what is there and name what is missing.
 */
final class ExportDetails
{
    /**
     * Downloads in the protocol of an export; all other entries are always there
     */
    public const DOWNLOADS = 200;

    /**
     * Findings of a check listed by name at most
     */
    private const FINDINGS = 50;

    private readonly ExportHistory $history;

    public function __construct(
        private readonly Connection $connection,
        private readonly DatevRuns $runs,
        private readonly DatevStatus $status,
        private readonly DatevSettingsStore $store,
        private readonly ExportEvidence $evidence,
        private readonly ExportConfirmations $confirmations,
    ) {
        $this->history = new ExportHistory($connection);
    }

    /**
     * @throws DatevException not_found
     *
     * @return array<string, mixed>
     */
    public function of(int $exportId): array
    {
        $export = $this->export($exportId);
        $evidence = $this->evidence->load($exportId);
        $run = $this->run($export);
        $summary = $run['summary'] ?? null;
        $data = $evidence['data'] ?? [];
        $expected = [
            'documents' => $export['documents'],
            'bookings' => $export['bookings'],
            'debitCents' => $data['debitCents'] ?? (\is_array($summary) ? (int) $summary['debitCents'] : null),
            'creditCents' => $data['creditCents'] ?? (\is_array($summary) ? (int) $summary['creditCents'] : null),
        ];
        $missing = [];
        if ($evidence === null) {
            $missing = $run === null ? ['documents', 'files', 'checksums', 'comparison', 'downloads'] : ['checksums', 'comparison', 'downloads'];
        } elseif ($run === null) {
            $missing = ['documents'];
        }

        $related = $this->history->related($exportId);
        $named = array_column($related, 'id');
        $log = $this->store->entriesOfExport($exportId, self::DOWNLOADS);

        return [
            'export' => $export,
            'evidence' => $evidence !== null ? $evidence['data'] : null,
            'evidenceSha256' => $evidence['sha256'] ?? null,
            'evidenceIntact' => $evidence['intact'] ?? null,
            // For exports without evidence, or if the list of the documents is gone
            'missing' => $missing,
            'loggedDocuments' => $run === null ? $this->history->loggedDocuments($exportId) : null,
            'files' => $run['files'] ?? [],
            'withMessages' => \is_array($summary) ? (int) ($summary['states']['warning'] ?? 0) : null,
            'totals' => $expected,
            'previousExports' => array_values(array_filter($related, static fn (array $other): bool => $other['id'] < $exportId)),
            'laterExports' => array_values(array_filter($related, static fn (array $other): bool => $other['id'] > $exportId)),
            // Their list of documents is gone, so nobody can say whether they had the same documents
            'uncertainExports' => array_values(array_filter($this->history->uncertain($exportId), static fn (array $other): bool => !\in_array($other['id'], $named, true))),
            'log' => $log['data'],
            'logTotal' => $log['total'],
            'confirmations' => $this->confirmations->list($exportId, $expected),
        ];
    }

    /**
     * Compares the export with the current state: the evidence and the list against their checksums, the files on the
     * server, the documents in the shop (number, date, amount) and documents that came to the period later.
     *
     * @throws DatevException not_found
     *
     * @return array{checkedAt: string, ok: bool, documents: int, files: int, findings: list<array{code: string, name: string}>, more: int}
     */
    public function check(int $exportId): array
    {
        $export = $this->export($exportId);
        $evidence = $this->evidence->load($exportId);
        $run = $this->run($export);
        /** @var list<array{code: string, name: string}> $findings */
        $findings = [];
        if ($evidence === null) {
            $findings[] = ['code' => 'no_evidence', 'name' => ''];
        } elseif (!$evidence['intact']) {
            $findings[] = ['code' => 'evidence_changed', 'name' => ''];
        }
        $files = 0;
        $documents = 0;
        if ($run === null) {
            $findings[] = ['code' => 'run_missing', 'name' => ''];
        } else {
            $runId = (int) $run['id'];
            $list = $evidence['data']['list'] ?? null;
            if (\is_array($list) && $this->evidence->describeList($runId, $exportId)['sha256'] !== $list['sha256']) {
                $findings[] = ['code' => 'list_changed', 'name' => (string) $list['name']];
            }
            foreach ($evidence['data']['files'] ?? $run['files'] as $file) {
                ++$files;
                try {
                    $path = $this->runs->file($runId, (string) $file['key'])['path'];
                    $state = hash_file('sha256', $path) === $file['sha256'] ? null : 'file_changed';
                } catch (DatevException) {
                    $state = 'file_missing';
                }
                if ($state !== null) {
                    $findings[] = ['code' => $state, 'name' => (string) $file['name']];
                }
            }
            $documents = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . DatevRuns::ITEMS . ' WHERE run_id = ? AND state IN (?, ?)', [$runId, DatevRuns::STATE_OK, DatevRuns::STATE_WARNING]);
            array_push($findings, ...$this->changedDocuments($runId), ...$this->newDocuments($runId, $export));
        }

        return [
            'checkedAt' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
            'ok' => $findings === [],
            'documents' => $documents,
            'files' => $files,
            'findings' => \array_slice($findings, 0, self::FINDINGS),
            'more' => max(0, \count($findings) - self::FINDINGS),
        ];
    }

    /**
     * Notes in the protocol that a file of a final export was fetched: started, which does not prove that it arrived.
     * Files of other runs are not noted.
     */
    public function downloaded(int $runId, string $key, string $userName): void
    {
        $run = $this->runs->run($runId);
        if ($run['export_id'] === null) {
            return;
        }
        $files = json_decode((string) $run['files'], true);
        $file = \is_array($files) && \is_array($files[$key] ?? null) ? $files[$key] : ['name' => $key, 'sha256' => ''];
        $this->noteDownload((int) $run['export_id'], (string) $file['name'], (string) $file['sha256'], $userName);
    }

    /**
     * The same for the handover protocol and the list of the documents.
     */
    public function noteDownload(int $exportId, string $name, string $sha256, string $userName): void
    {
        $this->store->log('download', $userName, $exportId, sprintf('%s, SHA-256 %s', $name, $sha256));
    }

    /**
     * @return array<string, mixed>
     */
    private function export(int $exportId): array
    {
        return $this->status->export($exportId) ?? throw new DatevException('not_found', 'Unbekannter Export.');
    }

    /**
     * @param array<string, mixed> $export
     *
     * @return array<string, mixed>|null null if the run was deleted, as older versions allowed
     */
    private function run(array $export): ?array
    {
        try {
            return $export['runId'] !== null ? $this->runs->present($this->runs->run((int) $export['runId'])) : null;
        } catch (DatevException) {
            return null;
        }
    }

    /**
     * @return list<array{code: string, name: string}>
     */
    private function changedDocuments(int $runId): array
    {
        return array_map(static fn (array $row): array => [
            'code' => $row['id'] === null ? 'document_missing' : 'document_changed',
            'name' => (string) $row['doc_number'],
        ], $this->connection->fetchAllAssociative(
            'SELECT i.doc_number, d.id FROM ' . DatevRuns::ITEMS . ' i LEFT JOIN s_order_documents d ON d.id = i.document_id
             WHERE i.run_id = ? AND i.state IN (?, ?)
               AND (d.id IS NULL OR NOT (d.docID <=> i.doc_number) OR NOT (d.date <=> i.doc_date) OR NOT (d.amount <=> i.doc_amount))
             ORDER BY i.doc_date, i.document_id LIMIT 1000',
            [$runId, DatevRuns::STATE_OK, DatevRuns::STATE_WARNING]
        ));
    }

    /**
     * Documents of the period in no valid export that this one does not name either. Not checked for a reversed export,
     * whose documents are all waiting for the next one.
     *
     * @param array<string, mixed> $export
     *
     * @return list<array{code: string, name: string}>
     */
    private function newDocuments(int $runId, array $export): array
    {
        if ($export['unlockedAt'] !== null) {
            return [];
        }

        return array_map(static fn (mixed $number): array => ['code' => 'document_new', 'name' => (string) $number], $this->connection->fetchFirstColumn(
            'SELECT d.docID FROM s_order_documents d
             INNER JOIN s_core_documents t ON t.id = d.type AND t.`key` IN (\'' . implode("', '", DatevDocument::TYPES) . '\')
             LEFT JOIN ' . DatevLock::DOCUMENTS . ' x ON x.document_id = d.id
             LEFT JOIN ' . DatevRuns::ITEMS . ' i ON i.run_id = ? AND i.document_id = d.id
             WHERE d.date >= ? AND d.date < DATE_ADD(?, INTERVAL 1 DAY) AND x.document_id IS NULL AND i.document_id IS NULL
             ORDER BY d.date, d.id LIMIT 1000',
            [$runId, $export['from'], $export['to']]
        ));
    }
}
