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
 * Settings of the e-invoice (Basic settings > Shop settings > E-Rechnung, migrations 3090 and 3095), per shop.
 */
final class EInvoiceSettings
{
    /**
     * Values of "reverseChargeTaxFree": which tax-free orders are invoiced with category AE (reverse charge,
     * section 13b UStG) instead of E (country of the seller) or K (other EU countries)
     */
    public const REVERSE_CHARGE_OFF = 'off';

    public const REVERSE_CHARGE_DOMESTIC = 'domestic';

    public const REVERSE_CHARGE_EU = 'eu';

    public const REVERSE_CHARGE_ALL = 'all';

    public const REVERSE_CHARGE_MODES = [self::REVERSE_CHARGE_OFF, self::REVERSE_CHARGE_DOMESTIC, self::REVERSE_CHARGE_EU, self::REVERSE_CHARGE_ALL];

    /**
     * Payment means type code (BT-81) by technical name of the payment method (s_core_paymentmeans.name): default of
     * the setting "nuevo5EInvoicePaymentMeans" for the payment methods of the core. Other payment methods get
     * PaymentMeans::SEPA_CREDIT_TRANSFER, as all invoices before 20.12.2026.
     */
    public const DEFAULT_PAYMENT_MEANS = [
        'prepayment' => PaymentMeans::SEPA_CREDIT_TRANSFER,
        'invoice' => PaymentMeans::SEPA_CREDIT_TRANSFER,
        'sepa' => PaymentMeans::SEPA_DIRECT_DEBIT,
        'debit' => PaymentMeans::SEPA_DIRECT_DEBIT,
        'cash' => PaymentMeans::IN_CASH,
    ];

    /**
     * Setting of the core plugin PaymentMethods (SEPA): creditor identifier, used for BT-90 if the e-invoice setting
     * "nuevo5EInvoiceCreditorId" is empty
     */
    public const SEPA_CREDITOR_ID_ELEMENT = 'sepaSellerId';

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
        'zugferdPdf' => 'nuevo5EInvoiceZugferdPdf',
        'reverseChargeTaxIds' => 'nuevo5EInvoiceReverseChargeTaxIds',
        'reverseChargeTaxFree' => 'nuevo5EInvoiceReverseChargeTaxFree',
        'reasonReverseCharge' => 'nuevo5EInvoiceReasonReverseCharge',
        'paymentMeansCodes' => 'nuevo5EInvoicePaymentMeans',
        'creditorId' => 'nuevo5EInvoiceCreditorId',
    ];

    /**
     * @param list<int>             $reverseChargeTaxIds
     * @param array<string, string> $paymentMeansCodes   payment means type code (BT-81) by name of the payment method
     */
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
        // Embed the XML (profile EN 16931) into the PDF of the document (ZUGFeRD/Factur-X, PDF/A-3)
        public readonly bool $zugferdPdf = false,
        // Taxes (s_core_tax.id) whose positions are invoiced with category AE (reverse charge); empty: none
        public readonly array $reverseChargeTaxIds = [],
        public readonly string $reverseChargeTaxFree = self::REVERSE_CHARGE_OFF,
        // BT-120 for category AE; section 14a (5) UStG requires "Steuerschuldnerschaft des Leistungsempfängers"
        public readonly string $reasonReverseCharge = '',
        public readonly array $paymentMeansCodes = self::DEFAULT_PAYMENT_MEANS,
        // BT-90 for SEPA direct debit: SEPA creditor identifier (Gläubiger-Identifikationsnummer)
        public readonly string $creditorId = '',
    ) {
    }

    /**
     * Payment means type code (BT-81) for a payment method (s_core_paymentmeans.name); SEPA credit transfer (58) if
     * the setting does not name the payment method.
     */
    public function paymentMeansCode(string $paymentName): string
    {
        return $this->paymentMeansCodes[trim($paymentName)] ?? PaymentMeans::SEPA_CREDIT_TRANSFER;
    }

    /**
     * Parses the setting "nuevo5EInvoicePaymentMeans": one payment method per line as "name=code", e.g. "sepa=59".
     * Empty lines and lines starting with # are ignored, as are lines without "=" or without name or code. Codes are
     * taken as they are (upper case); unsupported codes are reported by the InvoiceChecker, not dropped silently.
     *
     * @return array<string, string>
     */
    public static function parsePaymentMeans(string $text): array
    {
        $codes = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$name, $code] = array_map('trim', explode('=', $line, 2));
            $code = strtoupper($code);
            if ($name !== '' && $code !== '') {
                $codes[$name] = $code;
            }
        }

        return $codes;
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
        $reverseChargeTaxFree = $text('reverseChargeTaxFree');
        $taxIds = $values[self::ELEMENTS['reverseChargeTaxIds']] ?? [];
        if (\is_scalar($taxIds)) {
            $taxIds = explode(',', (string) $taxIds);
        }
        $taxIds = \is_array($taxIds) ? $taxIds : [];
        $taxIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => \is_scalar($id) ? (int) trim((string) $id) : 0, $taxIds),
            static fn (int $id): bool => $id > 0
        )));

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
            zugferdPdf: (bool) ($values[self::ELEMENTS['zugferdPdf']] ?? false),
            reverseChargeTaxIds: $taxIds,
            reverseChargeTaxFree: \in_array($reverseChargeTaxFree, self::REVERSE_CHARGE_MODES, true) ? $reverseChargeTaxFree : self::REVERSE_CHARGE_OFF,
            reasonReverseCharge: $text('reasonReverseCharge'),
            // Not configured at all (e.g. before migration 3165): the defaults; configured but empty: no assignment
            paymentMeansCodes: \is_scalar($values[self::ELEMENTS['paymentMeansCodes']] ?? null)
                ? self::parsePaymentMeans((string) $values[self::ELEMENTS['paymentMeansCodes']])
                : self::DEFAULT_PAYMENT_MEANS,
            creditorId: strtoupper(str_replace(' ', '', $text('creditorId') !== ''
                ? $text('creditorId')
                : (\is_scalar($values[self::SEPA_CREDITOR_ID_ELEMENT] ?? null) ? trim((string) $values[self::SEPA_CREDITOR_ID_ELEMENT]) : ''))),
        );
    }
}
