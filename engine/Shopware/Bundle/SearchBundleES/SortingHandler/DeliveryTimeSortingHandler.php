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

namespace Shopware\Bundle\SearchBundleES\SortingHandler;

use DateTimeImmutable;
use DateTimeZone;
use Nuevo5\Components\DeliveryTime\DeliveryTimeKey;
use ONGR\ElasticsearchDSL\Search;
use ONGR\ElasticsearchDSL\Sort\FieldSort;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\CriteriaPartInterface;
use Shopware\Bundle\SearchBundle\Sorting\DeliveryTimeSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundleES\HandlerInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class DeliveryTimeSortingHandler implements HandlerInterface
{
    /**
     * Same order as DeliveryTimeKey::forSorting(). A script, because the days until the release date depend on today.
     * Without the fields (index built before they existed) every product counts as one without delivery time.
     */
    private const SCRIPT = <<<'PAINLESS'
if (doc.containsKey('deliveryTime.releaseDay') && doc['deliveryTime.releaseDay'].size() > 0) {
    long days = doc['deliveryTime.releaseDay'].value - params.today;
    if (days > 0) {
        return params.sign * Math.min(days, params.maxDays);
    }
}
if (!doc.containsKey('deliveryTime.sortKey') || doc['deliveryTime.sortKey'].size() == 0) {
    return params.none;
}
long key = doc['deliveryTime.sortKey'].value;
return key > params.maxDays ? key : params.sign * key;
PAINLESS;

    /**
     * {@inheritdoc}
     */
    public function supports(CriteriaPartInterface $criteriaPart)
    {
        return $criteriaPart instanceof DeliveryTimeSorting;
    }

    /**
     * {@inheritdoc}
     */
    public function handle(
        CriteriaPartInterface $criteriaPart,
        Criteria $criteria,
        Search $search,
        ShopContextInterface $context
    ) {
        if ($criteriaPart instanceof DeliveryTimeSorting) {
            $search->addSort($this->getSorting($criteriaPart));
        }
    }

    private function getSorting(DeliveryTimeSorting $sorting): FieldSort
    {
        // Date of the shop's time zone, counted like DATEDIFF(…, '1970-01-01')
        $today = new DateTimeImmutable((new DateTimeImmutable())->format('Y-m-d'), new DateTimeZone('UTC'));

        return new FieldSort('_script', 'asc', [
            'type' => 'number',
            'script' => [
                'lang' => 'painless',
                'source' => self::SCRIPT,
                'params' => [
                    'today' => intdiv($today->getTimestamp(), 86400),
                    'sign' => strtoupper($sorting->getDirection()) === SortingInterface::SORT_DESC ? -1 : 1,
                    'maxDays' => DeliveryTimeKey::MAX_DAYS,
                    'none' => DeliveryTimeKey::NONE,
                ],
            ],
        ]);
    }
}
