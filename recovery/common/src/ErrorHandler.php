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

namespace Shopware\Recovery\Common;

use ErrorException;

/**
 * Error handler of the command line installer and updater (recovery/install/index.php, recovery/update/index.php).
 *
 * Errors and warnings that are reported (error_reporting()) become an ErrorException, so that a failing step stops
 * the run instead of continuing silently. Not converted:
 *  - deprecations (E_DEPRECATED, E_USER_DEPRECATED): they announce future changes and do not affect the result. The
 *    bundled libraries of recovery/common (e.g. symfony/console 4.4) trigger compile-time deprecations on PHP 8.4 and
 *    later ("Implicitly marking parameter … as nullable"), which aborted the run before this handler existed;
 *  - messages suppressed with the @ operator: since PHP 8.0, error_reporting() inside the handler is no longer 0
 *    but keeps the fatal levels (E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR |
 *    E_PARSE), so the check must be done with the bit mask;
 *  - levels excluded from error_reporting() by the entry script.
 *
 * In these cases the handler returns false and PHP's standard error handling applies (display and logging according
 * to error_reporting, display_errors and log_errors).
 */
final class ErrorHandler
{
    public static function register(): void
    {
        set_error_handler([self::class, 'handle']);
    }

    /**
     * @throws ErrorException for reported errors and warnings
     */
    public static function handle(int $errno, string $errstr, string $errfile = '', int $errline = 0): bool
    {
        if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
            return false;
        }

        // Suppressed with the @ operator or not reported
        if (!(error_reporting() & $errno)) {
            return false;
        }

        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    }
}
