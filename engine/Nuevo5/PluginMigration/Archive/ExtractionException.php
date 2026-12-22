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

namespace Nuevo5\PluginMigration\Archive;

use RuntimeException;

/**
 * A ZIP file that must not be extracted (unsafe entry, limit exceeded, unreadable). The message is meant for operators
 * on the console; clients of the Admin API get the reason and the entry instead and have texts of their own
 * ({@see \Nuevo5\AdminApi\Http\ArchiveProblem}).
 */
final class ExtractionException extends RuntimeException
{
    public const UNREADABLE = 'unreadable';
    public const TOO_MANY_ENTRIES = 'too_many_entries';
    public const TOO_LARGE = 'too_large';
    public const FILE_TOO_LARGE = 'file_too_large';
    public const PATH = 'path';
    public const DUPLICATE = 'duplicate';
    public const ENCRYPTED = 'encrypted';
    public const LINK = 'link';
    public const NAME_CONFLICT = 'name_conflict';
    public const NOT_WRITABLE = 'not_writable';

    public const REASONS = [
        self::UNREADABLE,
        self::TOO_MANY_ENTRIES,
        self::TOO_LARGE,
        self::FILE_TOO_LARGE,
        self::PATH,
        self::DUPLICATE,
        self::ENCRYPTED,
        self::LINK,
        self::NAME_CONFLICT,
        self::NOT_WRITABLE,
    ];

    /**
     * @param value-of<self::REASONS> $reason
     * @param string|null             $entry  name of the entry, printable and shortened
     */
    public function __construct(public readonly string $reason, string $message, public readonly ?string $entry = null)
    {
        parent::__construct($message);
    }
}
