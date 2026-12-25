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

namespace Nuevo5\Components\Pdf;

use Shopware\Components\Pdf\HtmlToPdfRenderer;

/**
 * Language of a document as BCP 47 tag, e.g. "de-DE".
 */
final class DocumentLanguage
{
    /**
     * @return string|null null if it is not a language tag
     */
    public static function normalize(string $language): ?string
    {
        $language = str_replace('_', '-', trim($language));

        return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/iD', $language) === 1 ? $language : null;
    }

    /**
     * Language named by the HTML document, null if there is none.
     */
    public static function of(string $html): ?string
    {
        if (preg_match('/<html\b[^>]*?\s(?:xml:)?lang\s*=\s*["\']?([^"\'\s>]+)/i', $html, $match) !== 1
            && preg_match('/<meta\s+http-equiv="content-language"\s+content="([^"]+)"/i', $html, $match) !== 1) {
            return null;
        }

        return self::normalize($match[1]);
    }

    /**
     * Adds the language of the shop, so that templates without lang attribute have one as well.
     */
    public static function declare(string $html, string $locale): string
    {
        $language = self::normalize($locale);
        if ($language === null || self::of($html) !== null) {
            return $html;
        }
        $declared = preg_replace('/<html\b(?=[\s>])/i', '<html lang="' . $language . '"', $html, 1, $count);
        if ($count === 1 && \is_string($declared)) {
            return $declared;
        }

        // Only a part of a document, e.g. the template of the SEPA mandate. An <html> before it would lose its loose text.
        return HtmlToPdfRenderer::prependStyles($html, '<meta http-equiv="content-language" content="' . $language . '">');
    }
}
