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

use Enlight_Components_Snippet_Manager;
use RuntimeException;

/**
 * The message is English, {@see self::translated()} is for the backend.
 */
final class FileUploadException extends RuntimeException
{
    public const MISSING = 'missing';

    public const TOO_LARGE = 'too_large';

    public const INCOMPLETE = 'incomplete';

    public const FAILED = 'failed';

    public const NAME = 'name';

    private const TEXTS = [
        self::MISSING => 'No file was received. Please send exactly one file.',
        self::TOO_LARGE => 'The file is larger than the upload limit of the server.',
        self::INCOMPLETE => 'The file was not transferred completely. Please try again.',
        self::FAILED => 'The file could not be uploaded.',
        self::NAME => 'The name of the file contains characters that are not allowed.',
    ];

    /**
     * @param self::MISSING|self::TOO_LARGE|self::INCOMPLETE|self::FAILED|self::NAME $problem
     */
    public function __construct(public readonly string $problem)
    {
        parent::__construct(self::TEXTS[$problem]);
    }

    public function translated(Enlight_Components_Snippet_Manager $snippets): string
    {
        return (string) $snippets->getNamespace('backend/upload/problem')->get($this->problem, $this->getMessage());
    }
}
