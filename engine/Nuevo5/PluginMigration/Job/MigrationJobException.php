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

namespace Nuevo5\PluginMigration\Job;

use RuntimeException;
use Throwable;

/**
 * A request to the plugin migration that cannot be carried out; the reason tells the caller which answer to give.
 */
final class MigrationJobException extends RuntimeException
{
    public const TOO_MANY_JOBS = 'too_many_jobs';
    public const CONSENT_MISSING = 'consent_missing';
    public const INVALID_ARCHIVE = 'archive_invalid';
    public const NOT_WRITABLE = 'not_writable';
    public const NOT_APPLIED = 'not_applied';
    public const PLUGIN_EXISTS = 'plugin_exists';
    public const ALREADY_INSTALLED = 'already_installed';
    public const NOT_INSTALLABLE = 'not_installable';
    public const NAMESPACE_REQUIRED = 'namespace_required';
    public const NOT_INSTALLED = 'not_installed';
    public const INSTALL_FAILED = 'install_failed';
    public const EXPIRED = 'expired';

    /**
     * @param string|null $subject what the reason is about (path or technical message), for clients with texts of their own
     */
    public function __construct(public readonly string $reason, string $message, ?Throwable $previous = null, public readonly ?string $subject = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
