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

/**
 * A position of an accounting document as it was when the document was created. Amounts in cents of the currency of the
 * document, with the sign they have on the invoice: a discount is negative, also on a cancellation.
 */
final class DocumentPosition
{
    public const PRODUCT = 'product';

    /**
     * Voucher, discount
     */
    public const DISCOUNT = 'discount';

    public const SURCHARGE = 'surcharge';

    public const SHIPPING = 'shipping';

    /**
     * @param int         $position        number of the position in the document, from 1
     * @param int|null    $orderDetailId   s_order_details.id, null for shipping costs; the position of the order may be gone
     * @param int|null    $invoicePosition number of the position of the invoice that a cancellation or credit note corrects
     * @param int         $modus           s_order_details.modus
     * @param string|null $voucherType     s_order_details.voucher_type ({@see \Nuevo5\Components\Voucher\VoucherType})
     */
    public function __construct(
        public readonly int $position,
        public readonly ?int $orderDetailId,
        public readonly ?int $invoicePosition,
        public readonly string $kind,
        public readonly int $modus,
        public readonly string $number,
        public readonly string $name,
        public readonly int $quantity,
        public readonly float $unitNet,
        public readonly float $unitGross,
        public readonly int $netCents,
        public readonly int $grossCents,
        public readonly float $taxRate,
        public readonly int $taxId,
        public readonly ?string $voucherType = null,
    ) {
    }

    public function cents(bool $net): int
    {
        return $net ? $this->netCents : $this->grossCents;
    }

    /**
     * True if it is returned by the piece; discounts, surcharges and shipping costs are returned by their amount.
     */
    public function isProduct(): bool
    {
        return $this->kind === self::PRODUCT;
    }

    /**
     * The same position with the given share of it, as position of a correction.
     */
    public function part(int $position, int $quantity, int $netCents, int $grossCents): self
    {
        return new self(
            $position,
            $this->orderDetailId,
            $this->position,
            $this->kind,
            $this->modus,
            $this->number,
            $this->name,
            $this->isProduct() ? $quantity : 1,
            $this->isProduct() ? $this->unitNet : $netCents / 100,
            $this->isProduct() ? $this->unitGross : $grossCents / 100,
            $netCents,
            $grossCents,
            $this->taxRate,
            $this->taxId,
            $this->voucherType,
        );
    }

    /**
     * The price of shipping costs is their amount; older orders have it unrounded.
     */
    public function withCents(int $netCents, int $grossCents): self
    {
        return new self(
            $this->position,
            $this->orderDetailId,
            $this->invoicePosition,
            $this->kind,
            $this->modus,
            $this->number,
            $this->name,
            $this->quantity,
            $this->kind === self::SHIPPING ? $netCents / 100 : $this->unitNet,
            $this->kind === self::SHIPPING ? $grossCents / 100 : $this->unitGross,
            $netCents,
            $grossCents,
            $this->taxRate,
            $this->taxId,
            $this->voucherType,
        );
    }

    public function withInvoicePosition(int $invoicePosition): self
    {
        return new self(
            $this->position,
            $this->orderDetailId,
            $invoicePosition,
            $this->kind,
            $this->modus,
            $this->number,
            $this->name,
            $this->quantity,
            $this->unitNet,
            $this->unitGross,
            $this->netCents,
            $this->grossCents,
            $this->taxRate,
            $this->taxId,
            $this->voucherType,
        );
    }

    /**
     * Columns of s_nuevo5_document_positions without the id of the document.
     *
     * @return array<string, int|string|null>
     */
    public function toRow(): array
    {
        return [
            'position' => $this->position,
            'order_detail_id' => $this->orderDetailId,
            'invoice_position' => $this->invoicePosition,
            'kind' => $this->kind,
            'modus' => $this->modus,
            'number' => $this->number,
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unit_net' => sprintf('%.6F', $this->unitNet),
            'unit_gross' => sprintf('%.6F', $this->unitGross),
            'amount_net' => self::decimal($this->netCents),
            'amount_gross' => self::decimal($this->grossCents),
            'tax_rate' => sprintf('%.3F', $this->taxRate),
            'tax_id' => $this->taxId,
            'voucher_type' => $this->voucherType,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['position'],
            $row['order_detail_id'] === null ? null : (int) $row['order_detail_id'],
            $row['invoice_position'] === null ? null : (int) $row['invoice_position'],
            (string) $row['kind'],
            (int) $row['modus'],
            (string) $row['number'],
            (string) $row['name'],
            (int) $row['quantity'],
            (float) $row['unit_net'],
            (float) $row['unit_gross'],
            (int) round((float) $row['amount_net'] * 100),
            (int) round((float) $row['amount_gross'] * 100),
            (float) $row['tax_rate'],
            (int) $row['tax_id'],
            $row['voucher_type'] === null ? null : (string) $row['voucher_type'],
        );
    }

    /**
     * For Shopware_Models_Document_Order::$_positions, merged over the position of the order if it still exists.
     *
     * @return array<string, mixed>
     */
    public function toModel(): array
    {
        return [
            'articleordernumber' => $this->number,
            'name' => str_replace('€', '&euro;', $this->name),
            'quantity' => $this->quantity,
            'modus' => $this->modus,
            'price' => $this->unitGross,
            'netto' => $this->unitNet,
            'amount' => $this->grossCents / 100,
            'amount_netto' => $this->netCents / 100,
            'tax' => $this->taxRate,
            'tax_rate' => $this->taxRate,
            'taxID' => $this->taxId,
            'voucher_type' => $this->voucherType,
            'nuevo5Kind' => $this->kind,
            'nuevo5InvoicePosition' => $this->invoicePosition,
        ];
    }

    private static function decimal(int $cents): string
    {
        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv(abs($cents), 100), abs($cents) % 100);
    }
}
