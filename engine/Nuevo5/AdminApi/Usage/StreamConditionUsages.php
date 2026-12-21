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

namespace Nuevo5\AdminApi\Usage;

use Doctrine\DBAL\Connection;

/**
 * Product streams that select articles by a record: the ids are in the stored conditions of the stream.
 */
final class StreamConditionUsages implements UsageProvider
{
    private const CONDITIONS = [
        'manufacturer' => ['ManufacturerCondition', 'manufacturerIds'],
        'category' => ['CategoryCondition', 'categoryIds'],
        'property-value' => ['PropertyCondition', 'valueIds'],
    ];

    public function __construct(private readonly Connection $connection, private readonly string $recordType)
    {
    }

    public function recordType(): string
    {
        return $this->recordType;
    }

    public function usages(array $ids): array
    {
        [$class, $property] = self::CONDITIONS[$this->recordType];
        $streams = [];
        $rows = $this->connection->fetchAllAssociative('SELECT id, conditions FROM s_product_streams WHERE conditions LIKE ? ORDER BY id', ['%' . $class . '%']);
        foreach ($rows as $row) {
            foreach (array_intersect($ids, self::find(json_decode((string) $row['conditions'], true), $class, $property)) as $id) {
                $streams[$id][] = (int) $row['id'];
            }
        }

        return array_map(static fn (array $found): array => [
            new Usage('product-stream', \count($found), Usage::EFFECT_BLOCKS, \array_slice($found, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN),
        ], $streams);
    }

    /**
     * Conditions are objects by class name, sometimes with a suffix, and can contain other conditions.
     *
     * @return list<int>
     */
    private static function find(mixed $conditions, string $class, string $property): array
    {
        $found = [];
        foreach (\is_array($conditions) ? $conditions : [] as $name => $condition) {
            if (!\is_array($condition)) {
                continue;
            }
            if (\is_string($name) && preg_match('/(^|\\\\)' . $class . '(\||$)/D', $name) === 1 && \is_array($condition[$property] ?? null)) {
                foreach ($condition[$property] as $id) {
                    if (is_numeric($id)) {
                        $found[] = (int) $id;
                    }
                }
            } else {
                array_push($found, ...self::find($condition, $class, $property));
            }
        }

        return array_values(array_unique($found));
    }
}
