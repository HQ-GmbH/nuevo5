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

namespace Nuevo5\Components\Dbal;

/**
 * Serialized values in columns with the character set utf8mb3. The database turns an emoji (any character above U+FFFF)
 * into one "?", the length noted for the text is wrong then and the whole value cannot be read any more.
 */
final class SerializedText
{
    private const WIDE = '/[\x{10000}-\x{10FFFF}]/u';

    /**
     * Never the start of a serialized value
     */
    private const PACKED = 'base64:';

    /**
     * For values that others read with unserialize(): only the characters the column cannot store are missing, in the keys
     * of arrays as well; bytes that are no UTF-8 become "?". The properties of objects stay as they are.
     */
    public static function encode(mixed $value): string
    {
        return serialize(self::withoutWide($value));
    }

    /**
     * For values that are read with unpack(): nothing is missing. Without an emoji it is the usual serialized text, so
     * that plugins reading the column themselves find what they know.
     */
    public static function pack(mixed $value): string
    {
        $text = serialize($value);

        // false: not UTF-8, which the column would shorten as well
        return preg_match(self::WIDE, $text) === 0 ? $text : self::PACKED . base64_encode($text);
    }

    /**
     * Reads pack() and serialize(), without objects; false if the text is damaged.
     */
    public static function unpack(string $stored): mixed
    {
        if (str_starts_with($stored, self::PACKED)) {
            $stored = (string) base64_decode(substr($stored, \strlen(self::PACKED)), true);
        }

        return @unserialize($stored, ['allowed_classes' => false]);
    }

    private static function withoutWide(mixed $value): mixed
    {
        if (\is_string($value)) {
            return preg_replace(self::WIDE, '', mb_scrub($value, 'UTF-8')) ?? $value;
        }
        if (!\is_array($value)) {
            return $value;
        }
        $clean = [];
        foreach ($value as $key => $item) {
            $storable = self::withoutWide($key);
            // Two keys that differ only in an emoji both stay
            while ($storable !== $key && (\array_key_exists($storable, $value) || \array_key_exists($storable, $clean))) {
                $storable .= '_';
            }
            $clean[$storable] = self::withoutWide($item);
        }

        return $clean;
    }
}
