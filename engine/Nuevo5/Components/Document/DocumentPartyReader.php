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

use Doctrine\DBAL\Connection;
use Nuevo5\Components\EInvoice\EInvoiceSettingsReader;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;

/**
 * Determines the addresses, the countries and the VAT ID that are stored with an accounting document.
 */
final class DocumentPartyReader
{
    /**
     * Length of the columns
     */
    private const COUNTRY = 10;

    private const VAT_ID = 50;

    public function __construct(
        private readonly Connection $connection,
        private readonly EInvoiceSettingsReader $settings,
    ) {
    }

    /**
     * @param array<mixed> $billing  billing address with "country", "state" and "ustid"
     * @param array<mixed> $shipping shipping address with "country" and "state"
     */
    public function of(array $billing, array $shipping, bool $taxFree): DocumentParties
    {
        $billingCountry = OrderInvoiceMapper::countryIso($billing);
        $shippingCountry = OrderInvoiceMapper::countryIso($shipping) ?: $billingCountry;
        // The seller of the DATEV export, which is one for all shops
        $seller = strtoupper(trim($this->settings->forShop(1)->sellerCountry)) ?: 'DE';
        $taxCountry = match (true) {
            $taxFree => '',
            \in_array($shippingCountry, self::countriesWithTaxRules($this->connection, $seller), true) => $shippingCountry,
            default => $seller,
        };

        return new DocumentParties(
            mb_substr($billingCountry, 0, self::COUNTRY),
            mb_substr($shippingCountry, 0, self::COUNTRY),
            mb_substr($taxCountry, 0, self::COUNTRY),
            mb_substr(trim((string) ($billing['ustid'] ?? '')), 0, self::VAT_ID),
            DocumentAddress::fromModel($billing),
            DocumentAddress::fromModel($shipping),
        );
    }

    /**
     * EU countries for which the shop has active tax rules, i.e. charges the tax of the destination country.
     *
     * @return list<string>
     */
    public static function countriesWithTaxRules(Connection $connection, string $sellerCountry): array
    {
        $countries = $connection->fetchFirstColumn(
            'SELECT DISTINCT c.countryiso FROM s_core_tax_rules r JOIN s_core_countries c ON c.id = r.countryID WHERE r.active = 1'
        );

        return array_values(array_filter(
            array_map(static fn (mixed $iso): string => strtoupper((string) $iso), $countries),
            static fn (string $iso): bool => $iso !== strtoupper($sellerCountry) && \in_array($iso, OrderInvoiceMapper::EU_COUNTRIES, true)
        ));
    }
}
