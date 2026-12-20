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

namespace Nuevo5\Components\EInvoice;

use DateTimeImmutable;

/**
 * Data of one e-invoice according to EN 16931, independent of the syntax. Built by OrderInvoiceMapper from a
 * document of the shop, written by CiiWriter.
 */
final class Invoice
{
    /**
     * XRechnung 3.0 in CII syntax (German CIUS of EN 16931), required by public buyers
     */
    public const FORMAT_XRECHNUNG = 'xrechnung';

    /**
     * EN 16931 in CII syntax without a CIUS; the same XML as the profile EN 16931 (Comfort) of ZUGFeRD/Factur-X
     */
    public const FORMAT_EN16931 = 'en16931';

    public const FORMATS = [self::FORMAT_XRECHNUNG, self::FORMAT_EN16931];

    /**
     * UNTDID 1001: commercial invoice
     */
    public const TYPE_INVOICE = '380';

    /**
     * UNTDID 1001: credit note
     */
    public const TYPE_CREDIT_NOTE = '381';

    /**
     * @param list<InvoiceLine>       $lines
     * @param list<DocumentAllowance> $allowances
     * @param array<string, string>   $exemptionReasons BT-120 per VAT category
     */
    public function __construct(
        public readonly string $format,
        public readonly string $typeCode,
        // BT-1
        public readonly string $number,
        // BT-2
        public readonly DateTimeImmutable $issueDate,
        // BT-5
        public readonly string $currency,
        public readonly Party $seller,
        public readonly Party $buyer,
        public readonly array $lines,
        public readonly array $allowances = [],
        public readonly array $exemptionReasons = [],
        // BT-9
        public readonly ?DateTimeImmutable $dueDate = null,
        // BT-72
        public readonly ?DateTimeImmutable $deliveryDate = null,
        // BT-10: Leitweg-ID of public buyers or another reference of the buyer
        public readonly string $buyerReference = '',
        // BT-14: order number of the shop
        public readonly string $orderReference = '',
        // BT-25 / BT-26 for credit notes
        public readonly string $precedingInvoiceNumber = '',
        public readonly ?DateTimeImmutable $precedingInvoiceDate = null,
        // BG-13: deliver-to address
        public readonly ?Party $deliverTo = null,
        // BT-84, BT-86, BT-85: account of the seller for credit transfers (payment means 30 and 58)
        public readonly string $iban = '',
        public readonly string $bic = '',
        public readonly string $accountName = '',
        // BT-83
        public readonly string $paymentReference = '',
        // BT-22
        public readonly string $note = '',
        // Amount the buyer has to pay according to the shop, in cents. If it differs from the total calculated
        // according to EN 16931 (rounding per VAT rate instead of per position), the difference is given as
        // rounding amount (BT-114), so the amount due (BT-115) matches the PDF.
        public readonly ?int $expectedPayableCents = null,
        // BT-6: VAT accounting currency, if it differs from the invoice currency (BT-5); in the shop always EUR
        public readonly string $taxCurrency = '',
        // Amounts in the invoice currency = amounts in the VAT accounting currency * factor (s_order.currencyFactor).
        // BT-111 = BT-110 / factor. 0 if the factor is unknown (the invoice cannot be written then).
        public readonly float $taxCurrencyFactor = 0.0,
        // BT-113: amount already paid, in cents (orders with payment status "completely paid")
        public readonly int $paidCents = 0,
        // Cancellation invoice (Stornorechnung) of the shop: written as credit note (381) and needs the invoice it
        // cancels (BT-25)
        public readonly bool $cancellation = false,
        // BG-16: payment means type code (BT-81) and, for SEPA direct debit, the data of BG-19
        public readonly PaymentMeans $paymentMeans = new PaymentMeans(),
    ) {
    }
}
