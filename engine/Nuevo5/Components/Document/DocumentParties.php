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

namespace Nuevo5\Components\Document;

/**
 * Addresses, countries and VAT ID of an accounting document as they were when it was created. Stored with it, so that bookings,
 * e-invoice and the measurement of the OSS threshold do not change with the addresses of the order. A cancellation or
 * credit note has those of its invoice.
 */
final class DocumentParties
{
    /**
     * @param string $billingCountry  ISO code of the billing address, '' if it is not known
     * @param string $shippingCountry ISO code of the shipping address, otherwise of the billing address
     * @param string $taxCountry      country whose tax the document has: the one of the delivery if the shop charges its
     *                                tax (OSS), otherwise the one of the seller; '' for tax-free documents
     * @param string $vatId           VAT ID of the customer as printed on the document
     * @param DocumentAddress|null $billingAddress  null for documents from before the addresses were stored: the one of
     *                                              the order applies
     * @param DocumentAddress|null $shippingAddress same
     */
    public function __construct(
        public readonly string $billingCountry,
        public readonly string $shippingCountry,
        public readonly string $taxCountry,
        public readonly string $vatId,
        public readonly ?DocumentAddress $billingAddress = null,
        public readonly ?DocumentAddress $shippingAddress = null,
    ) {
    }

    /**
     * Columns of s_nuevo5_document_contents. Without the addresses if there are none: the checksums of older documents
     * were calculated without them.
     *
     * @return array<string, string>
     */
    public function toRow(): array
    {
        return [
            'billing_country' => $this->billingCountry,
            'shipping_country' => $this->shippingCountry,
            'tax_country' => $this->taxCountry,
            'vat_id' => $this->vatId,
        ] + array_filter([
            'billing_address' => $this->billingAddress?->toJson(),
            'shipping_address' => $this->shippingAddress?->toJson(),
        ], static fn (?string $address): bool => $address !== null);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return self|null null for documents from before these values were stored
     */
    public static function fromRow(array $row): ?self
    {
        return !isset($row['billing_country']) ? null : new self(
            (string) $row['billing_country'],
            (string) ($row['shipping_country'] ?? ''),
            (string) ($row['tax_country'] ?? ''),
            (string) ($row['vat_id'] ?? ''),
            DocumentAddress::fromJson($row['billing_address'] ?? null),
            DocumentAddress::fromJson($row['shipping_address'] ?? null),
        );
    }
}
