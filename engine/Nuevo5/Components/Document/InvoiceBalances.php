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

namespace Nuevo5\Components\Document;

use Doctrine\DBAL\Connection;

/**
 * Finds the invoices of an order with their cancellations and credit notes and what is left of them.
 *
 * A cancellation or credit note without stored positions is older than these and counts for the whole invoice. It belongs
 * to the invoice it names, otherwise to the one with the same number (cancellations once had the number of the invoice),
 * otherwise to the newest invoice up to its date.
 */
final class InvoiceBalances
{
    public function __construct(
        private readonly Connection $connection,
        private readonly DocumentPositions $positions,
    ) {
    }

    /**
     * Newest invoice first. With $derive, the positions of an old invoice are taken from its order if the order still has
     * exactly the amount of the invoice. This builds the document model, which registers the shop of the order.
     *
     * @return list<InvoiceBalance>
     */
    public function ofOrder(int $orderId, bool $derive = false): array
    {
        $invoices = [];
        $corrections = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT doc.id, doc.docID, doc.date, doc.amount, t.`key` AS type_key, COALESCE(c.invoice_document_id, d.reference_document_id) AS invoice_id
             FROM s_order_documents doc
             INNER JOIN s_core_documents t ON t.id = doc.type AND t.`key` IN ('invoice', 'credit', 'cancellation')
             LEFT JOIN " . DocumentPositions::CONTENTS . ' c ON c.document_id = doc.id
             LEFT JOIN ' . DocumentLog::DOCUMENTS . " d ON d.document_id = doc.id
             WHERE doc.orderID = ? AND doc.docID NOT IN ('', '0')
             ORDER BY doc.date, doc.id",
            [$orderId]
        ) as $row) {
            $document = [
                'id' => (int) $row['id'],
                'number' => (string) $row['docID'],
                'typeKey' => (string) $row['type_key'],
                'date' => (string) $row['date'],
                'amount' => (int) round((float) $row['amount'] * 100),
                'invoiceId' => (int) $row['invoice_id'],
            ];
            if ($document['typeKey'] === 'invoice') {
                $invoices[$document['id']] = $document;
            } else {
                $corrections[] = $document;
            }
        }
        if ($invoices === []) {
            return [];
        }

        $byInvoice = [];
        foreach ($corrections as $correction) {
            $byInvoice[self::invoiceOf($correction, $invoices)][] = $correction;
        }
        $contents = $this->positions->find([...array_keys($invoices), ...array_column($corrections, 'id')]);
        $balances = [];
        foreach (array_reverse($invoices, true) as $id => $invoice) {
            $balances[] = $this->balance($orderId, $invoice, $byInvoice[$id] ?? [], $contents, $derive);
        }

        return $balances;
    }

    /**
     * The invoice with the number, otherwise the newest one; null if the order has no invoice.
     */
    public function invoice(int $orderId, string $number, bool $derive = false): ?InvoiceBalance
    {
        $balances = $this->ofOrder($orderId, $derive);
        foreach ($balances as $balance) {
            if ($number !== '' && $balance->invoiceNumber === $number) {
                return $balance;
            }
        }

        return $balances[0] ?? null;
    }

    public function byId(int $orderId, int $invoiceId, bool $derive = false): ?InvoiceBalance
    {
        foreach ($this->ofOrder($orderId, $derive) as $balance) {
            if ($balance->invoiceId === $invoiceId) {
                return $balance;
            }
        }

        return null;
    }

    /**
     * Numbers of the cancellations and credit notes of an order.
     *
     * @return list<string>
     */
    public function corrections(int $orderId): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            "SELECT doc.docID FROM s_order_documents doc INNER JOIN s_core_documents t ON t.id = doc.type AND t.`key` IN ('credit', 'cancellation')
             WHERE doc.orderID = ? AND doc.docID NOT IN ('', '0') ORDER BY doc.date, doc.id",
            [$orderId]
        ));
    }

    /**
     * @param array{id: int, number: string, typeKey: string, date: string, amount: int, invoiceId: int}       $invoice
     * @param list<array{id: int, number: string, typeKey: string, date: string, amount: int, invoiceId: int}> $corrections
     * @param array<int, array{content: DocumentContent, intact: bool, createdAt: string}>                     $contents
     */
    private function balance(int $orderId, array $invoice, array $corrections, array $contents, bool $derive): InvoiceBalance
    {
        $id = $invoice['id'];
        $content = $contents[$id]['content'] ?? null;
        $problem = null;
        if ($content !== null && !$contents[$id]['intact']) {
            $problem = CorrectionException::POSITIONS_CHANGED;
        } elseif ($content !== null && $content->totalCents() !== $invoice['amount']) {
            // A plugin has changed the amount of the invoice, but not its positions
            $problem = CorrectionException::WHOLE_ONLY;
        } elseif ($content === null && $corrections === [] && $derive) {
            $derived = $this->derive($orderId, $invoice['amount']);
            [$content, $problem] = \is_string($derived) ? [null, $derived] : [$derived, null];
        } elseif ($content === null) {
            $problem = CorrectionException::POSITIONS_UNKNOWN;
        }
        foreach ($corrections as $correction) {
            if ($problem !== CorrectionException::POSITIONS_CHANGED && !($contents[$correction['id']]['intact'] ?? true)) {
                $problem = CorrectionException::CORRECTIONS_CHANGED;
            }
        }
        $changed = \in_array($problem, [CorrectionException::POSITIONS_CHANGED, CorrectionException::CORRECTIONS_CHANGED], true);
        if ($problem !== null) {
            $content = null;
        }

        $covered = false;
        $parts = [];
        $returned = [];
        foreach ($corrections as $correction) {
            $part = $contents[$correction['id']]['content'] ?? null;
            if ($part === null || $part->positions === [] || $content === null
                || array_filter($part->positions, static fn (DocumentPosition $position): bool => $position->invoicePosition === null) !== []) {
                $covered = true;
            } else {
                $parts[] = $part;
                $quantities = [];
                foreach ($part->positions as $position) {
                    if ($position->isProduct()) {
                        $number = (int) $position->invoicePosition;
                        $quantities[$number] = ($quantities[$number] ?? 0) + $position->quantity;
                    }
                }
                $returned[] = ['createdAt' => $contents[$correction['id']]['createdAt'], 'quantities' => $quantities];
            }
        }
        if ($changed) {
            // Nobody knows what is left: this is the reason, not that nothing is left
            $covered = false;
            $returned = [];
        }
        $left = $content === null ? [] : CorrectionCalculator::left($content, $parts);
        if ($covered) {
            $left = array_map(static fn (): array => ['quantity' => 0, 'net' => 0, 'gross' => 0], $left);
        }

        return new InvoiceBalance(
            $id,
            $invoice['number'],
            $invoice['date'],
            $invoice['amount'],
            $content,
            $left,
            array_map(static fn (array $correction): array => ['id' => $correction['id'], 'number' => $correction['number'], 'typeKey' => $correction['typeKey'], 'date' => $correction['date']], $corrections),
            $covered,
            $covered ? null : $problem,
            $returned,
            $problem === CorrectionException::POSITIONS_CHANGED ? null : ($content ?? $contents[$id]['content'] ?? null)?->parties,
        );
    }

    /**
     * Positions of an invoice from before they were stored, if the order still has exactly its amount.
     *
     * @return DocumentContent|CorrectionException::WHOLE_ONLY|CorrectionException::POSITIONS_UNKNOWN
     */
    private function derive(int $orderId, int $amountCents): DocumentContent|string
    {
        $derived = DerivedContent::of(DerivedContent::model($orderId), $amountCents);

        return match (true) {
            $derived === null => CorrectionException::POSITIONS_UNKNOWN,
            // The order is unchanged, but its positions do not add up to its amount: the full document is right nevertheless
            !$derived->exact => CorrectionException::WHOLE_ONLY,
            default => $derived->content,
        };
    }

    /**
     * @param array{id: int, number: string, typeKey: string, date: string, amount: int, invoiceId: int}                       $correction
     * @param non-empty-array<int, array{id: int, number: string, typeKey: string, date: string, amount: int, invoiceId: int}> $invoices   oldest first
     */
    private static function invoiceOf(array $correction, array $invoices): int
    {
        if (isset($invoices[$correction['invoiceId']])) {
            return $correction['invoiceId'];
        }
        $newest = null;
        foreach ($invoices as $id => $invoice) {
            if ($invoice['number'] === $correction['number']) {
                return $id;
            }
            if (substr($invoice['date'], 0, 10) <= substr($correction['date'], 0, 10)) {
                $newest = $id;
            }
        }

        // All invoices are newer: better count it for the first one than let too much be cancelled
        return $newest ?? array_key_first($invoices);
    }
}
