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

namespace Nuevo5\AdminApi\SearchSettings;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;

/**
 * Where filters and sortings are used, and product streams in combined filters. Categories and the search settings
 * lose a deleted filter or sorting; only the sorting all listings start with must be replaced first.
 */
final class ListingUsages implements UsageProvider
{
    /**
     * @param 'facet'|'sorting'|'product-stream' $recordType
     */
    public function __construct(private readonly Connection $connection, private readonly string $recordType)
    {
    }

    public function recordType(): string
    {
        return $this->recordType;
    }

    public function usages(array $ids): array
    {
        $usages = [];
        $streams = $this->recordType === 'product-stream' ? $this->streamFacets() : [];
        foreach ($ids as $id) {
            $found = match ($this->recordType) {
                'facet' => $this->chosen($id, 'facet_ids', 'searchFacets'),
                'sorting' => [...$this->chosen($id, 'sorting_ids', 'searchSortings'), ...$this->sorting($id)],
                'product-stream' => isset($streams[$id]) ? [self::usage('facet', $streams[$id], Usage::EFFECT_BLOCKS)] : [],
            };
            if ($found !== []) {
                $usages[$id] = $found;
            }
        }

        return $usages;
    }

    /**
     * @return list<Usage>
     */
    private function chosen(int $id, string $column, string $setting): array
    {
        $usages = [];
        $categories = $this->connection->fetchFirstColumn(sprintf('SELECT id FROM s_categories WHERE %s LIKE ? ORDER BY id', $column), ['%|' . $id . '|%']);
        if ($categories !== []) {
            $usages[] = self::usage('category', $categories, Usage::EFFECT_REMOVES);
        }
        $shops = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT v.shop_id FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ? AND v.value LIKE ? ORDER BY v.shop_id',
            [$setting, '%|' . $id . '|%']
        );
        if ($shops !== []) {
            $usages[] = self::usage('shop', $shops, Usage::EFFECT_REMOVES);
        }

        return $usages;
    }

    /**
     * @return list<Usage>
     */
    private function sorting(int $id): array
    {
        $usages = [];
        $values = $this->connection->fetchAllAssociative(
            "SELECT e.value AS standard, v.shop_id, v.value FROM s_core_config_elements e LEFT JOIN s_core_config_values v ON v.element_id = e.id WHERE e.name = 'defaultListingSorting'"
        );
        $count = 0;
        $own = array_filter($values, static fn (array $row): bool => (int) $row['shop_id'] === 1);
        foreach ($values as $row) {
            $count += $row['value'] !== null && self::number($row['value']) === $id ? 1 : 0;
        }
        if ($own === [] && $values !== [] && self::number($values[0]['standard']) === $id) {
            ++$count;
        }
        if ($count > 0) {
            $usages[] = new Usage('setting', $count, Usage::EFFECT_BLOCKS, [], null, Usage::SUGGEST_REASSIGN);
        }
        // They keep a copy of the sorting
        $streams = $this->connection->fetchFirstColumn('SELECT id FROM s_product_streams WHERE sorting_id = ? ORDER BY id', [$id]);
        if ($streams !== []) {
            $usages[] = self::usage('product-stream', $streams, Usage::EFFECT_REMOVES);
        }

        return $usages;
    }

    /**
     * Combined filters by the stream they use.
     *
     * @return array<int, non-empty-list<int>>
     */
    private function streamFacets(): array
    {
        $streams = [];
        foreach ($this->connection->fetchAllKeyValue("SELECT id, facet FROM s_search_custom_facet WHERE facet LIKE '%streamId%' ORDER BY id") as $facetId => $json) {
            $streamId = FacetDefinition::read((string) $json)->settings()['streamId'] ?? null;
            if (\is_int($streamId)) {
                $streams[$streamId][] = (int) $facetId;
            }
        }

        return $streams;
    }

    /**
     * @param non-empty-list<mixed> $ids
     */
    private static function usage(string $type, array $ids, string $effect): Usage
    {
        $examples = array_map('intval', \array_slice($ids, 0, Usage::MAX_EXAMPLES));

        return new Usage($type, \count($ids), $effect === Usage::EFFECT_BLOCKS ? Usage::EFFECT_BLOCKS : Usage::EFFECT_REMOVES, $examples, null, $effect === Usage::EFFECT_BLOCKS ? Usage::SUGGEST_REASSIGN : null);
    }

    private static function number(mixed $serialized): int
    {
        $value = \is_string($serialized) ? @unserialize($serialized, ['allowed_classes' => false]) : null;

        return is_numeric($value) ? (int) $value : 0;
    }
}
