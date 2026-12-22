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

namespace Nuevo5\AdminApi\NumberRange;

/**
 * May a number range get a new value? The stored value is the last number given, the shop gives the next one.
 *
 * Raising a range is always possible. Lowering it is refused if numbers of invoices and other accounting documents
 * above the new value exist (the shop would give them a second time), and needs a confirmation for orders, customers and
 * delivery notes.
 */
final class NumberRangeRule
{
    public const ALLOWED = 'allowed';

    public const CONFIRM = 'confirm';

    public const REFUSED = 'refused';

    /**
     * @param int  $issuedAbove number of issued numbers above the new value
     * @param bool $accounting  the range numbers accounting documents
     * @param bool $skipsTaken  the shop leaves out numbers already in use (articles)
     *
     * @return self::ALLOWED|self::CONFIRM|self::REFUSED
     */
    public static function decide(int $current, int $new, int $issuedAbove, bool $accounting, bool $skipsTaken): string
    {
        if ($new >= $current || $issuedAbove === 0 || $skipsTaken) {
            return self::ALLOWED;
        }

        return $accounting ? self::REFUSED : self::CONFIRM;
    }
}
