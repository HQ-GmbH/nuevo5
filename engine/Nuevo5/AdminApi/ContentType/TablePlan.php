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

namespace Nuevo5\AdminApi\ContentType;

/**
 * Difference between a table and the fields it shall have, worked out before anything is changed.
 *
 * @phpstan-type Added array{field: FieldColumn, column: string}
 * @phpstan-type Changed array{field: FieldColumn, current: string, from: string, fromType: string, column: string, conversion: ValueConversion, alter: bool, becomesRequired: bool}
 * @phpstan-type Removed array{name: string, label: string, type: string, column: string, filled: string}
 */
final class TablePlan
{
    /**
     * @param list<Added>   $added
     * @param list<Changed> $changed   other kind of input, required or not; "alter": the column itself changes
     * @param list<Removed> $removed
     * @param list<string>  $leftovers columns of a change that was interrupted; they only hold copies
     * @param list<string>  $times     missing columns for the time of creation and change
     */
    public function __construct(
        public readonly string $table,
        public readonly array $added,
        public readonly array $changed,
        public readonly array $removed,
        public readonly array $leftovers,
        public readonly array $times,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->added === [] && $this->removed === [] && $this->leftovers === [] && $this->times === []
            && array_filter($this->changed, static fn (array $changed): bool => $changed['alter']) === [];
    }
}
