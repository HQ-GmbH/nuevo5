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
 * What the accounting software reported after the import of a final export, entered by hand: date, name, number, sum
 * and a note. Entries are only added and logged; a correction is a new entry. The differences are computed when shown.
 */
final class ExportConfirmations
{
    public const TABLE = 's_nuevo5_datev_export_confirmations';

    public const COUNT_KINDS = ['documents', 'bookings'];

    /**
     * Sums of the bookings on the customer accounts; "balance" is debit minus credit
     */
    public const SUM_KINDS = ['balance', 'debit', 'credit'];

    public function __construct(private readonly Connection $connection, private readonly DatevSettingsStore $store)
    {
    }

    /**
     * Number and sum are optional, but one of them is needed.
     */
    public function add(int $exportId, DateTimeImmutable $confirmedOn, string $confirmedBy, string $countKind, ?int $count, string $sumKind, ?int $sumCents, string $note, string $userName): void
    {
        $this->connection->transactional(function () use ($exportId, $confirmedOn, $confirmedBy, $countKind, $count, $sumKind, $sumCents, $note, $userName): void {
            $this->connection->insert(self::TABLE, [
                'export_id' => $exportId,
                'confirmed_on' => $confirmedOn->format('Y-m-d'),
                'confirmed_by' => mb_substr($confirmedBy, 0, 255),
                'count_kind' => $count !== null ? $countKind : null,
                'count_value' => $count,
                'sum_kind' => $sumCents !== null ? $sumKind : null,
                'sum_cents' => $sumCents,
                'note' => $note !== '' ? mb_substr($note, 0, 2000) : null,
                'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                'user_name' => mb_substr($userName, 0, 255),
            ]);
            $parts = [];
            if ($count !== null) {
                $parts[] = $count . ($countKind === 'documents' ? ' Belege' : ' Buchungen');
            }
            if ($sumCents !== null) {
                $parts[] = ['balance' => 'Saldo', 'debit' => 'Soll', 'credit' => 'Haben'][$sumKind] . ' ' . number_format($sumCents / 100, 2, ',', '.') . ' EUR';
            }
            $this->store->log('confirmation', $userName, $exportId, sprintf('Import am %s bestätigt von %s: %s', $confirmedOn->format('d.m.Y'), $confirmedBy, implode(', ', $parts)), LogMessage::CONFIRMATION, [
                'on' => $confirmedOn->format('Y-m-d'), 'by' => $confirmedBy, 'countKind' => $countKind, 'count' => $count, 'sumKind' => $sumKind, 'sumCents' => $sumCents,
            ]);
        });
    }

    /**
     * Newest first. The differences are "reported minus handed over", null if the value was not entered or the export
     * is too old to know its sums.
     *
     * @param array{documents: int, bookings: int, debitCents: int|null, creditCents: int|null} $expected
     *
     * @return list<array{id: int, confirmedOn: string, confirmedBy: string, countKind: string|null, count: int|null, expectedCount: int|null, countDifference: int|null, sumKind: string|null, sumCents: int|null, expectedSumCents: int|null, sumDifferenceCents: int|null, note: string|null, createdAt: string, userName: string}>
     */
    public function list(int $exportId, array $expected): array
    {
        $debit = $expected['debitCents'];
        $credit = $expected['creditCents'];
        $sums = ['debit' => $debit, 'credit' => $credit, 'balance' => $debit !== null && $credit !== null ? $debit - $credit : null];

        return array_map(static function (array $row) use ($expected, $sums): array {
            $count = $row['count_value'] !== null ? (int) $row['count_value'] : null;
            $sum = $row['sum_cents'] !== null ? (int) $row['sum_cents'] : null;
            $expectedCount = $count !== null ? $expected[$row['count_kind'] === 'bookings' ? 'bookings' : 'documents'] : null;
            $expectedSum = $sum !== null ? ($sums[(string) $row['sum_kind']] ?? null) : null;

            return [
                'id' => (int) $row['id'],
                'confirmedOn' => (string) $row['confirmed_on'],
                'confirmedBy' => (string) $row['confirmed_by'],
                'countKind' => $row['count_kind'] !== null ? (string) $row['count_kind'] : null,
                'count' => $count,
                'expectedCount' => $expectedCount,
                'countDifference' => $count !== null && $expectedCount !== null ? $count - $expectedCount : null,
                'sumKind' => $row['sum_kind'] !== null ? (string) $row['sum_kind'] : null,
                'sumCents' => $sum,
                'expectedSumCents' => $expectedSum,
                'sumDifferenceCents' => $sum !== null && $expectedSum !== null ? $sum - $expectedSum : null,
                'note' => $row['note'] !== null ? (string) $row['note'] : null,
                'createdAt' => (string) $row['created_at'],
                'userName' => (string) $row['user_name'],
            ];
        }, $this->connection->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' WHERE export_id = ? ORDER BY id DESC', [$exportId]));
    }
}
