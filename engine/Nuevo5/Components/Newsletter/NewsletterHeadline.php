<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Nuevo5\Components\Newsletter;

/**
 * Heading of the articles as HTML. It is stored as typed, and until now templates showed it without escaping: older
 * versions and plugins may have put markup into it, which has to stay. Everything else is text ("Alles <50 Euro").
 */
final class NewsletterHeadline
{
    /**
     * Smarty tags, comments and elements that format a text
     */
    private const MARKUP = '#(\{(?![\s{}])[^{}]*\}|<!--.*?-->|<style\b[^>]*>.*?</style>|</?(?:a|abbr|address|article|b|big|blockquote|br|caption|center|cite|code|col|colgroup|dd|del|div|dl|dt|em|figcaption|figure|font|footer|h[1-6]|header|hr|i|img|ins|li|mark|ol|p|picture|pre|q|s|section|small|source|span|strike|strong|sub|sup|table|tbody|td|tfoot|th|thead|tr|tt|u|ul|wbr)(?:\s(?:\{[^{}]*\}|[^<>{}])*)?/?>)#is';

    public static function html(string $headline): string
    {
        $parts = preg_split(self::MARKUP, $headline, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$headline];
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) {
                // Entities are markup, too
                $parts[$index] = htmlspecialchars($part, ENT_COMPAT, 'UTF-8', false);
            }
        }

        return implode('', $parts);
    }
}
