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

use DateTimeImmutable;

/**
 * Dates and times as they arrive in requests and files. Every value gets an answer, never an exception.
 */
final class DateInput
{
    public const DAY = 'Y-m-d';
    public const DAY_TIME = 'Y-m-d H:i:s';

    /**
     * Only what the format itself would write: no "2026-02-30" and no "2026-1-5". Null for everything else.
     */
    public static function exact(mixed $value, string $format = self::DAY): ?DateTimeImmutable
    {
        $date = self::read($value, $format);

        return $date?->format($format) === $value ? $date : null;
    }

    /**
     * As PHP reads the format, for formats with more than one notation ("Z" and "+00:00"). Fields missing in the format
     * are zero.
     */
    public static function read(mixed $value, string $format): ?DateTimeImmutable
    {
        // Control characters are never part of a date
        if (!\is_string($value) || preg_match('/[\x00-\x1F]/', $value) === 1) {
            return null;
        }

        return DateTimeImmutable::createFromFormat('!' . $format, $value) ?: null;
    }
}
