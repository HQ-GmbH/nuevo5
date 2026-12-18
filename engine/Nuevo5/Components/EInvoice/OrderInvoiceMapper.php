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

use ArrayAccess;
use DateInterval;
use DateTimeImmutable;
use Exception;
use Nuevo5\Math\Rounding;

/**
 * Maps the data of a shop document (invoice or credit note, as prepared by Shopware_Models_Document_Order) to an
 * e-invoice. Works on plain arrays, so it can be tested without a database.
 *
 * - Positions with a positive or zero net amount become invoice lines; negative positions (vouchers, discounts)
 *   become document level allowances, because line prices must not be negative (BR-27).
 * - Line net amounts are the rounded amounts of the shop (amount_netto), so lines match the PDF. VAT is calculated
 *   per rate as EN 16931 requires; a difference to the total of the shop is given as rounding amount (BT-114).
 * - VAT category: S for taxed positions, Z for 0 %; tax-free orders become K (EU country with VAT ID, intra-community
 *   supply), G (country outside the EU, export) or E (same country as the seller, exempt), each with the exemption
 *   reason from the settings.
 */
class OrderInvoiceMapper
{
    /**
     * EU member states (ISO 3166-1 alpha-2)
     */
    public const EU_COUNTRIES = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU',
        'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
    ];

    /**
     * @param array<mixed>        $order     row of s_order (with "taxfree", "invoice_amount", "ordernumber", ...)
     * @param list<array<mixed>>  $positions processed positions of Shopware_Models_Document_Order
     * @param array<mixed>        $billing   billing address with "country" => ["countryiso" => ...]
     * @param array<mixed>|null   $shipping  shipping address, same structure
     * @param array<mixed>        $customer  row of s_user ("email", "customernumber")
     * @param array<mixed>        $document  "typeKey", "number", "date" and optionally "deliveryDate", "comment",
     *                                       "shippingIncluded", "precedingInvoiceNumber", "precedingInvoiceDate",
     *                                       "buyerReference"
     */
    public function map(
        array $order,
        array $positions,
        array $billing,
        ?array $shipping,
        array $customer,
        array $document,
        EInvoiceSettings $settings
    ): Invoice {
        $buyerCountry = self::countryIso($billing);
        [$category, $exemptionReasons] = $this->taxFreeCategory((bool) ($order['taxfree'] ?? false), $buyerCountry, $settings);

        $lines = [];
        $allowances = [];
        foreach ($positions as $position) {
            $quantity = (float) ($position['quantity'] ?? 0);
            if ($quantity === 0.0) {
                continue;
            }
            $rate = $category === null ? (float) ($position['tax'] ?? 0) : 0.0;
            $lineCategory = $category ?? ($rate > 0 ? TaxCategory::STANDARD : TaxCategory::ZERO);
            $netCents = self::cents((float) ($position['amount_netto'] ?? 0));
            $name = self::text($position['name'] ?? '');

            if ($netCents < 0) {
                $allowances[] = new DocumentAllowance($name !== '' ? $name : 'Rabatt', -$netCents, $lineCategory, $rate);
                continue;
            }

            $lines[] = new InvoiceLine(
                $name,
                $quantity,
                max(0.0, round((float) ($position['netto'] ?? 0), 4)),
                $netCents,
                $lineCategory,
                $rate,
                self::text($position['articleordernumber'] ?? '')
            );
        }

        $shippingCosts = (float) ($order['invoice_shipping'] ?? 0);
        if (!($document['shippingIncluded'] ?? true) && $shippingCosts > 0) {
            $taxFree = $category !== null;
            $net = $taxFree ? $shippingCosts : (float) ($order['invoice_shipping_net'] ?? 0);
            $rate = $taxFree || $net === 0.0 ? 0.0 : (float) ($order['invoice_shipping_tax_rate'] ?? round(($shippingCosts / $net - 1) * 100, 2));
            $lines[] = new InvoiceLine(
                'Versandkosten',
                1.0,
                round($net, 4),
                self::cents($net),
                $category ?? ($rate > 0 ? TaxCategory::STANDARD : TaxCategory::ZERO),
                $rate
            );
        }

        $usedCategories = [];
        foreach ([...$lines, ...$allowances] as $item) {
            $usedCategories[$item->taxCategory] = true;
        }
        $exemptionReasons = array_intersect_key($exemptionReasons, $usedCategories);

        $issueDate = self::date($document['date'] ?? '') ?? new DateTimeImmutable('today');
        $deliveryDate = self::date($document['deliveryDate'] ?? '') ?? $issueDate;
        $buyerReference = trim((string) ($document['buyerReference'] ?? ''));
        $orderNumber = self::text($order['ordernumber'] ?? '');
        $creditNote = \in_array($document['typeKey'] ?? '', ['credit', 'cancellation'], true);

        $seller = new Party(
            name: $settings->sellerName,
            street: $settings->sellerStreet,
            postcode: $settings->sellerPostcode,
            city: $settings->sellerCity,
            countryCode: $settings->sellerCountry,
            vatId: $settings->sellerVatId,
            taxNumber: $settings->sellerTaxNumber,
            email: $settings->sellerEmail !== '' ? $settings->sellerEmail : $settings->contactEmail,
            contactName: $settings->contactName,
            phone: $settings->contactPhone,
            contactEmail: $settings->contactEmail,
        );

        return new Invoice(
            format: $buyerReference !== '' ? Invoice::FORMAT_XRECHNUNG : $settings->format,
            typeCode: $creditNote ? Invoice::TYPE_CREDIT_NOTE : Invoice::TYPE_INVOICE,
            number: self::text($document['number'] ?? ''),
            issueDate: $issueDate,
            currency: strtoupper(self::text($order['currency'] ?? 'EUR')),
            seller: $seller,
            buyer: $this->party($billing, $customer, true),
            lines: $lines,
            allowances: $allowances,
            exemptionReasons: $exemptionReasons,
            dueDate: $issueDate->add(new DateInterval(sprintf('P%dD', $settings->paymentDays))),
            deliveryDate: $deliveryDate,
            buyerReference: $buyerReference !== '' ? $buyerReference : $orderNumber,
            orderReference: $orderNumber,
            precedingInvoiceNumber: $creditNote ? self::text($document['precedingInvoiceNumber'] ?? '') : '',
            precedingInvoiceDate: $creditNote ? self::date($document['precedingInvoiceDate'] ?? '') : null,
            deliverTo: $shipping !== null && self::countryIso($shipping) !== '' ? $this->party($shipping, [], false) : null,
            iban: $settings->iban,
            bic: $settings->bic,
            accountName: $settings->accountName !== '' ? $settings->accountName : $settings->sellerName,
            paymentReference: $creditNote ? '' : self::text($document['number'] ?? ''),
            note: self::text($document['comment'] ?? ''),
            expectedPayableCents: abs(self::cents((float) ($order['invoice_amount'] ?? 0))),
        );
    }

    /**
     * Whether the e-invoice is written for this customer: always with a buyer reference (Leitweg-ID), otherwise
     * for companies (billing address with company name), or for all customers if the setting says so.
     *
     * @param array<mixed> $billing
     */
    public static function isBusinessCustomer(array $billing, string $buyerReference): bool
    {
        return $buyerReference !== '' || trim((string) ($billing['company'] ?? '')) !== '';
    }

    /**
     * @param array<mixed> $address
     */
    public static function countryIso(array $address): string
    {
        $country = $address['country'] ?? null;
        if (\is_array($country) || $country instanceof ArrayAccess) {
            return strtoupper(trim((string) ($country['countryiso'] ?? '')));
        }

        return strtoupper(trim((string) ($address['countryiso'] ?? '')));
    }

    /**
     * @return array{0: ?string, 1: array<string, string>} category for all positions of a tax-free order (null if
     *                                                     the order is taxed) and the exemption reasons
     */
    private function taxFreeCategory(bool $taxFree, string $buyerCountry, EInvoiceSettings $settings): array
    {
        $reasons = [
            TaxCategory::INTRA_COMMUNITY => $settings->reasonIntraCommunity,
            TaxCategory::EXPORT => $settings->reasonExport,
            TaxCategory::EXEMPT => $settings->reasonExempt,
        ];
        if (!$taxFree) {
            return [null, $reasons];
        }
        if ($buyerCountry === $settings->sellerCountry) {
            return [TaxCategory::EXEMPT, $reasons];
        }
        if (\in_array($buyerCountry, self::EU_COUNTRIES, true)) {
            return [TaxCategory::INTRA_COMMUNITY, $reasons];
        }

        return [TaxCategory::EXPORT, $reasons];
    }

    /**
     * @param array<mixed> $address
     * @param array<mixed> $customer
     */
    private function party(array $address, array $customer, bool $buyer): Party
    {
        $company = self::text($address['company'] ?? '');
        $person = trim(self::text($address['firstname'] ?? '') . ' ' . self::text($address['lastname'] ?? ''));
        $department = self::text($address['department'] ?? '');
        $additional = self::text($address['additional_address_line1'] ?? $address['additionalAddressLine1'] ?? '');

        return new Party(
            name: $company !== '' ? $company : $person,
            street: self::text($address['street'] ?? ''),
            postcode: self::text($address['zipcode'] ?? ''),
            city: self::text($address['city'] ?? ''),
            countryCode: self::countryIso($address),
            vatId: $buyer ? strtoupper(str_replace(' ', '', self::text($address['ustid'] ?? ''))) : '',
            email: $buyer ? self::text($customer['email'] ?? '') : '',
            contactName: $buyer && $company !== '' ? $person : '',
            id: $buyer ? self::text($customer['customernumber'] ?? '') : '',
            addressLine2: $department !== '' ? $department : $additional,
        );
    }

    private static function cents(float $amount): int
    {
        return (int) Rounding::round($amount * 100);
    }

    private static function text(mixed $value): string
    {
        if (!\is_scalar($value)) {
            return '';
        }
        $text = html_entity_decode(strip_tags((string) $value), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->setTime(0, 0);
        }
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        foreach (['!d.m.Y', '!Y-m-d', '!Y-m-d H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false) {
                return $date;
            }
        }
        try {
            return (new DateTimeImmutable($value))->setTime(0, 0);
        } catch (Exception) {
            return null;
        }
    }
}
