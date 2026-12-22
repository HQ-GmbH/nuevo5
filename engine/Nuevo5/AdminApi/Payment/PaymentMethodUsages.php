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

namespace Nuevo5\AdminApi\Payment;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * What stands against deleting a payment method besides orders and customers ({@see \Nuevo5\AdminApi\Usage\CoreUsages}):
 * the basic setting for the fallback and product exports. Payment data customers have stored is deleted with it.
 */
final class PaymentMethodUsages implements UsageProvider
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FallbackPayment $fallback,
        private readonly ProductExports $exports,
    ) {
    }

    public function recordType(): string
    {
        return 'payment-method';
    }

    public function usages(array $ids): array
    {
        $usages = [];
        $fallback = $this->fallback->shops();
        foreach ($ids as $id) {
            if (isset($fallback[$id])) {
                $usages[$id][] = new Usage('payment-fallback', \count($fallback[$id]), Usage::EFFECT_BLOCKS, suggestion: Usage::SUGGEST_REASSIGN);
            }
        }
        $names = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_paymentmeans WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $id => $name) {
            $names[(int) $id] = (string) $name;
        }
        foreach ($this->exports->using($names) as $id => $exports) {
            $usages[$id][] = new Usage('product-export', \count($exports), Usage::EFFECT_BLOCKS, \array_slice(array_keys($exports), 0, Usage::MAX_EXAMPLES), suggestion: Usage::SUGGEST_REASSIGN);
        }
        foreach ($this->connection->fetchAllKeyValue(
            'SELECT payment_mean_id, COUNT(*) FROM s_core_payment_data WHERE payment_mean_id IN (?) GROUP BY payment_mean_id',
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $id => $count) {
            $usages[(int) $id][] = new Usage('payment-data', (int) $count, Usage::EFFECT_REMOVES);
        }

        return $usages;
    }
}
