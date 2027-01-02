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

/**
 * A document of the shop (invoice, credit note, cancellation invoice) with the data the DATEV export needs. The
 * positions are processed as for the PDF and the e-invoice (Shopware_Models_Document_Order, shipping costs as
 * positions): "amount_netto" (net in the currency of the order, rounded per position), "tax" (rate), "modus", "taxID",
 * "articleTaxID", "articleordernumber", "name", "voucher_type" (type of the voucher as stored with the order, null if it
 * has none) and "shipping" (true for shipping costs). Documents whose positions were stored when they were created have
 * "amount" (gross), "position" (its number) and "invoicePosition" (position of the invoice that it corrects) as well, see
 * $storedPositions.
 */
final class DatevDocument
{
    public const TYPE_INVOICE = 'invoice';

    public const TYPE_CREDIT = 'credit';

    public const TYPE_CANCELLATION = 'cancellation';

    public const TYPES = [self::TYPE_INVOICE, self::TYPE_CREDIT, self::TYPE_CANCELLATION];

    /**
     * @param int                   $amountCents stored amount of the document (s_order_documents.amount), as a positive
     *                                           value
     * @param list<array<mixed>>    $positions
     * @param array<string, string> $address
     * @param list<DatevDocument>   $preceding
     */
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly string $number,
        public readonly DateTimeImmutable $date,
        public readonly int $amountCents,
        public readonly int $orderId,
        public readonly string $orderNumber,
        public readonly DateTimeImmutable $orderDate,
        public readonly int $customerId,
        public readonly string $customerNumber,
        public readonly string $customerGroup,
        public readonly string $customerName,
        public readonly string $billingCountry,
        public readonly string $shippingCountry,
        public readonly string $vatId,
        public readonly bool $taxFree,
        public readonly string $currency,
        public readonly float $currencyFactor,
        public readonly array $positions,
        public readonly string $baseCurrency = 'EUR',
        // Cancellation invoice with the number of the cancelled invoice (shops without the e-invoice, R3)
        public readonly bool $sharesInvoiceNumber = false,
        // Billing address for the customer master data: street, zipcode, city, email, company, firstname, lastname, paymentId
        public readonly array $address = [],
        // The positions are those of the document itself, with their gross amounts, not those of the order
        public readonly bool $storedPositions = false,
        // Number of the invoice that a cancellation or credit note corrects, as stored with the document
        public readonly string $referenceNumber = '',
        // Country whose tax the document has, as stored with it; '' if tax-free, null for documents from before it was stored
        public readonly ?string $taxCountry = null,
        // Only for cancellations and credit notes in a foreign currency: their invoice and its earlier corrections, oldest
        // first, so that the last part of a position takes what is left of its amount in EUR
        public readonly array $preceding = [],
    ) {
    }

    public function isCredit(): bool
    {
        return $this->type !== self::TYPE_INVOICE;
    }
}
