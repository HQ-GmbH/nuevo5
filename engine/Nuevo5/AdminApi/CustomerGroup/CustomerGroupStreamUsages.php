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

namespace Nuevo5\AdminApi\CustomerGroup;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Customer streams with a condition on a customer group. The conditions are JSON with the IDs of the groups.
 */
final class CustomerGroupStreamUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function recordType(): string
    {
        return 'customer-group';
    }

    public function usages(array $ids): array
    {
        $streams = $this->connection->fetchAllAssociative("SELECT id, conditions FROM s_customer_streams WHERE conditions LIKE '%InCustomerGroupCondition%' ORDER BY id");
        $found = [];
        foreach ($streams as $stream) {
            foreach (array_intersect($ids, self::groupIds((string) $stream['conditions'])) as $id) {
                $found[$id][] = (int) $stream['id'];
            }
        }

        return array_map(static fn (array $streamIds): array => [
            new Usage('customer-stream', \count($streamIds), Usage::EFFECT_BLOCKS, \array_slice($streamIds, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN),
        ], $found);
    }

    /**
     * @return list<int>
     */
    public static function groupIds(string $conditions): array
    {
        $decoded = json_decode($conditions, true);
        $ids = [];
        foreach (\is_array($decoded) ? $decoded : [] as $class => $values) {
            if (!\is_string($class) || !str_ends_with($class, 'InCustomerGroupCondition') || !\is_array($values)) {
                continue;
            }
            foreach (\is_array($values['ids'] ?? null) ? $values['ids'] : [] as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
