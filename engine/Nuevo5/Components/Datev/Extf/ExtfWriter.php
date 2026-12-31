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

namespace Nuevo5\Components\Datev\Extf;

use Nuevo5\Components\Datev\DatevFileException;
use RuntimeException;

/**
 * Writes a booking batch row by row into a stream, so a file with many documents is never built in memory. The
 * header and the column names are written once by start(); append() adds data rows, also in later requests (the
 * file is opened in append mode by the steps of a run).
 */
final class ExtfWriter
{
    /**
     * @param resource $stream
     */
    public static function start($stream, ExtfHeader $header): void
    {
        self::put($stream, ExtfFormat::encode(ExtfFormat::headerRow($header)));
        self::put($stream, ExtfFormat::encode(ExtfFormat::columnRow()));
    }

    /**
     * @param resource      $stream
     * @param list<Booking> $bookings
     */
    public static function append($stream, array $bookings, bool $withServiceDate = false): void
    {
        foreach ($bookings as $booking) {
            self::put($stream, ExtfFormat::encode(ExtfFormat::dataRow($booking, $withServiceDate)));
        }
    }

    /**
     * Whole file as string, for tests and small batches.
     *
     * @param list<Booking> $bookings
     */
    public static function toString(ExtfHeader $header, array $bookings, bool $withServiceDate = false): string
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Temporary stream could not be opened.');
        }
        self::start($stream, $header);
        self::append($stream, $bookings, $withServiceDate);
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return $content;
    }

    /**
     * @param resource $stream
     */
    private static function put($stream, string $data): void
    {
        if (@fwrite($stream, $data) !== \strlen($data)) {
            throw new DatevFileException('The DATEV file could not be written.');
        }
    }
}
