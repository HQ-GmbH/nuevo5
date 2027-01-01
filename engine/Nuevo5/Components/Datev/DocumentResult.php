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
 * Errors keep the document out of a final export; warnings do not. "positions" has every position of the document, also
 * those that are not booked (amount 0.00, worth less than a cent in EUR, document with errors), and the rounding difference (position null); amounts
 * in cents as on the document.
 */
final class DocumentResult
{
    /**
     * @param list<Booking>                                                                                                                                                                       $bookings
     * @param list<array{slot: string, case: string, rate: float, net: int, tax: int, gross: int, position: int|null}>                                                                                    $details   per booking, same order
     * @param list<string>                                                                                                                                                                        $errors
     * @param list<string>                                                                                                                                                                        $warnings
     * @param list<array{position: int|null, invoicePosition: int|null, code: string, name: string, quantity: float, net: int, rate: float, tax: int, gross: int, account: string, booked: bool}> $positions
     */
    public function __construct(
        public readonly array $bookings,
        public readonly array $details,
        public readonly array $errors,
        public readonly array $warnings,
        public readonly array $positions = [],
    ) {
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }
}
