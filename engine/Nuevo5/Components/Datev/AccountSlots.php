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
 * Slots for accounts of the DATEV export and how they fall back. A slot is "<purpose>.<case>[.<rate or country>]":
 *
 * - purposes: "revenue" (goods and surcharges), "shipping" (shipping costs), "discount" (discounts and vouchers that
 *   reduce the price), "credit" (credit notes, with the setting "credit notes as revenue reductions");
 * - cases (tax treatment of a booking, from the same rules as the e-invoice, R3): "domestic" (taxed, per rate),
 *   "oss" (taxed with the rate of another EU country, optionally per country), "intraCommunity", "export", "exempt",
 *   "reverseChargeEu", "reverseChargeDomestic";
 * - single slots: "voucher.multiPurpose", "voucher.singlePurpose", "rounding.income", "rounding.expense".
 *
 * Fallbacks: "shipping.*", "discount.*" and "credit.*" use the revenue slot of the same case and rate if they are
 * empty; "<purpose>.oss.<country>" uses "<purpose>.oss".
 */
final class AccountSlots
{
    public const PURPOSES = ['revenue', 'shipping', 'discount', 'credit'];

    public const CASE_DOMESTIC = 'domestic';
    public const CASE_OSS = 'oss';
    public const CASE_INTRA_COMMUNITY = 'intraCommunity';
    public const CASE_EXPORT = 'export';
    public const CASE_EXEMPT = 'exempt';
    public const CASE_REVERSE_CHARGE_EU = 'reverseChargeEu';
    public const CASE_REVERSE_CHARGE_DOMESTIC = 'reverseChargeDomestic';

    public const CASES = [
        self::CASE_DOMESTIC, self::CASE_OSS, self::CASE_INTRA_COMMUNITY, self::CASE_EXPORT, self::CASE_EXEMPT,
        self::CASE_REVERSE_CHARGE_EU, self::CASE_REVERSE_CHARGE_DOMESTIC,
    ];

    public const SINGLE = ['voucher.multiPurpose', 'voucher.singlePurpose', 'rounding.income', 'rounding.expense'];

    private const PATTERN = '/^(?:(revenue|shipping|discount|credit)\.(domestic)\.(\d{1,2}(?:\.\d{1,2})?)|(revenue|shipping|discount|credit)\.(oss)(?:\.([A-Z]{2}))?|(revenue|shipping|discount|credit)\.(intraCommunity|export|exempt|reverseChargeEu|reverseChargeDomestic)|(voucher\.multiPurpose|voucher\.singlePurpose|rounding\.income|rounding\.expense))$/';

    public static function isValid(string $slot): bool
    {
        return preg_match(self::PATTERN, $slot) === 1;
    }

    /**
     * Slot of a purpose, case and rate (domestic) or destination country (OSS).
     */
    public static function slot(string $purpose, string $case, float $rate = 0.0, string $country = ''): string
    {
        return match ($case) {
            self::CASE_DOMESTIC => $purpose . '.domestic.' . self::rate($rate),
            self::CASE_OSS => $purpose . '.oss' . ($country !== '' ? '.' . $country : ''),
            default => $purpose . '.' . $case,
        };
    }

    /**
     * Slots to try in this order for a purpose, case and rate or country.
     *
     * @return list<string>
     */
    public static function chain(string $purpose, string $case, float $rate = 0.0, string $country = ''): array
    {
        $chain = [];
        foreach ($purpose === 'revenue' ? ['revenue'] : [$purpose, 'revenue'] as $candidate) {
            if ($case === self::CASE_OSS && $country !== '') {
                $chain[] = self::slot($candidate, $case, $rate, $country);
            }
            $chain[] = self::slot($candidate, $case, $rate);
        }

        return $chain;
    }

    /**
     * Rate as used in a slot name: "19", "7", "5.5".
     */
    public static function rate(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
    }
}
