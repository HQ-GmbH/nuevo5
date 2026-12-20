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

/**
 * VAT rates of the EU member states, as shipped with the shop: the basis of the suggested tax rules for the
 * One-Stop-Shop (OSS). The rates change; the operator checks them and changes the tax rules of the shop
 * (Einstellungen > Steuern). Nothing here changes the tax calculation by itself.
 *
 * Source: European Commission, Your Europe, "VAT rules and rates", table "List of VAT rates applied in EU member
 * countries" (europa.eu/youreurope/business/taxation/vat/vat-rules-rates/index_en.htm), "Last checked: 13/07/2026",
 * read on 20.12.2026. The Taxes in Europe Database (TEDB) of the Commission, which the page names for details, could
 * not be reached on 20.12.2026. Regional rates (e.g. Azores, Madeira) are not included. Greece has the code EL in the
 * source and GR in the shop.
 */
final class OssVatRates
{
    public const SOURCE = 'Europäische Kommission, Your Europe, „VAT rules and rates“ (Stand 13.07.2026)';

    public const SOURCE_DATE = '2026-07-13';

    /**
     * ISO code of the shop => [standard rate, reduced rates, super-reduced rate, parking rate]
     */
    public const RATES = [
        'AT' => [20.0, [10.0, 13.0], null, 13.0],
        'BE' => [21.0, [6.0, 12.0], null, 12.0],
        'BG' => [20.0, [9.0], null, null],
        'CY' => [19.0, [5.0, 9.0], 3.0, null],
        'CZ' => [21.0, [12.0, 0.0], null, null],
        'DE' => [19.0, [7.0], null, null],
        'DK' => [25.0, [0.0], null, null],
        'EE' => [24.0, [9.0], null, null],
        'GR' => [24.0, [6.0, 13.0, 17.0], 4.0, null],
        'ES' => [21.0, [10.0], 4.0, null],
        'FI' => [25.5, [10.0, 13.5], null, null],
        'FR' => [20.0, [5.5, 10.0], 2.1, null],
        'HR' => [25.0, [5.0, 13.0], null, null],
        'HU' => [27.0, [5.0, 18.0], null, null],
        'IE' => [23.0, [9.0, 13.5], null, null],
        'IT' => [22.0, [5.0, 10.0], 4.0, null],
        'LT' => [21.0, [5.0, 12.0], null, null],
        'LU' => [17.0, [8.0], 3.0, 14.0],
        'LV' => [21.0, [5.0, 12.0], null, null],
        'MT' => [18.0, [5.0, 7.0], null, 12.0],
        'NL' => [21.0, [9.0], null, null],
        'PL' => [23.0, [5.0, 8.0], null, null],
        'PT' => [23.0, [6.0, 13.0], null, 13.0],
        'RO' => [21.0, [11.0], null, null],
        'SE' => [25.0, [6.0, 12.0], null, null],
        'SI' => [22.0, [5.0, 9.5], null, null],
        'SK' => [23.0, [5.0, 19.0], null, null],
    ];

    public static function standard(string $country): ?float
    {
        return self::RATES[$country][0] ?? null;
    }

    /**
     * All lower rates of a country (reduced, super-reduced, parking), without duplicates, highest first: suggestions
     * for the reduced tax group, which goods they apply to differs per country.
     *
     * @return list<float>
     */
    public static function lowerRates(string $country): array
    {
        $entry = self::RATES[$country] ?? null;
        if ($entry === null) {
            return [];
        }
        $rates = array_merge($entry[1], array_filter([$entry[2], $entry[3]], static fn (?float $rate): bool => $rate !== null));
        $rates = array_values(array_unique(array_map(static fn (float $rate): string => number_format($rate, 2, '.', ''), $rates)));
        rsort($rates, SORT_NUMERIC);

        return array_map('floatval', $rates);
    }
}
