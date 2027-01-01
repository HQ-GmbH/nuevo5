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

namespace Nuevo5\AdminApi\Order;

use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Document\CorrectionCalculator;
use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentContent;
use Nuevo5\Components\Document\DocumentCorrections;
use Nuevo5\Components\Document\DocumentPosition;
use Nuevo5\Components\Document\InvoiceBalance;
use Nuevo5\Components\Document\InvoiceBalances;
use Nuevo5\Components\Withdrawal\WithdrawalService;

/**
 * Cancellations and credit notes over parts of an invoice for the dialog of the order page: what is left of the invoices,
 * the amounts for a choice, and creating the document. The rules are in {@see CorrectionCalculator} and apply to the core.
 *
 * @phpstan-type Selection array{invoiceId: int, state: string, everything: bool, quantities: array<int, int>, amounts: array<int, int>}
 */
final class OrderCorrections
{
    public function __construct(
        private readonly InvoiceBalances $balances,
        private readonly OrderDocuments $documents,
        private readonly WithdrawalService $withdrawals,
    ) {
    }

    /**
     * Invoices of the order with their positions and what is left, newest first; with the withdrawals still to be processed.
     *
     * @return array{invoices: list<array<string, mixed>>, withdrawals: list<array<string, mixed>>}
     */
    public function overview(int $orderId, AdminApiContext $context): array
    {
        try {
            $balances = $this->balances->ofOrder($orderId, true);
        } finally {
            $this->documents->restoreLocale($context);
        }

        return [
            'invoices' => array_map(self::invoice(...), $balances),
            'withdrawals' => $this->withdrawals($orderId, $balances),
        ];
    }

    /**
     * Amounts of a choice, with the proposals for discounts and surcharges that were not entered.
     *
     * @param Selection $selection
     *
     * @return array<string, mixed>
     */
    public function proposal(int $orderId, array $selection, AdminApiContext $context): array
    {
        try {
            $balance = $this->balances->byId($orderId, $selection['invoiceId'], true);
        } finally {
            $this->documents->restoreLocale($context);
        }
        if ($balance === null) {
            throw self::problem(new CorrectionException(CorrectionException::UNKNOWN_INVOICE));
        }
        if ($balance->state() !== $selection['state']) {
            throw self::problem(new CorrectionException(CorrectionException::CHANGED));
        }
        try {
            $content = DocumentCorrections::select($balance, $selection);
        } catch (CorrectionException $exception) {
            throw self::problem($exception);
        }
        $net = $content->countsNet();
        // In the unit of the document's amount, also if its prices are net
        $left = $balance->leftSum()[$content->amountIsNet ? 'net' : 'gross'];

        return [
            'positions' => array_map(static fn (DocumentPosition $position): array => [
                'position' => (int) $position->invoicePosition,
                'quantity' => $position->quantity,
                'amount' => $position->cents($net) / 100,
            ], $content->positions),
            'net' => $content->sum(true) / 100,
            'gross' => $content->sum($content->amountIsNet) / 100,
            'taxes' => $content->amountIsNet ? [] : array_map(
                static fn (array $tax): array => ['rate' => $tax['rate'], 'net' => $tax['net'] / 100, 'tax' => $tax['tax'] / 100],
                $content->taxes()
            ),
            'left' => ($left - $content->sum($content->amountIsNet)) / 100,
        ];
    }

    /**
     * What is left of the invoices of an order, by the id of the invoice, for the list of the documents: null if it is not
     * known because the invoice is older than the stored positions.
     *
     * @return array<int, float|null>
     */
    public static function openAmounts(InvoiceBalances $balances, int $orderId): array
    {
        $amounts = [];
        foreach ($balances->ofOrder($orderId) as $balance) {
            $amounts[$balance->invoiceId] = self::openAmount($balance);
        }

        return $amounts;
    }

    public static function problem(CorrectionException $exception): ProblemException
    {
        $conflict = \in_array($exception->reason, [CorrectionException::NOTHING_LEFT, CorrectionException::CHANGED], true);

        return new ProblemException(
            $conflict ? 409 : 422,
            $conflict ? 'Conflict' : 'Unprocessable Content',
            match ($exception->reason) {
                CorrectionException::NOTHING_LEFT => 'The invoice is cancelled or credited completely.',
                CorrectionException::CHANGED => 'Another document was created for the invoice meanwhile. Read the corrections again.',
                CorrectionException::EXCEEDS => 'More than is left of the invoice.',
                CorrectionException::POSITIONS_UNKNOWN => 'The invoice has no stored positions and its order does not have its amount any more. Set the positions of the order back to those of the invoice.',
                CorrectionException::WHOLE_ONLY => 'The positions do not add up to the amount of the invoice. Only a full cancellation or credit note is possible.',
                CorrectionException::POSITIONS_CHANGED => 'The stored positions of the invoice do not match their checksum.',
                CorrectionException::CORRECTIONS_CHANGED => 'The stored positions of a cancellation or credit note of the invoice do not match their checksum.',
                CorrectionException::INVOICE_MISSING => 'The order has no invoice to cancel. Create the invoice first.',
                CorrectionException::NEGATIVE_AMOUNT => 'The amount of the document would be less than 0. Create it without the option "taxFree" or check the vouchers and discounts of the order.',
                CorrectionException::NOT_POSITIVE => 'The amount of the document must be more than 0.',
                default => 'Unknown invoice.',
            },
            extensions: ['code' => 'correction_' . $exception->reason] + ($exception->position === null ? [] : ['position' => $exception->position]),
            previous: $exception
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function invoice(InvoiceBalance $balance): array
    {
        $content = $balance->content;
        $net = $content !== null && $content->countsNet();
        $key = $net ? 'net' : 'gross';

        return [
            'id' => $balance->invoiceId,
            'number' => $balance->invoiceNumber,
            'date' => $balance->invoiceDate,
            'amount' => $balance->amountCents / 100,
            'currency' => $content?->currency,
            'net' => $net,
            'derived' => $content?->source === DocumentContent::DERIVED,
            'problem' => $balance->problem,
            'open' => $balance->isOpen(),
            'openAmount' => self::openAmount($balance),
            'state' => $balance->state(),
            'corrections' => $balance->corrections,
            'positions' => $content === null ? [] : array_map(static fn (DocumentPosition $position): array => [
                'position' => $position->position,
                'kind' => $position->kind,
                'number' => $position->number,
                'name' => $position->name,
                'taxRate' => $position->taxRate,
                'quantity' => $position->quantity,
                'unitPrice' => $net ? $position->unitNet : $position->unitGross,
                'amount' => $position->cents($net) / 100,
                'openQuantity' => $balance->left[$position->position]['quantity'],
                'openAmount' => $balance->left[$position->position][$key] / 100,
            ], $content->positions),
        ];
    }

    private static function openAmount(InvoiceBalance $balance): ?float
    {
        return match (true) {
            $balance->covered => 0.0,
            $balance->content !== null => $balance->leftSum()[$balance->content->amountIsNet ? 'net' : 'gross'] / 100,
            $balance->corrections === [] => $balance->amountCents / 100,
            default => null,
        };
    }

    /**
     * Withdrawals that are not processed yet, with the quantities of the positions of each invoice that are still to be
     * corrected. Without positions and without words of the customer the whole order was withdrawn; words alone are only
     * shown.
     *
     * @param list<InvoiceBalance> $balances
     *
     * @return list<array<string, mixed>>
     */
    private function withdrawals(int $orderId, array $balances): array
    {
        $result = [];
        $returned = array_map(static fn (InvoiceBalance $balance): array => $balance->returned, $balances);
        // Oldest first: what was corrected since a withdrawal counts for the oldest one it can belong to
        foreach (array_reverse($this->withdrawals->forOrder($orderId)) as $withdrawal) {
            $quantities = [];
            foreach ($withdrawal['positions'] as $position) {
                if (\is_array($position)) {
                    $quantities[(int) ($position['id'] ?? 0)] = (int) ($position['quantity'] ?? 0);
                }
            }
            $everything = $quantities === [] && trim((string) $withdrawal['scope']) === '';
            $invoices = [];
            foreach ($balances as $index => $balance) {
                $positions = [];
                foreach ($balance->content->positions ?? [] as $position) {
                    if (!$position->isProduct()) {
                        continue;
                    }
                    $wanted = $everything ? $position->quantity : ($position->orderDetailId === null ? 0 : $quantities[$position->orderDetailId] ?? 0);
                    $wanted = self::outstanding($wanted, $position->position, $withdrawal, $returned[$index]);
                    $quantity = min($wanted, $balance->left[$position->position]['quantity']);
                    if ($quantity > 0) {
                        $positions[] = ['position' => $position->position, 'quantity' => $quantity];
                    }
                }
                $invoices[] = ['invoiceId' => $balance->invoiceId, 'positions' => $positions];
            }
            if ($withdrawal['processedAt'] === null) {
                $result[] = [
                    'id' => (int) $withdrawal['id'],
                    'receivedAt' => (string) $withdrawal['receivedAt'],
                    'scope' => (string) $withdrawal['scope'],
                    'everything' => $everything,
                    'invoices' => $invoices,
                ];
            }
        }

        return array_reverse($result);
    }

    /**
     * Quantity of a withdrawal without what was corrected from its receipt until it was marked as processed.
     *
     * @param array<string, mixed>                                        $withdrawal
     * @param list<array{createdAt: string, quantities: array<int, int>}> $returned   what counts here is taken out
     */
    private static function outstanding(int $wanted, int $position, array $withdrawal, array &$returned): int
    {
        foreach ($returned as &$correction) {
            if ($correction['createdAt'] < $withdrawal['receivedAt'] || ($withdrawal['processedAt'] !== null && $correction['createdAt'] > $withdrawal['processedAt'])) {
                continue;
            }
            $counted = min(max(0, $wanted), $correction['quantities'][$position] ?? 0);
            if ($counted > 0) {
                $wanted -= $counted;
                $correction['quantities'][$position] -= $counted;
            }
        }

        return $wanted;
    }
}
