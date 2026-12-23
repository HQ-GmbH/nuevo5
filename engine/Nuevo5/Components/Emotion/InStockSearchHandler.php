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

namespace Nuevo5\Components\Emotion;

use ONGR\ElasticsearchDSL\Query\Compound\BoolQuery;
use ONGR\ElasticsearchDSL\Query\TermLevel\TermQuery;
use ONGR\ElasticsearchDSL\Search;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundleES\PartialConditionHandlerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Search server. The indexed value is about the article, as in InStockConditionHandler.
 */
final class InStockSearchHandler implements PartialConditionHandlerInterface
{
    public function supports(CriteriaPartInterface $criteriaPart): bool
    {
        return $criteriaPart instanceof InStockCondition;
    }

    public function handleFilter(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context): void
    {
        $search->addQuery(self::query(), BoolQuery::FILTER);
    }

    public function handlePostFilter(CriteriaPartInterface $criteriaPart, Criteria $criteria, Search $search, ShopContextInterface $context): void
    {
        $search->addPostFilter(self::query());
    }

    private static function query(): TermQuery
    {
        return new TermQuery('hasAvailableVariant', true);
    }
}
