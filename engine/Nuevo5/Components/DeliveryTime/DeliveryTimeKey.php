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

namespace Nuevo5\Components\DeliveryTime;

use DateTimeInterface;

/**
 * Sort key of the delivery time as SQL, for the search in the database and for the Elasticsearch index. It follows what
 * the shop shows (frontend/plugins/index/delivery_informations.tpl), in this order:
 *
 * - on sale and sold out: cannot be ordered, NONE
 * - release date in the future: days until then
 * - download or enough stock for the minimum purchase: 0
 * - otherwise the text of the variant, or that of the product: its first number in days. "2-3 Wochen" counts 14,
 *   "1 Monat" 30, "1 Jahr" 365, "24 h" 1.
 * - text without a usable number ("auf Anfrage", a date, a year, a calendar week): TEXT
 * - no text, or "0", which the shop does not show either: NONE
 *
 * The expressions expect the aliases "product" (s_articles) and "variant" (s_articles_details).
 */
final class DeliveryTimeKey
{
    public const MAX_DAYS = 99999;
    public const TEXT = 1000000;
    public const NONE = 2000000;

    private const SOLD_OUT = 'variant.laststock <> 0 AND variant.instock < GREATEST(variant.minpurchase, 1)';

    private const IMMEDIATELY = '(variant.instock >= GREATEST(variant.minpurchase, 1)
        OR EXISTS (SELECT 1 FROM s_articles_esd deliveryTimeEsd WHERE deliveryTimeEsd.articleID = product.id))';

    private const SHOWN_TEXT = "LOWER(COALESCE(NULLIF(NULLIF(TRIM(variant.shippingtime), ''), '0'), NULLIF(NULLIF(TRIM(product.shippingtime), ''), '0')))";

    /**
     * First number, or range such as "2-3" or "2 bis 3", with what stands before the unit. No "?" and no backslashes
     * in the patterns: they have to read the same in MySQL (ICU) and MariaDB (PCRE) and must not look like a parameter.
     */
    private const NUMBER = '^[^0-9]*[0-9]+([^0-9a-z]*(bis|to){0,1}[^0-9a-z]*[0-9]+){0,1}[^0-9a-z]*';

    /**
     * Whole words, so that "5 working days", "5 weekdays" or "5 Wochentage" stay days. The columns hold 11 characters:
     * longer texts can be cut off there, hence "woch" and "stund".
     */
    private const HOURS = self::NUMBER . '((h|hr|hrs|std|hour|hours)([^a-z]|$)|stund)';
    private const WEEKS = self::NUMBER . '(w|wk|wks|wo|woc|woch|woche|wochen|week|weeks)([^a-z]|$)';
    private const MONTHS = self::NUMBER . '((mon|month|months)([^a-z]|$)|monat)';
    private const YEARS = self::NUMBER . '(jahr|year)';

    /**
     * Dates ("15.01.", "15.01", "2027-01-15"), years ("Mai 2027", "01/2027") and calendar weeks ("KW 12", "12. KW", "Woche 12")
     */
    private const NO_DURATION = '^[^0-9]*([0-9]{1,2}[.]([0-9]{1,2}[.]|(0[1-9]|1[0-2])([^0-9]|$))|[0-9]{4}-[0-9]{1,2}-)'
        . '|(^|[^0-9])20[2-9][0-9]([^0-9]|$)'
        . '|(^|[^a-z])(kw([^a-z]|$)|kalende)|^[^0-9]*(woche|week)[^0-9a-z]*[0-9]';

    /**
     * Key for ORDER BY ... ASC, also for the opposite direction: then the longest delivery time comes first, and TEXT
     * and NONE still come last.
     */
    public static function forSorting(bool $descending, DateTimeInterface $today): string
    {
        $date = "'" . $today->format('Y-m-d') . "'";

        return self::build($descending ? '-' : '', "WHEN variant.releasedate > $date THEN %s LEAST(DATEDIFF(variant.releasedate, $date), " . self::MAX_DAYS . ')');
    }

    /**
     * Key without the release date, which changes the result from day to day; see releaseDay().
     */
    public static function forIndex(): string
    {
        return self::build('', '');
    }

    /**
     * Release date as days since 1970-01-01; NULL if there is none or the variant is sold out.
     */
    public static function releaseDay(): string
    {
        return 'CASE WHEN ' . self::SOLD_OUT . " THEN NULL ELSE DATEDIFF(variant.releasedate, '1970-01-01') END";
    }

    private static function build(string $sign, string $release): string
    {
        $text = self::SHOWN_TEXT;
        // Six digits are more than MAX_DAYS and stay within the range of the integer after the multiplication
        $number = "CAST(LEFT(REGEXP_SUBSTR($text, '[0-9]+'), 6) AS SIGNED)";
        $days = static fn (string $value): string => $sign . 'LEAST(' . $value . ', ' . self::MAX_DAYS . ')';

        return '(CASE WHEN ' . self::SOLD_OUT . ' THEN ' . self::NONE
            . ' ' . sprintf($release, $sign)
            . ' WHEN ' . self::IMMEDIATELY . ' THEN 0'
            . " WHEN $text IS NULL THEN " . self::NONE
            . " WHEN $text NOT REGEXP '[0-9]' OR $text REGEXP '" . self::NO_DURATION . "' THEN " . self::TEXT
            . " WHEN $text REGEXP '" . self::HOURS . "' THEN " . $days("CEIL($number / 24)")
            . " WHEN $text REGEXP '" . self::WEEKS . "' THEN " . $days("$number * 7")
            . " WHEN $text REGEXP '" . self::MONTHS . "' THEN " . $days("$number * 30")
            . " WHEN $text REGEXP '" . self::YEARS . "' THEN " . $days("$number * 365")
            . ' ELSE ' . $days($number) . ' END)';
    }
}
