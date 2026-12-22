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
 * If numbers above the new value exist, the shop would give them a second time. Lowering is then refused for invoices and
 * other accounting documents. Everything else needs a confirmation: orders, customers, delivery notes, and raising to a
 * value that is still too low. Lowering also needs one if the shop does not know all numbers given (ranges of plugins,
 * numbers with letters).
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
     * @param bool $complete    all numbers given are known
     *
     * @return self::ALLOWED|self::CONFIRM|self::REFUSED
     */
    public static function decide(int $current, int $new, int $issuedAbove, bool $accounting, bool $skipsTaken, bool $complete): string
    {
        if ($new === $current || $skipsTaken) {
            return self::ALLOWED;
        }
        if ($issuedAbove === 0) {
            return $new < $current && !$complete ? self::CONFIRM : self::ALLOWED;
        }

        return $accounting && $new < $current ? self::REFUSED : self::CONFIRM;
    }
}
