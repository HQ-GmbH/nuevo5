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

namespace Nuevo5\Components\Datev;

use Nuevo5\Components\Datev\Extf\Booking;

/**
 * Bookings of one document with the facts the preview shows (slot, case and rate per booking) and the messages.
 * Errors keep the document out of a final export; warnings do not.
 */
final class DocumentResult
{
    /**
     * @param list<Booking>                                                            $bookings
     * @param list<array{slot: string, case: string, rate: float, net: int, tax: int}> $details  per booking, same order
     * @param list<string>                                                             $errors
     * @param list<string>                                                             $warnings
     */
    public function __construct(
        public readonly array $bookings,
        public readonly array $details,
        public readonly array $errors,
        public readonly array $warnings,
    ) {
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
