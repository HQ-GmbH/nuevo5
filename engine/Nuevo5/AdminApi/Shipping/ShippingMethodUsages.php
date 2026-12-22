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

namespace Nuevo5\AdminApi\Shipping;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Payment\ProductExports;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Product exports that name a shipping method. Without it they would silently show the costs of another one. Orders are
 * checked in {@see \Nuevo5\AdminApi\Usage\CoreUsages}, customer streams in {@see \Nuevo5\AdminApi\Usage\StreamConditionUsages}.
 */
final class ShippingMethodUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection, private readonly ProductExports $exports)
    {
    }

    public function recordType(): string
    {
        return ShippingMethodWriter::TYPE;
    }

    public function usages(array $ids): array
    {
        $names = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM s_premium_dispatch WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        $usages = [];
        foreach ($this->exports->usingShippingMethods($names) as $id => $exports) {
            $usages[$id][] = new Usage('product-export', \count($exports), Usage::EFFECT_BLOCKS, \array_slice(array_keys($exports), 0, Usage::MAX_EXAMPLES), suggestion: Usage::SUGGEST_REASSIGN);
        }

        return $usages;
    }
}
