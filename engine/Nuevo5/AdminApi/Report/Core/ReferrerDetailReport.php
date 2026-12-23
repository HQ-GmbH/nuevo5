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

use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Report\AnalyticsSource;
use Nuevo5\AdminApi\Report\ReportQuery;

/**
 * Report about one website of the report "referrers", which {@see ReportQuery::$parent} names.
 */
abstract class ReferrerDetailReport extends CoreReport
{
    /**
     * Addresses of the website with their number, table alias "referrers".
     */
    protected function addresses(ReportQuery $query): QueryBuilder
    {
        $builder = $this->source->builder()
            ->select('COUNT(referrers.id) AS count', 'referrers.referer AS referrer')
            ->from('s_statistics_referer', 'referrers')
            ->andWhere("referrers.referer LIKE 'http%//%'")
            ->andWhere(ReferrerHosts::expression('referrers.referer') . ' REGEXP :selectedReferrer')
            ->setParameter('selectedReferrer', '^(.*@)?(www[.])?' . preg_quote(self::website($query)) . '(:[0-9]*)?([?#].*)?$')
            ->groupBy('referrers.referer');

        return AnalyticsSource::period($builder, 'referrers.datum', $query);
    }

    protected static function website(ReportQuery $query): string
    {
        if ($query->parent === null || trim($query->parent) === '') {
            throw ProblemException::badRequest('"parent" must be the website of the report "referrers".');
        }

        return strtolower($query->parent);
    }

    /**
     * @return list<array{parent: string, label: string}>
     */
    protected static function websitePath(ReportQuery $query): array
    {
        $website = self::website($query);

        return [['parent' => $website, 'label' => $website]];
    }
}
