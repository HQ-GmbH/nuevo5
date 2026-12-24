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

namespace Nuevo5\AdminApi\Webhook;

/**
 * When a message is sent again and when the shop gives up.
 */
final class WebhookSchedule
{
    /**
     * Seconds until the next attempt after the first, second … failed one: 1, 5, 30 minutes, 2, 6, 12, 24 hours
     */
    public const RETRIES = [60, 300, 1800, 7200, 21600, 43200, 86400];

    public const MAX_ATTEMPTS = 8;

    /**
     * Longest pause of a whole webhook after a failure
     */
    public const MAX_PAUSE = 3600;

    /**
     * A webhook is switched off after this many failures in a row and this time without success.
     */
    public const DISABLE_FAILURES = 10;

    public const DISABLE_SECONDS = 432000;

    /**
     * How long the log keeps finished and failed messages, in days
     */
    public const KEEP_DONE = 14;

    public const KEEP_FAILED = 30;

    /**
     * Seconds until the next attempt with up to 10 % on top, so that not all messages come at once; null: none left.
     */
    public static function retryAfter(int $attempts): ?int
    {
        $seconds = self::RETRIES[$attempts - 1] ?? null;

        return $seconds === null ? null : $seconds + random_int(0, intdiv($seconds, 10));
    }

    /**
     * @param int $failures failed attempts of the webhook in a row
     */
    public static function pause(int $failures): int
    {
        return min(self::RETRIES[max(0, $failures - 1)] ?? self::MAX_PAUSE, self::MAX_PAUSE);
    }
}
