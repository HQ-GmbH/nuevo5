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

namespace Nuevo5\Components\Log;

use DateTimeImmutable;
use DateTimeInterface;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Makes a LogRecord of Monolog 3 from the array that Monolog 1 and 2 used. For plugins that call a processor directly
 * to read its "extra" values: $extra = $processor(LogRecordFactory::fromArray($record))->toArray()['extra'].
 */
final class LogRecordFactory
{
    /**
     * Missing entries get empty values; entries that a LogRecord does not know are left out.
     *
     * @param array<array-key, mixed> $record
     */
    public static function fromArray(array $record): LogRecord
    {
        $date = $record['datetime'] ?? null;
        $message = $record['message'] ?? '';
        $channel = $record['channel'] ?? '';

        return new LogRecord(
            $date instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($date) : new DateTimeImmutable(),
            \is_scalar($channel) ? (string) $channel : '',
            self::level($record['level'] ?? null),
            \is_scalar($message) ? (string) $message : '',
            \is_array($record['context'] ?? null) ? $record['context'] : [],
            \is_array($record['extra'] ?? null) ? $record['extra'] : []
        );
    }

    private static function level(mixed $level): Level
    {
        if ($level instanceof Level) {
            return $level;
        }
        try {
            return match (true) {
                \is_int($level) => Level::from($level),
                \is_string($level) && is_numeric($level) => Level::from((int) $level),
                \is_string($level) => Level::fromName($level),
                default => Level::Debug,
            };
        } catch (Throwable) {
            return Level::Debug;
        }
    }
}
