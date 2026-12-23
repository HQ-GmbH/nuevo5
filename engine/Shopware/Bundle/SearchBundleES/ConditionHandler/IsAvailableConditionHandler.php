<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundleES\ConditionHandler;

use ONGR\ElasticsearchDSL\BuilderInterface;
use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\MatchAllQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\SearchBundle\Condition\IsAvailableCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundleES\PartialConditionHandlerInterface;
use Shopware\Bundle\SearchBundleES\VariantListing;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class IsAvailableConditionHandler implements PartialConditionHandlerInterface
{
    public function __construct(private readonly VariantListing $variantListing)
    {
    }

    /**
     * {@inheritdoc}
     */
    public function supports(CriteriaPartInterface $criteriaPart)
    {
        return $criteriaPart instanceof IsAvailableCondition;
    }

    /**
     * {@inheritdoc}
     */
    public function handleFilter(
        CriteriaPartInterface $criteriaPart,
        Criteria $criteria,
        Search $search,
        ShopContextInterface $context
    ) {
        if ($criteria->generatePartialFacets() || !$this->variantListing->isExpanded($criteria)) {
            $search->addQuery($this->getQuery($criteria), BoolQuery::FILTER);

            return;
        }

        // The filter values do not depend on the expanded variants: one available variant of the product is enough
        $search->addQuery($this->getProductQuery(), BoolQuery::FILTER);
        $search->addPostFilter($this->getQuery($criteria));
    }

    /**
     * {@inheritdoc}
     */
    public function handlePostFilter(
        CriteriaPartInterface $criteriaPart,
        Criteria $criteria,
        Search $search,
        ShopContextInterface $context
    ) {
        $search->addPostFilter($this->getQuery($criteria));
    }

    private function getQuery(Criteria $criteria): BuilderInterface
    {
        if ($this->variantListing->isExpanded($criteria)) {
            return $this->variantListing->withLegacy(
                new TermQuery('listing.variantAvailable', true),
                new TermQuery('hasAvailableVariant', true)
            );
        }

        return $this->getProductQuery();
    }

    /**
     * As in the database search: without "hideNoInStock" every product with an active variant is available.
     */
    private function getProductQuery(): BuilderInterface
    {
        return $this->variantListing->hidesSoldOut() ? new TermQuery('hasAvailableVariant', true) : new MatchAllQuery();
    }
}
