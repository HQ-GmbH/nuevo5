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
 * Maps the data of a shop document (invoice, credit note or cancellation invoice, as prepared by Shopware_Models_Document_Order) to an
 * e-invoice. Works on plain arrays, so it can be tested without a database.
 *
 * - Positions with a positive or zero net amount become invoice lines; negative positions (vouchers, discounts)
 *   become document level allowances, because line prices must not be negative (BR-27).
 * - Line net amounts are the rounded amounts of the shop (amount_netto), so lines match the PDF. VAT per rate
 *   is the sum of the tax of its positions as on the PDF; without it, it is calculated from the taxable amount. A
 *   difference to the total of the shop is given as rounding amount (BT-114).
 * - VAT category: S for taxed positions, Z for 0 %; tax-free orders become K (EU country with VAT ID, intra-community
 *   supply), G (country outside the EU, export) or E (same country as the seller, exempt), each with the exemption
 *   reason from the settings.
 * - Reverse charge (AE, section 13b UStG) only with the settings: positions whose tax is selected in
 *   "reverseChargeTaxIds", and tax-free orders in the country of the seller and/or other EU countries according to
 *   "reverseChargeTaxFree". Without these settings nothing changes. usesReverseCharge() makes the same decision for
 *   the notice on the PDF.
 * - Credit notes and cancellation invoices (Stornorechnung) are credit notes (381) with positive amounts and refer to
 *   their invoice (BT-25, BT-26). They may have only parts of its positions.
 * - Orders in another currency than EUR: VAT total also in EUR (BT-6, BT-111) with the currency factor stored at the
 *   order (s_order.currencyFactor, relative to the default currency of the shop, which must be EUR).
 * - Invoices of orders with the payment status "completely paid": the total is given as paid (BT-113), the amount
 *   due is 0.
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
     * VAT accounting currency (BT-6) for invoices in other currencies: the tax amount is also stated in euro
     */
    public const TAX_CURRENCY = 'EUR';

    /**
     * s_core_states: payment status "completely paid"
     */
    public const PAYMENT_STATUS_COMPLETELY_PAID = 12;

    /**
     * @param array<mixed>       $order     row of s_order (with "taxfree", "invoice_amount", "ordernumber", ...) and
     *                                      "shippingTaxes" (shipping costs per tax rate as stored with the order)
     * @param list<array<mixed>> $positions processed positions of Shopware_Models_Document_Order
     * @param array<mixed>       $billing   billing address with "country" => ["countryiso" => ...]
     * @param array<mixed>|null  $shipping  shipping address, same structure
     * @param array<mixed>       $customer  row of s_user ("email", "customernumber")
     * @param array<mixed>       $document  "typeKey", "number", "date" and optionally "amount" (amount of the document,
     *                                      default: the one of the order), "deliveryDate", "comment",
     *                                      "shippingIncluded", "precedingInvoiceNumber", "precedingInvoiceDate",
     *                                      "buyerReference", "baseCurrency" (default currency of the shop, the
     *                                      reference of s_order.currencyFactor; default EUR), "paymentMeans"
     *                                      (PaymentMeans from PaymentMeansResolver; default SEPA credit transfer)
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
        $exemptionReasons[TaxCategory::REVERSE_CHARGE] = $settings->reasonReverseCharge;

        $lines = [];
        $allowances = [];
        foreach ($positions as $position) {
            $quantity = (float) ($position['quantity'] ?? 0);
            if ($quantity === 0.0) {
                continue;
            }
            $rate = $category === null ? (float) ($position['tax'] ?? 0) : 0.0;
            $lineCategory = self::positionCategory($category, $position, $rate, $settings);
            $netCents = self::cents((float) ($position['amount_netto'] ?? 0));
            $taxCents = isset($position['amount']) ? (TaxCategory::hasTax($lineCategory) ? self::cents((float) $position['amount']) - $netCents : 0) : null;
            $name = self::text($position['name'] ?? '');

            if ($netCents < 0) {
                $allowances[] = new DocumentAllowance($name !== '' ? $name : 'Rabatt', -$netCents, $lineCategory, $rate, $taxCents === null ? null : -$taxCents);
                continue;
            }

            $lines[] = new InvoiceLine(
                $name,
                $quantity,
                max(0.0, round((float) ($position['netto'] ?? 0), 4)),
                $netCents,
                $lineCategory,
                $rate,
                self::text($position['articleordernumber'] ?? ''),
                taxCents: $taxCents
            );
        }

        $shippingCosts = (float) ($order['invoice_shipping'] ?? 0);
        if (!($document['shippingIncluded'] ?? true) && $shippingCosts > 0) {
            foreach (self::shippingShares($order, $shippingCosts, $category !== null) as [$rate, $net, $taxCents]) {
                $lines[] = new InvoiceLine(
                    'Versandkosten',
                    1.0,
                    round($net, 4),
                    self::cents($net),
                    $category ?? ($rate > 0 ? TaxCategory::STANDARD : TaxCategory::ZERO),
                    $rate,
                    taxCents: $taxCents
                );
            }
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
        $cancellation = ($document['typeKey'] ?? '') === 'cancellation';
        $creditNote = $cancellation || ($document['typeKey'] ?? '') === 'credit';
        $currency = strtoupper(self::text($order['currency'] ?? 'EUR'));
        $expectedPayable = abs(self::cents((float) ($document['amount'] ?? $order['invoice_amount'] ?? 0)));
        $paid = !$creditNote && (int) ($order['cleared'] ?? 0) === self::PAYMENT_STATUS_COMPLETELY_PAID;
        $baseCurrency = strtoupper(self::text($document['baseCurrency'] ?? self::TAX_CURRENCY));
        $currencyFactor = (float) ($order['currencyFactor'] ?? 0);
        $paymentMeans = $document['paymentMeans'] ?? null;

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
            // Customers with Leitweg-ID always get an XRechnung (pure XML). Otherwise, with the ZUGFeRD PDF the XML is
            // written in the profile EN 16931, so the embedded and the separate XML are the same.
            format: match (true) {
                $buyerReference !== '' => Invoice::FORMAT_XRECHNUNG,
                $settings->zugferdPdf => Invoice::FORMAT_EN16931,
                default => $settings->format,
            },
            typeCode: $creditNote ? Invoice::TYPE_CREDIT_NOTE : Invoice::TYPE_INVOICE,
            number: self::text($document['number'] ?? ''),
            issueDate: $issueDate,
            currency: $currency,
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
            expectedPayableCents: $expectedPayable,
            taxCurrency: $currency !== self::TAX_CURRENCY ? self::TAX_CURRENCY : '',
            taxCurrencyFactor: $currency !== self::TAX_CURRENCY && $baseCurrency === self::TAX_CURRENCY && $currencyFactor > 0 ? $currencyFactor : 0.0,
            paidCents: $paid ? $expectedPayable : 0,
            cancellation: $cancellation,
            paymentMeans: $paymentMeans instanceof PaymentMeans ? $paymentMeans : new PaymentMeans(),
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
     * Whether reverse charge (category AE) applies to at least one position of the document, by the same rules as
     * map(). Used for the notice "Steuerschuldnerschaft des Leistungsempfängers" on the PDF (section 14a (5) UStG),
     * so XML and PDF never disagree. Without the reverse charge settings always false.
     *
     * @param array<mixed>       $order     row of s_order ("taxfree")
     * @param list<array<mixed>> $positions processed positions of Shopware_Models_Document_Order
     * @param array<mixed>       $billing   billing address with "country" => ["countryiso" => ...]
     */
    public function usesReverseCharge(array $order, array $positions, array $billing, EInvoiceSettings $settings): bool
    {
        if ($settings->reverseChargeTaxIds === [] && $settings->reverseChargeTaxFree === EInvoiceSettings::REVERSE_CHARGE_OFF) {
            return false;
        }
        [$category] = $this->taxFreeCategory((bool) ($order['taxfree'] ?? false), self::countryIso($billing), $settings);
        foreach ($positions as $position) {
            if ((float) ($position['quantity'] ?? 0) === 0.0) {
                continue;
            }
            $rate = $category === null ? (float) ($position['tax'] ?? 0) : 0.0;
            if (self::positionCategory($category, $position, $rate, $settings) === TaxCategory::REVERSE_CHARGE) {
                return true;
            }
        }

        // Tax-free order without positions but with shipping costs as a line of its own
        return $category === TaxCategory::REVERSE_CHARGE && (float) ($order['invoice_shipping'] ?? 0) > 0;
    }

    /**
     * Whether a position of a taxed order falls under reverse charge: its tax (s_order_details.taxID, otherwise the
     * tax of the product) is selected in the setting "reverseChargeTaxIds". Without the setting never.
     *
     * @param array<mixed> $position
     */
    public static function isReverseChargeTax(array $position, EInvoiceSettings $settings): bool
    {
        if ($settings->reverseChargeTaxIds === []) {
            return false;
        }
        $taxId = (int) ($position['taxID'] ?? 0);
        if ($taxId <= 0) {
            $taxId = (int) ($position['articleTaxID'] ?? 0);
        }

        return $taxId > 0 && \in_array($taxId, $settings->reverseChargeTaxIds, true);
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
     * VAT category of a position: the category of a tax-free order, otherwise AE (tax selected for reverse charge),
     * S (rate above 0) or Z. Public for the DATEV export, which uses the same rules.
     *
     * @param array<mixed> $position
     */
    public static function positionCategory(?string $orderCategory, array $position, float $rate, EInvoiceSettings $settings): string
    {
        return $orderCategory ?? match (true) {
            self::isReverseChargeTax($position, $settings) => TaxCategory::REVERSE_CHARGE,
            $rate > 0 => TaxCategory::STANDARD,
            default => TaxCategory::ZERO,
        };
    }

    /**
     * Category for all positions of a tax-free order: E in the country of the seller, K in other EU countries, G
     * outside the EU. With the setting "reverseChargeTaxFree" AE (reverse charge) instead of E and/or K. Public for the
     * DATEV export, which uses the same rules.
     *
     * @return array{0: ?string, 1: array<string, string>} category (null if the order is taxed) and the exemption
     *                                                     reasons
     */
    public function taxFreeCategory(bool $taxFree, string $buyerCountry, EInvoiceSettings $settings): array
    {
        $reasons = [
            TaxCategory::INTRA_COMMUNITY => $settings->reasonIntraCommunity,
            TaxCategory::EXPORT => $settings->reasonExport,
            TaxCategory::EXEMPT => $settings->reasonExempt,
        ];
        if (!$taxFree) {
            return [null, $reasons];
        }
        $reverseCharge = $settings->reverseChargeTaxFree;
        if ($buyerCountry === $settings->sellerCountry) {
            return [
                \in_array($reverseCharge, [EInvoiceSettings::REVERSE_CHARGE_DOMESTIC, EInvoiceSettings::REVERSE_CHARGE_ALL], true)
                    ? TaxCategory::REVERSE_CHARGE
                    : TaxCategory::EXEMPT,
                $reasons,
            ];
        }
        if (\in_array($buyerCountry, self::EU_COUNTRIES, true)) {
            return [
                \in_array($reverseCharge, [EInvoiceSettings::REVERSE_CHARGE_EU, EInvoiceSettings::REVERSE_CHARGE_ALL], true)
                    ? TaxCategory::REVERSE_CHARGE
                    : TaxCategory::INTRA_COMMUNITY,
                $reasons,
            ];
        }

        return [TaxCategory::EXPORT, $reasons];
    }

    /**
     * Shipping costs per tax rate for documents without them as positions: as stored with the order, for older orders
     * from its fields.
     *
     * @param array<mixed> $order
     *
     * @return list<array{float, float, int|null}> tax rate, net amount and tax in cents (null: not stored)
     */
    private static function shippingShares(array $order, float $shippingCosts, bool $taxFree): array
    {
        $stored = $order['shippingTaxes'] ?? null;
        if (\is_array($stored) && $stored !== []) {
            return array_values(array_map(static fn (array $line): array => [(float) $line['taxRate'], (float) $line['net'], $taxFree ? 0 : self::cents((float) $line['tax'])], $stored));
        }
        $net = $taxFree ? $shippingCosts : (float) ($order['invoice_shipping_net'] ?? 0);
        $rate = $taxFree || $net === 0.0 ? 0.0 : (float) ($order['invoice_shipping_tax_rate'] ?? round(($shippingCosts / $net - 1) * 100, 2));

        return [[$rate, $net, null]];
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
