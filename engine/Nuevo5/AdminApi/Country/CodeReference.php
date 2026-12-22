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

namespace Nuevo5\AdminApi\Country;

/**
 * Codes of countries and currencies inside texts of other records.
 *
 * Risk rules for countries hold a pattern ("AT" or "DE|AT"), surcharges of payment methods a list ("DE:3;AT:5,50").
 */
final class CodeReference
{
    /**
     * True if the pattern names the code on its own, not only as part of a longer word.
     */
    public static function names(string $pattern, string $code): bool
    {
        return $code !== '' && preg_match(self::expression($code), $pattern) === 1;
    }

    /**
     * True if the shop applies the pattern to the code, as the risk rules do (sAdmin::sRiskLANDIS).
     */
    public static function matches(string $pattern, string $code): bool
    {
        // An empty pattern matches every country; so does the shop
        return $code !== '' && (@preg_match('/' . $pattern . '/', $code) === 1 || $pattern === $code);
    }

    public static function replace(string $pattern, string $old, string $new): string
    {
        return $old === '' ? $pattern : (string) preg_replace_callback(self::expression($old), static fn (): string => $new, $pattern);
    }

    public static function hasSurcharge(string $surcharges, string $code): bool
    {
        return $code !== '' && \in_array($code, array_map(self::surchargeCode(...), explode(';', $surcharges)), true);
    }

    /**
     * Puts the surcharge of a code under another code; null removes it. A surcharge the new code already has stays.
     */
    public static function moveSurcharge(string $surcharges, string $old, ?string $new): string
    {
        if (!self::hasSurcharge($surcharges, $old)) {
            return $surcharges;
        }
        $taken = $new === null || self::hasSurcharge($surcharges, $new);
        $entries = [];
        foreach (explode(';', $surcharges) as $entry) {
            if (self::surchargeCode($entry) !== $old) {
                $entries[] = $entry;
            } elseif (!$taken) {
                $entries[] = $new . substr($entry, \strlen($old));
            }
        }

        return implode(';', $entries);
    }

    /**
     * True if the template of a product export calculates shipping costs for the country: modifier "shippingcost" with the
     * payment method and the code, in any case (the database compares it).
     */
    public static function inExport(string $template, string $code): bool
    {
        return $code !== '' && preg_match('/shippingcost\s*:\s*(?:"[^"]*"|\'[^\']*\'|[^:}|]+)\s*:\s*(["\']?)' . preg_quote($code, '/') . '\1\s*[:|}]/i', $template) === 1;
    }

    private static function surchargeCode(string $entry): string
    {
        return explode(':', $entry, 2)[0];
    }

    private static function expression(string $code): string
    {
        return '/(?<![A-Za-z])' . preg_quote($code, '/') . '(?![A-Za-z])/';
    }
}
