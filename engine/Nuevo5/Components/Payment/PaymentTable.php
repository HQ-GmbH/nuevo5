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

namespace Nuevo5\Components\Payment;

use Psr\Log\LoggerInterface;

/**
 * Name of the table with the customer data of a payment method (column "table" of s_core_paymentmeans).
 */
final class PaymentTable
{
    /**
     * The name for a query, also with the name of its database in front. A stored value that is no plain name counts as no
     * table and is logged, because the data of the customer is then missing in mails and documents.
     */
    public static function quoted(mixed $table, ?LoggerInterface $logger = null): ?string
    {
        $name = \is_string($table) ? trim($table, ' ') : $table;
        // "0" always meant no table
        if (\in_array($name, [null, false, '', '0', 0], true)) {
            return null;
        }
        if (!\is_string($name) || preg_match('/^[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)?$/D', $name) !== 1) {
            $logger?->error('The table of a payment method is no valid name and is not used.', [
                'table' => \is_string($name) ? mb_strimwidth($name, 0, 100, '...') : get_debug_type($name),
            ]);

            return null;
        }

        return '`' . str_replace('.', '`.`', $name) . '`';
    }
}
