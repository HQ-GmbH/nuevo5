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

namespace HQGmbHEnterpriseSearch\Bundle\SearchBundleES;

use Elasticsearch\Client;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\ESIndexingBundle\IndexFactoryInterface;
use Shopware\Bundle\SearchBundle\Condition\SearchTermCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductSearchInterface;
use Shopware\Bundle\StoreFrontBundle\Struct;
use HQGmbHEnterpriseSearch\Components\ElasticSuggester;

/**
 * Description of SearchSuggestion
 *
 * @author christopher
 */
class SearchSuggestion implements ProductSearchInterface {

    /**
     * @var ProductSearchInterface
     */
    private $coreService;

    /**
     *
     * @var ElasticSuggester
     */
    private $suggest;

    /**
     * @param ElasticSuggester $suggest
     * @param ProductSearchInterface $coreService
     */
    public function __construct(
    ElasticSuggester $suggest, ProductSearchInterface $coreService) {
        $this->coreService = $coreService;
        $this->suggest = $suggest;
    }

    public function search(Criteria $criteria, Struct\ProductContextInterface $context) {
        
        $result = $this->coreService->search($criteria, $context);

        if ($criteria->hasCondition('search')) {
            $suggestion = $this->suggest->getSuggestion($criteria->getCondition('search')->getTerm(), $context);

            $result->addAttribute(
                    'swag_elastic_search', new Struct\Attribute(['suggestion' => $suggestion])
            );
        }

        return $result;
    }
}
