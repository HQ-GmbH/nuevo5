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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Product streams, customer streams and combined filters that select by a record: the ids are in the stored conditions.
 * A category counts with all categories below it, because deleting a category deletes its subtree, a property with its
 * values.
 */
final class StreamConditionUsages implements UsageProvider
{
    private const CONDITIONS = [
        'manufacturer' => [
            'product-stream' => ['ManufacturerCondition', 'manufacturerIds'],
            'facet' => ['ManufacturerCondition', 'manufacturerIds'],
            'customer-stream' => ['(?:Not)?OrderedProductOfManufacturerCondition', 'manufacturerIds'],
        ],
        'category' => [
            'product-stream' => ['CategoryCondition', 'categoryIds'],
            'facet' => ['CategoryCondition', 'categoryIds'],
            'customer-stream' => ['(?:Not)?OrderedProductOfCategoryCondition', 'categoryIds'],
        ],
        'property-group' => ['product-stream' => ['PropertyCondition', 'valueIds'], 'facet' => ['PropertyCondition', 'valueIds']],
        'property-value' => ['product-stream' => ['PropertyCondition', 'valueIds'], 'facet' => ['PropertyCondition', 'valueIds']],
        'country' => ['customer-stream' => ['(?:HasAddressWithCountry|HasNoAddressWithCountry)Condition', 'countryIds']],
        'payment-method' => ['customer-stream' => ['(?:Not)?OrderedWithPaymentCondition', 'paymentIds']],
        'shipping-method' => ['customer-stream' => ['(?:Not)?OrderedWithDeliveryCondition', 'dispatchIds']],
    ];

    /**
     * Type => query for the conditions
     */
    private const QUERIES = [
        'product-stream' => 'SELECT id, conditions FROM s_product_streams WHERE conditions LIKE ? ORDER BY id',
        'customer-stream' => 'SELECT id, conditions FROM s_customer_streams WHERE conditions LIKE ? ORDER BY id',
        'facet' => 'SELECT id, facet AS conditions FROM s_search_custom_facet WHERE facet LIKE ? ORDER BY id',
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
        $records = $this->records($ids);
        $usages = [];
        foreach (self::CONDITIONS[$this->recordType] as $type => [$class, $property]) {
            $streams = [];
            $rows = $this->connection->fetchAllAssociative(self::QUERIES[$type], ['%' . $property . '%']);
            foreach ($rows as $row) {
                $selected = self::find(json_decode((string) $row['conditions'], true), $class, $property);
                foreach ($records as $id => $deleted) {
                    if (array_intersect($deleted, $selected) !== []) {
                        $streams[$id][] = (int) $row['id'];
                    }
                }
            }
            foreach ($streams as $id => $found) {
                $usages[$id][] = new Usage($type, \count($found), Usage::EFFECT_BLOCKS, \array_slice($found, 0, Usage::MAX_EXAMPLES), null, Usage::SUGGEST_REASSIGN);
            }
        }

        return $usages;
    }

    /**
     * Records that are gone when the record is deleted: itself, for a category the categories below it. The conditions
     * name the values of a property, not the property.
     *
     * @param list<int> $ids
     *
     * @return array<int, non-empty-list<int>> by id
     */
    private function records(array $ids): array
    {
        if ($this->recordType === 'property-group') {
            $values = [];
            foreach ($ids !== [] ? $this->connection->fetchAllAssociative('SELECT id, optionID FROM s_filter_values WHERE optionID IN (?)', [$ids], [ArrayParameterType::INTEGER]) : [] as $row) {
                $values[(int) $row['optionID']][] = (int) $row['id'];
            }

            return $values;
        }
        $records = [];
        foreach ($ids as $id) {
            $records[$id] = [$id];
        }
        if ($this->recordType === 'category' && $ids !== []) {
            foreach ($this->connection->fetchAllAssociative(
                "SELECT r.id AS record, c.id AS child FROM s_categories r JOIN s_categories c ON c.path LIKE CONCAT('%|', r.id, '|%') WHERE r.id IN (?)",
                [$ids],
                [ArrayParameterType::INTEGER]
            ) as $row) {
                $records[(int) $row['record']][] = (int) $row['child'];
            }
        }

        return $records;
    }

    /**
     * Conditions are objects by class name, sometimes with a suffix, and can contain other conditions; a combined filter
     * holds them as JSON text.
     *
     * @param string $class pattern of the class name without its namespace
     *
     * @return list<int>
     */
    private static function find(mixed $conditions, string $class, string $property): array
    {
        $found = [];
        foreach (\is_array($conditions) ? $conditions : [] as $name => $condition) {
            if ($name === 'conditions' && \is_string($condition)) {
                $condition = json_decode($condition, true);
            }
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
