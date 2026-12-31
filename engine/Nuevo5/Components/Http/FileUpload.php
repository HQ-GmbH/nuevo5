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

namespace Nuevo5\Components\Http;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\FileBag;

/**
 * Reads one uploaded file of a request. For the place where a request arrives: services also get files that the shop or
 * a plugin created itself, those are no uploads.
 */
final class FileUpload
{
    /**
     * @throws FileUploadException if the field does not hold exactly one file that arrived completely
     */
    public static function single(FileBag $files, string $field): UploadedFile
    {
        $file = $files->get($field);
        if (!$file instanceof UploadedFile) {
            throw new FileUploadException(FileUploadException::MISSING);
        }
        if (!$file->isValid()) {
            throw new FileUploadException(match ($file->getError()) {
                \UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE => FileUploadException::TOO_LARGE,
                \UPLOAD_ERR_PARTIAL => FileUploadException::INCOMPLETE,
                \UPLOAD_ERR_NO_FILE => FileUploadException::MISSING,
                default => FileUploadException::FAILED,
            });
        }

        return $file;
    }
}
