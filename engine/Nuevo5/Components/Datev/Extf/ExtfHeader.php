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

use DateTimeImmutable;

/**
 * Header row (row 1) of a DATEV booking batch.
 *
 * "locked" is field 21 "Festschreibung". nuevo5 always writes 0, so that the tax adviser can check the batch before
 * fixing it in DATEV; the lock of the period in the shop is separate from it (docs/handbuch/datev-export.md).
 */
final class ExtfHeader
{
    public function __construct(
        public readonly string $consultantNumber,
        public readonly string $clientNumber,
        public readonly DateTimeImmutable $fiscalYearStart,
        public readonly int $accountLength,
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly string $label,
        public readonly string $chart,
        public readonly string $dictationCode = '',
        public readonly DateTimeImmutable $created = new DateTimeImmutable(),
        public readonly string $currency = 'EUR',
        public readonly bool $locked = false,
    ) {
    }
}
