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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Document\DocumentLock;

/**
 * Compares a final export with the documents of the shop: in the shop = this export + earlier exports that are still
 * valid + the rest, with number and sum per document type and currency. The rest is stored by name as items of the run
 * (state {@see DatevRuns::STATE_LEFT}). Also finds the gaps in the numbers of the documents, for previews as well.
 *
 * Amounts are absolute values in cents: only cancellation invoices are stored with a negative amount.
 */
final class ExportReconciliation
{
    /**
     * The export does not take documents of this type, e.g. a custom one
     */
    public const LEFT_TYPE = 'type';

    /**
     * The document was added to the period while the export was running
     */
    public const LEFT_LATE = 'late';

    /**
     * Ranges that also number orders, customers or articles: a missing number says nothing there
     */
    private const SHARED_RANGES = ['invoice', 'user', 'articleordernumber'];

    private const CENTS = 'CAST(ROUND(ABS(COALESCE(d.amount, 0)) * 100) AS SIGNED)';

    private const PERIOD = "d.date >= :from AND d.date < DATE_ADD(:to, INTERVAL 1 DAY) AND (t.`key` IS NULL OR t.`key` <> '" . DocumentLock::DELIVERY_NOTE . "')";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Stores the documents of the period that neither this nor an earlier export contains. Part of the transaction of
     * the final export, after its documents were marked as exported.
     */
    public function storeRest(int $runId, string $from, string $to): void
    {
        $this->connection->executeStatement(
            'INSERT IGNORE INTO ' . DatevRuns::ITEMS . ' (run_id, position, document_id, doc_number, doc_date, doc_amount, state, type_key, type_name, order_number, currency, messages)
             SELECT :run, d.id, d.id, d.docID, d.date, d.amount, :state, t.`key`, t.name, o.ordernumber, o.currency, IF(t.`key` IN (:types), :late, :type)
             FROM s_order_documents d
             LEFT JOIN s_core_documents t ON t.id = d.type
             LEFT JOIN s_order o ON o.id = d.orderID
             LEFT JOIN ' . DatevLock::DOCUMENTS . ' x ON x.document_id = d.id
             WHERE ' . self::PERIOD . ' AND x.document_id IS NULL',
            ['run' => $runId, 'state' => DatevRuns::STATE_LEFT, 'types' => DatevDocument::TYPES, 'late' => '{"reason":"' . self::LEFT_LATE . '"}', 'type' => '{"reason":"' . self::LEFT_TYPE . '"}', 'from' => $from, 'to' => $to],
            ['types' => ArrayParameterType::STRING]
        );
    }

    /**
     * Number and sum per document type and currency. The four values come from different tables, so "balanced" is a
     * real check.
     *
     * @return list<array{type: string|null, name: string, currency: string, shop: array{count: int, cents: int}, earlier: array{count: int, cents: int}, exported: array{count: int, cents: int}, rest: array{count: int, cents: int}, balanced: bool}>
     */
    public function compare(int $runId, int $exportId, string $from, string $to): array
    {
        $live = 'SELECT d.type AS type_id, t.`key` AS type_key, t.name AS type_name, COALESCE(o.currency, \'\') AS currency, COUNT(*) AS number, SUM(' . self::CENTS . ') AS cents
             FROM s_order_documents d
             LEFT JOIN s_core_documents t ON t.id = d.type
             LEFT JOIN s_order o ON o.id = d.orderID ';
        $group = ' GROUP BY d.type, t.`key`, t.name, COALESCE(o.currency, \'\') ORDER BY d.type, currency';
        $period = ['from' => $from, 'to' => $to];
        // The documents of the run with the amounts fixed when it was created
        $items = str_replace('d.amount', 'i.doc_amount', $live) . 'INNER JOIN ' . DatevRuns::ITEMS . ' i ON i.document_id = d.id AND i.run_id = :run WHERE i.state ';

        $rows = [];
        foreach ([
            'shop' => $this->connection->fetchAllAssociative($live . 'WHERE ' . self::PERIOD . $group, $period),
            'earlier' => $this->connection->fetchAllAssociative($live . 'INNER JOIN ' . DatevLock::DOCUMENTS . ' x ON x.document_id = d.id AND x.export_id <> :export WHERE ' . self::PERIOD . $group, $period + ['export' => $exportId]),
            'exported' => $this->connection->fetchAllAssociative($items . 'IN (' . DatevRuns::STATE_OK . ', ' . DatevRuns::STATE_WARNING . ')' . $group, ['run' => $runId]),
            'rest' => $this->connection->fetchAllAssociative($items . '= ' . DatevRuns::STATE_LEFT . $group, ['run' => $runId]),
        ] as $part => $found) {
            foreach ($found as $row) {
                $key = sprintf('%010d|%s', (int) $row['type_id'], $row['currency']);
                $rows[$key] ??= [
                    'type' => $row['type_key'] !== null ? (string) $row['type_key'] : null,
                    'name' => (string) $row['type_name'],
                    'currency' => (string) $row['currency'],
                    'shop' => ['count' => 0, 'cents' => 0],
                    'earlier' => ['count' => 0, 'cents' => 0],
                    'exported' => ['count' => 0, 'cents' => 0],
                    'rest' => ['count' => 0, 'cents' => 0],
                    'balanced' => true,
                ];
                $rows[$key][$part] = ['count' => (int) $row['number'], 'cents' => (int) $row['cents']];
            }
        }
        ksort($rows);
        foreach ($rows as $key => $row) {
            foreach (['count', 'cents'] as $value) {
                if ($row['shop'][$value] !== $row['earlier'][$value] + $row['exported'][$value] + $row['rest'][$value]) {
                    $rows[$key]['balanced'] = false;
                }
            }
        }

        return array_values($rows);
    }

    /**
     * Balance of the documents of the run per currency (invoices minus credit notes and cancellations) against their
     * bookings. They differ for documents stored with the net amount, which are booked with tax.
     *
     * @return list<array{currency: string, documentCents: int, bookedCents: int, differing: int}>
     */
    public function balances(int $runId): array
    {
        $cents = 'CAST(ROUND(ABS(COALESCE(i.doc_amount, 0)) * 100) AS SIGNED) * IF(i.type_key = \'' . DatevDocument::TYPE_INVOICE . '\', 1, -1)';

        return array_map(static fn (array $row): array => [
            'currency' => (string) $row['currency'],
            'documentCents' => (int) $row['document_cents'],
            'bookedCents' => (int) $row['booked_cents'],
            'differing' => (int) $row['differing'],
        ], $this->connection->fetchAllAssociative(
            'SELECT COALESCE(i.currency, \'\') AS currency, SUM(' . $cents . ') AS document_cents, SUM(i.booked_cents) AS booked_cents, SUM(IF(i.booked_cents <> ' . $cents . ', 1, 0)) AS differing
             FROM ' . DatevRuns::ITEMS . ' i WHERE i.run_id = ? AND i.state IN (?, ?) GROUP BY COALESCE(i.currency, \'\') ORDER BY currency',
            [$runId, DatevRuns::STATE_OK, DatevRuns::STATE_WARNING]
        ));
    }

    /**
     * Numbers of the period per number range, checked from the last number before the period to the highest one in it.
     * A number counts as used if any document of the range has it, whatever its date, so neither an earlier export nor a
     * document of another period looks like a gap. Numbers with letters cannot be checked.
     *
     * @return list<array{range: string, types: list<string>, checkable: bool, documents: int, unreadable: int, previous: int|null, first: int|null, last: int|null, missing: int, gaps: list<array{from: int, to: int}>}>
     */
    public function numberRanges(string $from, string $to): array
    {
        $ranges = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, numbers, `key` FROM s_core_documents ORDER BY id') as $row) {
            $range = DocumentLock::numberRange((int) $row['id'], (string) $row['numbers']);
            $ranges[$range]['ids'][] = (int) $row['id'];
            if (\in_array($row['key'], DatevDocument::TYPES, true)) {
                $ranges[$range]['types'][] = (string) $row['key'];
            }
        }

        $result = [];
        foreach ($ranges as $range => $data) {
            if (($data['types'] ?? []) === []) {
                continue;
            }
            // Older cancellations have the number of the invoice, not one of their range (as NumberRanges::issued())
            $source = ' FROM s_order_documents d LEFT JOIN s_core_documents t ON t.id = d.type
                WHERE d.type IN (' . implode(',', $data['ids']) . ") AND d.docID NOT IN ('', '0')
                  AND NOT (d.type = " . DocumentLock::CANCELLATION_ID . " AND EXISTS (SELECT 1 FROM s_order_documents i JOIN s_core_documents it ON it.id = i.type AND it.`key` = 'invoice' WHERE i.orderID = d.orderID AND i.docID = d.docID))";
            $readable = " AND d.docID REGEXP '^[0-9]{1,18}$'";
            $number = 'CAST(d.docID AS UNSIGNED)';
            $inPeriod = ' AND d.date >= :from AND d.date < DATE_ADD(:to, INTERVAL 1 DAY)';
            $period = ['from' => $from, 'to' => $to];

            $documents = (int) $this->connection->fetchOne('SELECT COUNT(*)' . $source . $inPeriod, $period);
            if ($documents === 0) {
                continue;
            }
            $bounds = $this->connection->fetchAssociative('SELECT COUNT(*) AS readable, MIN(' . $number . ') AS first, MAX(' . $number . ') AS last' . $source . $readable . $inPeriod, $period);
            $readableCount = \is_array($bounds) ? (int) $bounds['readable'] : 0;
            $entry = [
                'range' => (string) $range, 'types' => $data['types'], 'checkable' => !\in_array($range, self::SHARED_RANGES, true), 'documents' => $documents,
                'unreadable' => $documents - $readableCount, 'previous' => null, 'first' => null, 'last' => null, 'missing' => 0, 'gaps' => [],
            ];
            if ($entry['checkable'] && \is_array($bounds) && $readableCount > 0) {
                $entry['first'] = (int) $bounds['first'];
                $entry['last'] = (int) $bounds['last'];
                $previous = $this->connection->fetchOne('SELECT MAX(' . $number . ')' . $source . $readable . ' AND d.date < :from AND ' . $number . ' < :first', ['from' => $from, 'first' => $entry['first']]);
                $entry['previous'] = $previous !== null && $previous !== false ? (int) $previous : null;
                [$entry['missing'], $entry['gaps']] = $this->gaps($source . $readable, $number, $entry['previous'] ?? $entry['first'], $entry['last']);
            }
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Gaps of all ranges in one list, as in the summary of a run; "type" is the first document type of the range.
     *
     * @return list<array{type: string, from: int, to: int}>
     */
    public function gapList(string $from, string $to): array
    {
        $gaps = [];
        foreach ($this->numberRanges($from, $to) as $range) {
            foreach ($range['gaps'] as $gap) {
                $gaps[] = ['type' => $range['types'][0]] + $gap;
            }
        }

        return \array_slice($gaps, 0, DatevRuns::GAP_LIMIT);
    }

    /**
     * @return array{0: int, 1: list<array{from: int, to: int}>} number of missing numbers, the first gaps
     */
    private function gaps(string $source, string $number, int $start, int $end): array
    {
        $result = $this->connection->executeQuery('SELECT DISTINCT ' . $number . ' AS number' . $source . ' AND ' . $number . ' BETWEEN ? AND ? ORDER BY number', [$start, $end]);
        $missing = 0;
        $gaps = [];
        $previous = $start;
        foreach ($result->iterateColumn() as $value) {
            $current = (int) $value;
            if ($current > $previous + 1) {
                $missing += $current - $previous - 1;
                if (\count($gaps) < DatevRuns::GAP_LIMIT) {
                    $gaps[] = ['from' => $previous + 1, 'to' => $current - 1];
                }
            }
            $previous = $current;
        }
        $result->free();

        return [$missing, $gaps];
    }
}
