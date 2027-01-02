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

use Nuevo5\Math\Rounding;
use Shopware\Bundle\CartBundle\CartPositionsMode;

/**
 * What an accounting document says: its positions and how they were calculated. Stored with the document
 * ({@see DocumentPositions}) and never changed, whatever happens to the order later.
 */
final class DocumentContent
{
    /**
     * Stored when the document was created
     */
    public const CREATED = 'created';

    /**
     * An invoice from before the positions were stored: taken from its order when the first part of it was corrected,
     * because the order still had exactly the amount of the invoice
     */
    public const DERIVED = 'derived';

    /**
     * @param int|null               $invoiceId       invoice that a cancellation or credit note corrects (s_order_documents.id)
     * @param bool                   $amountIsNet     the amount of the document is the net amount: tax-free orders and the
     *                                                option "net" of the document
     * @param bool                   $netPrices       prices of the order are net (s_order.net)
     * @param bool                   $taxFree         s_order.taxfree; the positions have no tax then
     * @param bool                   $proportionalTax discounts are split by tax rate (s_order.is_proportional_calculation)
     * @param list<DocumentPosition> $positions
     * @param DocumentParties|null   $parties         null for documents from before they were stored
     */
    public function __construct(
        public readonly array $positions,
        public readonly string $source = self::CREATED,
        public readonly ?int $invoiceId = null,
        public readonly bool $amountIsNet = false,
        public readonly bool $netPrices = false,
        public readonly bool $taxFree = false,
        public readonly bool $proportionalTax = false,
        public readonly string $currency = 'EUR',
        public readonly float $currencyFactor = 1.0,
        public readonly ?DocumentParties $parties = null,
    ) {
    }

    /**
     * From the positions and sums that Shopware_Models_Document_Order has for the document.
     *
     * @param list<array<mixed>> $positions processed positions
     * @param array<mixed>       $order     row of s_order
     * @param float              $net       net sum of the document
     * @param float              $gross     gross sum of the document
     */
    public static function capture(array $positions, array $order, float $net, float $gross, bool $amountIsNet, string $source = self::CREATED, ?DocumentParties $parties = null): self
    {
        $taxFree = !empty($order['taxfree']);
        $rows = [];
        $cents = [];
        $shipping = [];
        foreach ($positions as $position) {
            $quantity = (int) ($position['quantity'] ?? 0);
            if ($quantity === 0) {
                continue;
            }
            $kind = self::kind($position);
            $netCents = self::cents($position['amount_netto'] ?? 0);
            $grossCents = $taxFree ? $netCents : self::cents($position['amount'] ?? 0);
            $unitNet = (float) ($position['netto'] ?? 0);
            if ($kind === DocumentPosition::SHIPPING) {
                $shipping[] = \count($rows);
            }
            $taxId = (int) ($position['taxID'] ?? 0);
            $reference = $position['nuevo5InvoicePosition'] ?? null;
            $cents[] = ['net' => $netCents, 'gross' => $grossCents];
            $rows[] = new DocumentPosition(
                \count($rows) + 1,
                isset($position['id']) ? (int) $position['id'] : null,
                $reference === null ? null : (int) $reference,
                $kind,
                (int) ($position['modus'] ?? 0),
                (string) ($position['articleordernumber'] ?? ''),
                str_replace('&euro;', '€', (string) ($position['name'] ?? '')),
                $quantity,
                $unitNet,
                $taxFree ? $unitNet : (float) ($position['price'] ?? 0),
                $netCents,
                $grossCents,
                $taxFree ? 0.0 : (float) ($position['tax'] ?? 0),
                $taxId > 0 ? $taxId : (int) ($position['articleTaxID'] ?? 0),
                isset($position['voucher_type']) ? (string) $position['voucher_type'] : null,
            );
        }
        // Older orders have unrounded shipping costs per tax rate. The cent that is left over belongs to a part with tax:
        // without tax, net and gross are the same
        if ($shipping !== []) {
            $taxed = array_values(array_filter($shipping, static fn (int $index): bool => $rows[$index]->taxRate > 0));
            $last = $taxed !== [] ? $taxed[array_key_last($taxed)] : $shipping[array_key_last($shipping)];
            $rest = [
                'net' => self::cents($net) - array_sum(array_column($cents, 'net')),
                'gross' => self::cents($taxFree ? $net : $gross) - array_sum(array_column($cents, 'gross')),
            ];
            if ($taxed === [] && $rest['net'] !== $rest['gross']) {
                $rest = ['net' => 0, 'gross' => 0];
            }
            $limit = \count($shipping);
            $cents[$last] = [
                'net' => $cents[$last]['net'] + (abs($rest['net']) <= $limit ? $rest['net'] : 0),
                'gross' => $cents[$last]['gross'] + (abs($rest['gross']) <= $limit ? $rest['gross'] : 0),
            ];
        }

        return new self(
            array_map(static fn (DocumentPosition $row, array $amounts): DocumentPosition => $row->withCents($amounts['net'], $amounts['gross']), $rows, $cents),
            $source,
            null,
            $amountIsNet || $taxFree,
            !empty($order['net']),
            $taxFree,
            !empty($order['is_proportional_calculation']),
            strtoupper((string) ($order['currency'] ?? '')),
            (float) ($order['currencyFactor'] ?? 0),
            $parties,
        );
    }

    /**
     * For a cancellation or credit note: with the invoice it belongs to, and with the countries and the VAT ID of it.
     *
     * @param DocumentParties|null $parties null if they are not stored with the invoice: both are then read from the order
     */
    public function withInvoice(?int $invoiceId, ?DocumentParties $parties): self
    {
        return new self($this->positions, $this->source, $invoiceId, $this->amountIsNet, $this->netPrices, $this->taxFree, $this->proportionalTax, $this->currency, $this->currencyFactor, $parties);
    }

    /**
     * @param list<DocumentPosition> $positions
     */
    public function withPositions(array $positions, string $source = self::CREATED): self
    {
        return new self($positions, $source, $this->invoiceId, $this->amountIsNet, $this->netPrices, $this->taxFree, $this->proportionalTax, $this->currency, $this->currencyFactor, $this->parties);
    }

    /**
     * True if the amounts of positions are entered and compared as net amounts, as the document shows them.
     */
    public function countsNet(): bool
    {
        return $this->amountIsNet || $this->netPrices;
    }

    public function sum(bool $net): int
    {
        return array_sum(array_map(static fn (DocumentPosition $position): int => $position->cents($net), $this->positions));
    }

    /**
     * Amount of the document in cents, always as on the invoice (positive).
     */
    public function totalCents(): int
    {
        return $this->sum($this->amountIsNet);
    }

    /**
     * Key of the sum that the amount of the document is, for the sums of {@see CorrectionCalculator}: no more than this
     * is cancelled or credited. The other sum may be negative, e.g. with a large voucher without tax.
     *
     * @return 'net'|'gross'
     */
    public function totalKey(): string
    {
        return $this->amountIsNet ? 'net' : 'gross';
    }

    public function position(int $number): ?DocumentPosition
    {
        foreach ($this->positions as $position) {
            if ($position->position === $number) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Net amount and tax per tax rate in cents.
     *
     * @return list<array{rate: float, net: int, tax: int}>
     */
    public function taxes(): array
    {
        $taxes = [];
        foreach ($this->positions as $position) {
            $rate = number_format($position->taxRate, 2, '.', '');
            $taxes[$rate] ??= ['net' => 0, 'tax' => 0];
            $taxes[$rate]['net'] += $position->netCents;
            $taxes[$rate]['tax'] += $position->grossCents - $position->netCents;
        }
        ksort($taxes, \SORT_NUMERIC);

        return array_map(static fn (int|string $rate, array $tax): array => ['rate' => (float) $rate] + $tax, array_keys($taxes), array_values($taxes));
    }

    /**
     * Columns of s_nuevo5_document_contents without id, checksum and time.
     *
     * @return array<string, int|string|null>
     */
    public function toRow(): array
    {
        return [
            'source' => $this->source,
            'invoice_document_id' => $this->invoiceId,
            'amount_is_net' => (int) $this->amountIsNet,
            'net_prices' => (int) $this->netPrices,
            'tax_free' => (int) $this->taxFree,
            'proportional_tax' => (int) $this->proportionalTax,
            'currency' => $this->currency,
            'currency_factor' => sprintf('%.8F', $this->currencyFactor),
        ] + ($this->parties?->toRow() ?? []);
    }

    /**
     * @param array<string, mixed>   $row
     * @param list<DocumentPosition> $positions
     */
    public static function fromRow(array $row, array $positions): self
    {
        return new self(
            $positions,
            (string) $row['source'],
            $row['invoice_document_id'] === null ? null : (int) $row['invoice_document_id'],
            (bool) $row['amount_is_net'],
            (bool) $row['net_prices'],
            (bool) $row['tax_free'],
            (bool) $row['proportional_tax'],
            (string) $row['currency'],
            (float) $row['currency_factor'],
            DocumentParties::fromRow($row),
        );
    }

    /**
     * Over everything that is stored, with the id of the document. Values that older documents do not have count only if
     * they are set, so that their checksums stay valid.
     */
    public function checksum(int $documentId): string
    {
        $values = [$documentId, ...array_values($this->toRow())];
        foreach ($this->positions as $position) {
            $row = $position->toRow();
            if ($row['voucher_type'] === null) {
                unset($row['voucher_type']);
            }
            $values[] = array_values($row);
        }

        return hash('sha256', json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @param array<mixed> $position
     */
    private static function kind(array $position): string
    {
        if (isset($position['nuevo5Kind'])) {
            return (string) $position['nuevo5Kind'];
        }
        $modus = (int) ($position['modus'] ?? 0);
        // Shipping costs are added by Shopware_Models_Document_Order::processOrder() without the id of an order position
        if (!isset($position['id']) && $modus === 1) {
            return DocumentPosition::SHIPPING;
        }

        return match (true) {
            (float) ($position['amount_netto'] ?? 0) < 0 => DocumentPosition::DISCOUNT,
            \in_array($modus, [CartPositionsMode::VOUCHER, CartPositionsMode::CUSTOMER_GROUP_DISCOUNT, CartPositionsMode::PAYMENT_SURCHARGE_OR_DISCOUNT, CartPositionsMode::SWAG_BUNDLE_DISCOUNT], true) => DocumentPosition::SURCHARGE,
            default => DocumentPosition::PRODUCT,
        };
    }

    private static function cents(mixed $amount): int
    {
        return (int) Rounding::round((float) $amount * 100);
    }
}
