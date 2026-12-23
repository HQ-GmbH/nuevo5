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

namespace Shopware\Bundle\SearchBundleES;

use Elasticsearch\Client;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermsQuery;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\ESIndexingBundle\Struct\ProductListing;
use Shopware\Bundle\SearchBundle\Criteria;

/**
 * Asks the search server which variant is the first one of every entry of a list, if the filters depend on the variant
 * and the index therefore cannot know it (VariantListing::needsSelection()).
 */
class VariantSelector
{
    /**
     * Entries of one request, below the limit "search.max_buckets".
     */
    private const PAGE_SIZE = 10000;

    /**
     * Smaller than "index.max_terms_count".
     */
    private const MAX_TERMS = 50000;

    public function __construct(
        private readonly Client $client,
        private readonly VariantListing $variantListing
    ) {
    }

    /**
     * Restricts the list to the first variants; the filters of the search stay as they are.
     */
    public function select(string $index, Search $search, Criteria $criteria): void
    {
        if (!$this->variantListing->needsSelection($criteria)) {
            return;
        }

        if ($this->variantListing->getState($criteria) !== ProductListing::STATE_ACTIVE) {
            $search->addPostFilter($this->variantListing->withLegacy(new TermQuery('listing.variantAvailable', true)));
        }
        $selected = new BoolQuery();
        $variantIds = $this->getFirstVariants($index, $search, $criteria);
        foreach (array_chunk($variantIds, self::MAX_TERMS) ?: [[]] as $chunk) {
            $selected->add(new TermsQuery('variantId', $chunk), BoolQuery::SHOULD);
        }
        $search->addPostFilter($this->variantListing->withLegacy($selected));
    }

    /**
     * @return list<int>
     */
    private function getFirstVariants(string $index, Search $search, Criteria $criteria): array
    {
        $hits = new BoolQuery();
        foreach ([$search->getQueries(), $search->getPostFilters()] as $query) {
            if ($query instanceof BoolQuery && $query->getQueries() !== []) {
                $hits->add($query, BoolQuery::FILTER);
            }
        }
        $entries = [
            'size' => self::PAGE_SIZE,
            'sources' => [
                ['entry' => ['terms' => ['field' => 'listing.keys.' . ProductListing::groupKey($this->variantListing->getExpandedGroups($criteria)) . '.keyword']]],
            ],
        ];

        $variantIds = [];
        do {
            $data = $this->client->search([
                'index' => $index,
                'body' => [
                    'size' => 0,
                    'query' => $hits->toArray(),
                    'aggs' => [
                        'entries' => [
                            'composite' => $entries,
                            'aggs' => ['first' => ['min' => ['field' => 'variantId']]],
                        ],
                    ],
                ],
            ]);
            $buckets = $data['aggregations']['entries']['buckets'] ?? [];
            foreach ($buckets as $bucket) {
                $variantIds[] = (int) $bucket['first']['value'];
            }
            $entries['after'] = $data['aggregations']['entries']['after_key'] ?? null;
        } while ($entries['after'] !== null && \count($buckets) === self::PAGE_SIZE);

        return $variantIds;
    }
}
