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

namespace Nuevo5\AdminApi\Plugin;

use Nuevo5\AdminApi\Form\ConfigFieldMapper;

/**
 * Texts that come from plugins: always plain text, never HTML, with a limited length.
 */
final class PluginText
{
    public static function plain(mixed $text, int $maxLength = 20000): ?string
    {
        if (\is_array($text)) {
            // Plugins with Bootstrap.php sometimes return their message as a list
            $text = implode("\n", array_filter(array_map(static fn (mixed $part): ?string => self::plain($part, $maxLength), $text)));
        }
        if (!\is_string($text) || trim($text) === '') {
            return null;
        }
        $text = (string) preg_replace('#<(script|style)\b.*?</\1>#is', '', mb_scrub($text, 'UTF-8'));
        // Line breaks of the HTML stay visible
        $text = (string) preg_replace(['#</(p|div|h[1-6]|ul|ol|tr)>#i', '#<li[^>]*>#i'], ["\n", "\n- "], $text);
        $plain = ConfigFieldMapper::plainText($text);
        if ($plain === null) {
            return null;
        }
        $plain = trim((string) preg_replace("/\n[ \t]*(?:\n[ \t]*)+/", "\n\n", $plain));

        return $plain === '' ? null : mb_substr($plain, 0, $maxLength);
    }

    /**
     * Text in the language of the user, with the texts of plugin.xml keyed by "de", "en".
     *
     * @param array<string, mixed> $texts
     */
    public static function localised(array $texts, string $language, mixed $fallback): ?string
    {
        $key = substr($language, 0, 2);

        return self::plain($texts[$key] ?? $texts['en'] ?? $fallback);
    }
}
