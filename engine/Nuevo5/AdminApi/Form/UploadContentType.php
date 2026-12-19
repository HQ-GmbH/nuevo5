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

namespace Nuevo5\AdminApi\Form;

use finfo;

/**
 * Real type of an uploaded file (decided 19.12.2026): the content, read with the PHP extension fileinfo, must fit the
 * file extension, so that e.g. an HTML or PHP file renamed to ".jpg" is not stored. The media model of the core only
 * checks the extension.
 *
 * - Article images (purpose "image"): only the extensions of IMAGE_TYPES, whose content must be of one of the listed
 *   types; other extensions the core counts as images (e.g. pcx, cdr) cannot be checked and are refused. SVG is no
 *   image of the core (type "vector") and stays refused.
 * - Downloads (purpose "download"): the extensions of IMAGE_TYPES and FILE_TYPES are checked as above; other
 *   extensions allowed by the core are accepted unless the content is a PHP script.
 *
 * Fallback: fileinfo is a requirement of the shop (System.xml, docs/SYSTEMANFORDERUNGEN.md), but not of composer.json.
 * Without it, images are checked with getimagesize() and downloads only by the checks of the core.
 */
final class UploadContentType
{
    /**
     * Error code of the Admin API (field "file").
     */
    public const CODE = 'content_type';

    /**
     * Extension => types the content may have.
     */
    public const IMAGE_TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'tif' => ['image/tiff'],
        'tiff' => ['image/tiff'],
    ];

    /**
     * Extension => types the content may have, for downloads besides IMAGE_TYPES (formats with a reliable signature).
     */
    public const FILE_TYPES = [
        'pdf' => ['application/pdf'],
        'zip' => ['application/zip'],
    ];

    /**
     * Content refused for every extension.
     */
    public const SCRIPT_TYPES = ['text/x-php', 'application/x-php', 'application/x-httpd-php'];

    /**
     * Null if the content fits the extension, else CODE.
     */
    public static function check(string $path, string $extension, bool $image): ?string
    {
        $extension = strtolower($extension);
        $allowed = self::IMAGE_TYPES[$extension] ?? ($image ? null : (self::FILE_TYPES[$extension] ?? null));
        if ($image && $allowed === null) {
            return self::CODE;
        }
        $type = self::detect($path);
        if ($type === null && $image) {
            $type = self::imageType($path);
            if ($type === null) {
                return self::CODE;
            }
        }
        if ($type === null) {
            // Without fileinfo downloads keep the checks of the core
            return null;
        }
        if (\in_array($type, self::SCRIPT_TYPES, true)) {
            return self::CODE;
        }
        if ($allowed !== null && !\in_array($type, $allowed, true)) {
            return self::CODE;
        }

        return null;
    }

    /**
     * Type of the content with fileinfo; null without the extension or if unknown.
     */
    public static function detect(string $path): ?string
    {
        if (!class_exists(finfo::class)) {
            return null;
        }
        $type = (new finfo(\FILEINFO_MIME_TYPE))->file($path);

        return \is_string($type) && $type !== '' ? strtolower($type) : null;
    }

    /**
     * Type of an image by its header (fallback without fileinfo); null if no image PHP knows.
     */
    private static function imageType(string $path): ?string
    {
        $size = @getimagesize($path);
        if ($size === false || $size['mime'] === '') {
            return null;
        }

        return strtolower($size['mime']);
    }
}
