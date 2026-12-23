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

namespace Nuevo5\AdminApi\Report\Core;

use DateTimeImmutable;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Report\ReportQuery;

/**
 * Common parts of the reports of abandoned carts (table alias "basket"). The shop deletes the positions of a cart with the
 * order, so what is left was not ordered. Carts somebody has added an article to within the last 24 hours do not count yet.
 *
 * Carts have no shop, so these reports cannot be limited to shops.
 */
abstract class BasketReport extends CoreReport
{
    private const RUNNING = '-24 hours';

    /**
     * Positions store the price the customer has seen: gross, or net for customer groups with net prices (then both
     * prices are equal). In the default currency.
     */
    private const GROSS = 'CASE WHEN basket.tax_rate > 0 AND ABS(basket.price - basket.netprice) < 0.0001 THEN basket.netprice * (1 + basket.tax_rate / 100) ELSE basket.price END';

    private const FACTOR = 'CASE WHEN basket.currencyFactor > 0 THEN basket.currencyFactor ELSE 1 END';

    public function rights(): array
    {
        return [['canceledorder', 'read']];
    }

    /**
     * Articles in abandoned carts, by the day they were put in. The period is compared with the plain column, so that its
     * index is used.
     */
    protected function baskets(ReportQuery $query): QueryBuilder
    {
        $running = new DateTimeImmutable(self::RUNNING);

        return $this->source->builder()
            ->from('s_order_basket', 'basket')
            ->where('basket.modus = 0')
            ->andWhere('basket.datum >= :fromDate')
            ->andWhere('basket.datum < :toDate')
            ->andWhere('basket.sessionID NOT IN (SELECT running.sessionID FROM s_order_basket running WHERE running.datum >= :runningSince AND running.sessionID IS NOT NULL)')
            ->setParameter('fromDate', $query->from->format('Y-m-d H:i:s'))
            ->setParameter('toDate', min($query->until, $running)->format('Y-m-d H:i:s'))
            ->setParameter('runningSince', $running->format('Y-m-d H:i:s'));
    }

    protected static function value(ReportQuery $query): string
    {
        return 'basket.quantity * ' . ($query->net ? 'basket.netprice' : '(' . self::GROSS . ')') . ' / ' . self::FACTOR;
    }
}
