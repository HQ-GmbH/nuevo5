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

namespace Nuevo5\AdminApi\Media;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use XMLReader;

/**
 * Active content in SVG files. A browser runs scripts in an SVG when its address is opened directly, in the domain of
 * the shop; so files with scripts, event handlers or embedded HTML are not stored. Nothing is removed from a file: what
 * is refused has to be exported again without it.
 */
final class SvgCheck
{
    /**
     * Error code of the Admin API (field "file").
     */
    public const CODE = 'active_content';

    private const ELEMENTS = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'handler', 'listener'];

    /**
     * True for a well-formed SVG without active content.
     */
    public static function isSafe(string $content): bool
    {
        if ($content === '') {
            return false;
        }
        // Content from other files, whether or not the browser would load it
        if (preg_match('/<!ENTITY[^>]*\b(?:SYSTEM|PUBLIC)\b/i', $content) === 1 || stripos($content, '<?xml-stylesheet') !== false) {
            return false;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = XMLReader::XML($content, null, \LIBXML_NONET);
            if (!$reader instanceof XMLReader) {
                return false;
            }
            $root = null;
            while ($reader->read()) {
                // A stylesheet can create scripts; checked here as well, because the content can be in another encoding
                if ($reader->nodeType === XMLReader::ENTITY_REF || ($reader->nodeType === XMLReader::PI && strtolower($reader->name) === 'xml-stylesheet')) {
                    return false;
                }
                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                $name = strtolower($reader->localName);
                $root ??= $name;
                if (\in_array($name, self::ELEMENTS, true) || !self::hasSafeAttributes($reader)) {
                    return false;
                }
            }

            // read() also ends at the first error
            return $root === 'svg' && libxml_get_last_error() === false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * False for an SVG file that is not safe; other files are not checked here.
     */
    public static function accepts(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());

        return $extension !== 'svg' || self::isSafe((string) @file_get_contents($file->getPathname()));
    }

    private static function hasSafeAttributes(XMLReader $reader): bool
    {
        while ($reader->moveToNextAttribute()) {
            $name = strtolower($reader->localName);
            // Browsers ignore spaces and control characters in a scheme
            $value = strtolower((string) preg_replace('/[\x00-\x20]+/', '', $reader->value));
            if (preg_match('/^on[a-z]/', $name) === 1
                || preg_match('/^(?:javascript|vbscript):/', $value) === 1
                || ($name === 'href' && preg_match('~^data:(?!image/(?:png|jpe?g|gif|webp)[;,])~', $value) === 1)
                // <set attributeName="onload">, <animate attributeName="href" values="javascript:…">
                || ($name === 'attributename' && preg_match('/^(?:on|(?:[^:]+:)?href$)/', $value) === 1)) {
                return false;
            }
        }
        $reader->moveToElement();

        return true;
    }
}
