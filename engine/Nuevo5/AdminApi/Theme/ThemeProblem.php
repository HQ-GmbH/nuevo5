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

namespace Nuevo5\AdminApi\Theme;

use Error;
use Nuevo5\AdminApi\Http\ProblemException;
use Throwable;

/**
 * Refusals of the theme manager. The answer names the reason, but no path of the server.
 */
final class ThemeProblem
{
    private const MAX_REASON = 500;

    /**
     * @param array<string, mixed> $extensions
     */
    public static function conflict(string $code, string $detail, array $extensions = [], ?Throwable $previous = null): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], $previous, ['code' => $code] + $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function unprocessable(string $code, string $detail, array $extensions = [], ?Throwable $previous = null): ProblemException
    {
        return new ProblemException(422, 'Unprocessable Content', $detail, 'about:blank', [], $previous, ['code' => $code] + $extensions);
    }

    /**
     * Message of an error in a theme: file and line within the installation help the author of the theme.
     */
    public static function reason(Throwable $exception, string $rootDirectory): string
    {
        $message = $exception->getMessage();
        if ($exception instanceof Error && $exception->getFile() !== '') {
            $message .= \sprintf(' (%s:%d)', $exception->getFile(), $exception->getLine());
        }
        $roots = array_filter([rtrim($rootDirectory, '/\\'), rtrim((string) realpath($rootDirectory), '/\\')]);
        foreach ($roots as $root) {
            $message = str_replace([$root . '/', $root . '\\', $root], '', $message);
        }
        $message = trim((string) preg_replace('/[\s\x00-\x1F\x7F]+/', ' ', mb_scrub($message)));

        return mb_strlen($message) > self::MAX_REASON ? mb_substr($message, 0, self::MAX_REASON - 1) . '…' : $message;
    }
}
