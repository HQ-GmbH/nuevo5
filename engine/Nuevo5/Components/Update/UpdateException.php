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

namespace Nuevo5\Components\Update;

use RuntimeException;
use Throwable;

/**
 * Why an update cannot go on. The reason is a code for the user interface; the message is for the log.
 */
final class UpdateException extends RuntimeException
{
    /**
     * The description or the package could not be fetched
     */
    public const UNREACHABLE = 'unreachable';
    /**
     * No valid signature of a trusted key
     */
    public const SIGNATURE = 'signature';
    /**
     * Signed, but this version cannot read it
     */
    public const INVALID = 'invalid';
    public const EXPIRED = 'expired';
    /**
     * Older than something this shop has already seen
     */
    public const ROLLBACK = 'rollback';
    /**
     * The package is not the one the signed description names
     */
    public const PACKAGE = 'package';
    public const NOT_DOWNLOADED = 'not_downloaded';
    public const NOT_UNPACKED = 'not_unpacked';
    public const NOT_WRITABLE = 'not_writable';
    /**
     * The updater is already at work
     */
    public const RUNNING = 'running';

    public function __construct(public readonly string $reason, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
