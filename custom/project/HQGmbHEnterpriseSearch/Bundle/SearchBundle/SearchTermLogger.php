<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundle;

use Shopware\Bundle\SearchBundleDBAL\SearchTerm\SearchTermLoggerInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchResult;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Doctrine\DBAL\Connection;

/**
 * Description of SearchTermLogger
 *
 * @author christopher
 */
class SearchTermLogger implements SearchTermLoggerInterface {

    /**
     *
     * @var SearchTermLoggerInterface
     */
    private $decorated;

    /**
     *
     * @var Connection
     */
    private $connection;

    public function __construct(SearchTermLoggerInterface $decorated, Connection $connection) {
        $this->decorated = $decorated;
        $this->connection = $connection;
    }

    public function logResult(Criteria $criteria, ProductNumberSearchResult $result, Shop $shop) {
        $this->decorated->logResult($criteria, $result, $shop);
        if (!$criteria->hasCondition('search'))
            return;
        $this->logStatistics($criteria, $result, $shop);
    }

    private function logStatistics(Criteria $criteria, ProductNumberSearchResult $result, Shop $shop) {
        $sql = 'INSERT INTO `s_plugin_hq_enterprise_search_statistics` (`shopId`, `searchTerm`, `firstSearchDate`, `lastSearchDate`, `searchesCount`, `resultsCount`, `minScore`, `avgScore`, `maxScore`, `suggestions`)
                VALUES (:shopId, :searchTerm, :searchDate, :searchDate, :searchesCount, :resultsCount, :minScore, :avgScore, :maxScore, :suggestions)
                ON DUPLICATE KEY UPDATE `lastSearchDate` = :searchDate, `searchesCount` = `searchesCount` +1, `resultsCount` = :resultsCount, `minScore` = :minScore, `avgScore` = :avgScore, `maxScore` = :maxScore, `suggestions`=:suggestions;';
        $term = $criteria->getCondition('search')->getTerm();
        $suggestions = 0;
        if ($criteria->hasFacet('hq_enterprise_search_suggestion')) {

            $facets = $result->getFacets();
            foreach ($facets AS $facet) {
                if ($facet->getFacetName() == 'hq_enterprise_search_suggestion') {
                    $suggestion = $facet->getAttribute('suggestion');
                    $suggestions = (int) ($suggestion['count'] ?? 0);
                    break;
                }
            }
        }

        $min = 0;
        $max = 0;
        $avg = [];
        foreach ($result->getProducts() AS $product) {
            if (!$product->hasAttribute('elastic_search'))
                continue;
            $att = $product->getAttribute('elastic_search');
            $score = null != $att->get('score') ? $att->get('score') : 0;        
            $min = $min>0?min($min, $score):$score;
            $max = max($max, $score);
            $avg[] = $score;
        }
        $avg = $avg === [] ? 0 : array_sum($avg) / \count($avg);

        $this->connection->executeStatement(
                $sql, [
            'shopId' => $shop->getId(),
            'searchTerm' => $term,
            'searchDate' => (new \DateTime())->format('Y-m-d H:i:s'),
            'searchesCount' => 1,
            'resultsCount' => $result->getTotalCount(),
            'suggestions' => $suggestions,
            'minScore' => $min,
            'avgScore' => $avg,
            'maxScore' => $max,
                ]
        );
    }

}
