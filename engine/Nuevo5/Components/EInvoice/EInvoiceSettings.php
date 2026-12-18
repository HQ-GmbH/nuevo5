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

/**
 * Settings of the e-invoice (Basic settings > Shop settings > E-Rechnung, migration 3030), per shop.
 */
final class EInvoiceSettings
{
    /**
     * Names of the settings in s_core_config_elements, by property.
     */
    public const ELEMENTS = [
        'active' => 'nuevo5EInvoiceActive',
        'format' => 'nuevo5EInvoiceFormat',
        'companiesOnly' => 'nuevo5EInvoiceCompaniesOnly',
        'sellerName' => 'nuevo5EInvoiceSellerName',
        'sellerStreet' => 'nuevo5EInvoiceSellerStreet',
        'sellerPostcode' => 'nuevo5EInvoiceSellerPostcode',
        'sellerCity' => 'nuevo5EInvoiceSellerCity',
        'sellerCountry' => 'nuevo5EInvoiceSellerCountry',
        'sellerVatId' => 'nuevo5EInvoiceSellerVatId',
        'sellerTaxNumber' => 'nuevo5EInvoiceSellerTaxNumber',
        'sellerEmail' => 'nuevo5EInvoiceSellerEmail',
        'contactName' => 'nuevo5EInvoiceContactName',
        'contactPhone' => 'nuevo5EInvoiceContactPhone',
        'contactEmail' => 'nuevo5EInvoiceContactEmail',
        'iban' => 'nuevo5EInvoiceIban',
        'bic' => 'nuevo5EInvoiceBic',
        'accountName' => 'nuevo5EInvoiceAccountName',
        'paymentDays' => 'nuevo5EInvoicePaymentDays',
        'reasonIntraCommunity' => 'nuevo5EInvoiceReasonIntraCommunity',
        'reasonExport' => 'nuevo5EInvoiceReasonExport',
        'reasonExempt' => 'nuevo5EInvoiceReasonExempt',
    ];

    public function __construct(
        public readonly bool $active = false,
        public readonly string $format = Invoice::FORMAT_XRECHNUNG,
        public readonly bool $companiesOnly = true,
        public readonly string $sellerName = '',
        public readonly string $sellerStreet = '',
        public readonly string $sellerPostcode = '',
        public readonly string $sellerCity = '',
        public readonly string $sellerCountry = 'DE',
        public readonly string $sellerVatId = '',
        public readonly string $sellerTaxNumber = '',
        public readonly string $sellerEmail = '',
        public readonly string $contactName = '',
        public readonly string $contactPhone = '',
        public readonly string $contactEmail = '',
        public readonly string $iban = '',
        public readonly string $bic = '',
        public readonly string $accountName = '',
        public readonly int $paymentDays = 14,
        public readonly string $reasonIntraCommunity = '',
        public readonly string $reasonExport = '',
        public readonly string $reasonExempt = '',
    ) {
    }

    /**
     * @param array<string, mixed> $values unserialised values by element name
     */
    public static function fromConfig(array $values): self
    {
        $text = static fn (string $property): string => \is_scalar($values[self::ELEMENTS[$property]] ?? null)
            ? trim((string) $values[self::ELEMENTS[$property]])
            : '';
        $format = $text('format');

        return new self(
            active: (bool) ($values[self::ELEMENTS['active']] ?? false),
            format: \in_array($format, Invoice::FORMATS, true) ? $format : Invoice::FORMAT_XRECHNUNG,
            companiesOnly: (bool) ($values[self::ELEMENTS['companiesOnly']] ?? true),
            sellerName: $text('sellerName'),
            sellerStreet: $text('sellerStreet'),
            sellerPostcode: $text('sellerPostcode'),
            sellerCity: $text('sellerCity'),
            sellerCountry: strtoupper($text('sellerCountry')),
            sellerVatId: strtoupper(str_replace(' ', '', $text('sellerVatId'))),
            sellerTaxNumber: $text('sellerTaxNumber'),
            sellerEmail: $text('sellerEmail'),
            contactName: $text('contactName'),
            contactPhone: $text('contactPhone'),
            contactEmail: $text('contactEmail'),
            iban: strtoupper(str_replace(' ', '', $text('iban'))),
            bic: strtoupper(str_replace(' ', '', $text('bic'))),
            accountName: $text('accountName'),
            paymentDays: max(0, (int) $text('paymentDays')),
            reasonIntraCommunity: $text('reasonIntraCommunity'),
            reasonExport: $text('reasonExport'),
            reasonExempt: $text('reasonExempt'),
        );
    }
}
