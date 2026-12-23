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
 * lose a deleted filter or sorting; only the sorting all listings start with and that of a shopping world filled with
 * articles must be replaced first.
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
        $shops = [];
        foreach ($this->values($setting) as $shop => $value) {
            if (str_contains($value, '|' . $id . '|')) {
                $shops[] = $shop;
            }
        }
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
        $count = \count(array_filter($this->values('defaultListingSorting'), static fn (string $value): bool => (int) $value === $id));
        if ($count > 0) {
            $label = $this->connection->fetchOne("SELECT label FROM s_core_config_elements WHERE name = 'defaultListingSorting'");
            $usages[] = new Usage('setting', $count, Usage::EFFECT_BLOCKS, [], $label !== false ? (string) $label : null, Usage::SUGGEST_REASSIGN);
        }
        // Order of the articles in free areas of shopping worlds
        $emotions = $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE preview_id IS NULL AND autofill REGEXP ? ORDER BY id', ['"sortingId":' . $id . '[^0-9]']);
        if ($emotions !== []) {
            $usages[] = self::usage('emotion', $emotions, Usage::EFFECT_BLOCKS);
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

    /**
     * Values of a basic setting by shop; the default counts for the first shop, whose value the others inherit.
     *
     * @return array<int, string>
     */
    private function values(string $setting): array
    {
        $values = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT 0 AS own, 1 AS shop, e.value FROM s_core_config_elements e WHERE e.name = ?
             UNION ALL
             SELECT 1 AS own, v.shop_id AS shop, v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = ?
             ORDER BY own',
            [$setting, $setting]
        ) as $row) {
            $value = @unserialize((string) $row['value'], ['allowed_classes' => false]);
            $values[(int) $row['shop']] = \is_scalar($value) ? (string) $value : '';
        }

        return $values;
    }
}
