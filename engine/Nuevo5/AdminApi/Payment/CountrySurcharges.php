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

namespace Nuevo5\AdminApi\Payment;

/**
 * Surcharges of a payment method per country. The shop stores them as one text: "DE:5;AT:5,50" (ISO code and amount).
 *
 * @phpstan-type Surcharge array{iso: string, amount: float|null}
 */
final class CountrySurcharges
{
    public const MAX_LENGTH = 255;

    /**
     * @return list<Surcharge> amount null: not readable as a number, the shop ignores or misreads it
     */
    public static function parse(string $text): array
    {
        $surcharges = [];
        foreach (self::entries($text) as $entry) {
            [$iso, $amount] = explode(':', $entry, 2) + [1 => ''];
            $amount = str_replace(',', '.', trim($amount));
            $surcharges[] = ['iso' => $iso, 'amount' => is_numeric($amount) ? (float) $amount : null];
        }

        return $surcharges;
    }

    /**
     * Text to store. Entries that did not change keep their old form.
     *
     * @param list<Surcharge> $surcharges
     */
    public static function format(array $surcharges, string $stored): string
    {
        $known = array_combine(self::entries($stored), self::parse($stored));
        $entries = [];
        foreach ($surcharges as $surcharge) {
            $old = array_search($surcharge, $known, true);
            $entries[] = $old !== false ? $old : $surcharge['iso'] . ':' . $surcharge['amount'];
        }

        return implode(';', $entries);
    }

    /**
     * @return list<string>
     */
    private static function entries(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), explode(';', $text)), static fn (string $entry): bool => $entry !== ''));
    }
}
