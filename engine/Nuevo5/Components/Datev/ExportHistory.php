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
use Nuevo5\Components\Document\DocumentLog;

/**
 * Which final exports handed over the same documents. It comes from the documents of the runs and, as older versions
 * allowed deleting the run of a final export, from the log of the documents. If neither knows all documents of an
 * export, it is named as uncertain instead of answering "no".
 */
final class ExportHistory
{
    private const STATES = DatevRuns::STATE_OK . ', ' . DatevRuns::STATE_WARNING;

    /**
     * Followed by the number of the export, see {@see DocumentLog::EXPORTED}
     */
    private const REFERENCE = 'DATEV ';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Other exports with the same documents, by number.
     *
     * @return list<array{id: int, createdAt: string, documents: int, reversed: bool}>
     */
    public function related(int $exportId): array
    {
        $run = $this->connection->fetchOne('SELECT r.id FROM ' . DatevLock::EXPORTS . ' e INNER JOIN ' . DatevRuns::RUNS . ' r ON r.id = e.run_id WHERE e.id = ?', [$exportId]);

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'createdAt' => (string) $row['created_at'],
            'documents' => (int) $row['number'],
            'reversed' => $row['unlocked_at'] !== null,
        ], $this->connection->fetchAllAssociative(
            'SELECT e.id, e.created_at, e.unlocked_at, COUNT(*) AS number
             FROM (' . self::pairs($run !== false ? self::ofRun((int) $run) : sprintf("SELECT own.document_id FROM %s own WHERE own.action = '%s' AND own.reference = '%s%d'", DocumentLog::LOG, DocumentLog::EXPORTED, self::REFERENCE, $exportId)) . ') pairs
             INNER JOIN ' . DatevLock::EXPORTS . ' e ON e.id = pairs.export_id
             WHERE e.id <> ? GROUP BY e.id, e.created_at, e.unlocked_at ORDER BY e.id',
            [$exportId]
        ));
    }

    /**
     * Exports of an overlapping period that may have had the same documents, but neither their run nor the log knows all
     * documents, theirs or those of this export. A document is only handed over again after the earlier export was
     * reversed, so other exports are ruled out.
     *
     * @return list<array{id: int, createdAt: string, from: string, to: string, reversed: bool}>
     */
    public function uncertain(int $exportId): array
    {
        $exports = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT e.id, e.created_at, e.period_from, e.period_to, e.unlocked_at, e.documents, r.id AS run
             FROM ' . DatevLock::EXPORTS . ' own
             INNER JOIN ' . DatevLock::EXPORTS . ' e ON e.period_from <= own.period_to AND e.period_to >= own.period_from
             LEFT JOIN ' . DatevRuns::RUNS . ' r ON r.id = e.run_id
             WHERE own.id = ? ORDER BY e.id',
            [$exportId]
        ) as $row) {
            $exports[(int) $row['id']] = $row;
        }
        $own = $exports[$exportId] ?? null;
        if ($own === null) {
            return [];
        }
        $complete = fn (array $row): bool => $row['run'] !== null || $this->loggedDocuments((int) $row['id']) >= (int) $row['documents'];
        $ownComplete = null;
        $uncertain = [];
        foreach ($exports as $id => $row) {
            [$first, $second] = $id < $exportId ? [$row, $own] : [$own, $row];
            if ($id === $exportId || $first['unlocked_at'] === null || $first['unlocked_at'] > $second['created_at']) {
                continue;
            }
            $ownComplete ??= $complete($own);
            if (!$ownComplete || !$complete($row)) {
                $uncertain[] = ['id' => $id, 'createdAt' => (string) $row['created_at'], 'from' => (string) $row['period_from'], 'to' => (string) $row['period_to'], 'reversed' => $row['unlocked_at'] !== null];
            }
        }

        return $uncertain;
    }

    /**
     * Earlier exports per document: "1,3".
     *
     * @param list<int> $documentIds
     *
     * @return array<int, string>
     */
    public function previous(array $documentIds, int $exportId): array
    {
        if ($documentIds === []) {
            return [];
        }
        $exports = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT pairs.document_id, pairs.export_id FROM (' . self::pairs(implode(', ', $documentIds)) . ') pairs WHERE pairs.export_id < ? ORDER BY pairs.document_id, pairs.export_id',
            [$exportId]
        ) as $row) {
            $id = (int) $row['document_id'];
            $exports[$id] = (isset($exports[$id]) ? $exports[$id] . ',' : '') . $row['export_id'];
        }

        return $exports;
    }

    /**
     * Stores the earlier exports with the documents of the run ("1,3", an uncertain one as "3?"), as part of the transaction of the final export: the list
     * of the documents must not change when the log of the documents is cleaned up years later.
     */
    public function store(int $runId, int $exportId): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . DatevRuns::ITEMS . ' i
             INNER JOIN (SELECT pairs.document_id, GROUP_CONCAT(pairs.export_id ORDER BY pairs.export_id) AS numbers FROM (' . self::pairs(self::ofRun($runId)) . ') pairs
                         WHERE pairs.export_id < ? GROUP BY pairs.document_id) earlier ON earlier.document_id = i.document_id
             SET i.previous_exports = earlier.numbers
             WHERE i.run_id = ? AND i.state IN (' . self::STATES . ')',
            [$exportId, $runId]
        );
        foreach ($this->uncertain($exportId) as $export) {
            if ($export['id'] > $exportId) {
                continue;
            }
            $this->connection->executeStatement(
                'UPDATE ' . DatevRuns::ITEMS . " SET previous_exports = CONCAT(COALESCE(CONCAT(previous_exports, ','), ''), ?)
                 WHERE run_id = ? AND state IN (" . self::STATES . ") AND doc_date >= ? AND doc_date < DATE_ADD(?, INTERVAL 1 DAY) AND FIND_IN_SET(?, COALESCE(previous_exports, '')) = 0",
                [$export['id'] . '?', $runId, $export['from'], $export['to'], $export['id']]
            );
        }
    }

    /**
     * Number of documents of an export by the log of the documents.
     */
    public function loggedDocuments(int $exportId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT document_id) FROM ' . DocumentLog::LOG . ' WHERE action = ? AND reference = ?', [DocumentLog::EXPORTED, self::REFERENCE . $exportId]);
    }

    private static function ofRun(int $runId): string
    {
        return sprintf('SELECT own.document_id FROM %s own WHERE own.run_id = %d AND own.state IN (%s)', DatevRuns::ITEMS, $runId, self::STATES);
    }

    /**
     * Each of the documents with each final export that contained it.
     *
     * @param string $documents IDs of documents or a query for them
     */
    private static function pairs(string $documents): string
    {
        return 'SELECT x.id AS export_id, i.document_id FROM ' . DatevRuns::ITEMS . ' i INNER JOIN ' . DatevLock::EXPORTS . ' x ON x.run_id = i.run_id
                WHERE i.state IN (' . self::STATES . ') AND i.document_id IN (' . $documents . ')
                UNION
                SELECT CAST(SUBSTRING(l.reference, ' . (\strlen(self::REFERENCE) + 1) . ') AS UNSIGNED), l.document_id FROM ' . DocumentLog::LOG . " l
                WHERE l.action = '" . DocumentLog::EXPORTED . "' AND l.reference LIKE '" . self::REFERENCE . "%' AND l.document_id IN (" . $documents . ')';
    }
}
