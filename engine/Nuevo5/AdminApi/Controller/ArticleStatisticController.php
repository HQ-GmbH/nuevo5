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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Sales of an article per month (step C3c11, docs/BACKEND-ARCHITEKTUR.md), as the tab "Statistik" of the Ext JS
 * article module (Shopware_Controllers_Backend_Article::getStatisticAction and getChartData).
 *
 * Same data as there: order positions of the article (s_order_details.articleID, modus 0 = product) of orders
 * without status -1 ("cancelled") and 4 ("cancelled/rejected"), by order time. The Ext JS module summed the stored
 * position prices (price * quantity), which are gross or net depending on the order; here every month has the
 * gross and the net amount, each converted to the default currency with the factor of the order. Every month of
 * the range is listed, also those without sales; at most 120 months.
 *
 * Privilege: "article" / "read", as the tab in the Ext JS module.
 */
final class ArticleStatisticController
{
    public const MAX_MONTHS = 120;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const HIDDEN_STATUS = '-1, 4';

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Sales per month between "from" and "to" (Y-m-d, default: the last twelve months up to today), optionally only of
     * one variant ("variantId").
     *
     * @return array{from: string, to: string, currency: array{name: string, symbol: string}, months: list<array{month: string, gross: float, net: float, quantity: int, orders: int}>, total: array{gross: float, net: float, quantity: int, orders: int}}
     */
    #[AdminRoute(path: '/articles/{id}/statistic', methods: ['GET'], name: 'articles.statistic', acl: 'article:read', requirements: self::ID, query: ['from', 'to', 'variantId'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $today = new DateTimeImmutable('today');
        $to = self::date($request->query->get('to'), $today, 'to');
        $from = self::date($request->query->get('from'), $to->modify('first day of this month')->modify('-11 months'), 'from');
        $months = self::months($from, $to);

        $where = 'd.articleID = :article AND d.modus = 0 AND o.status NOT IN (' . self::HIDDEN_STATUS . ') AND o.ordertime >= :from AND o.ordertime < :until';
        $params = ['article' => $id, 'from' => $from->format('Y-m-d'), 'until' => $to->modify('+1 day')->format('Y-m-d')];
        $variantId = $request->query->get('variantId');
        if ($variantId !== null) {
            if (!\is_string($variantId) || preg_match('/^[1-9][0-9]{0,9}$/', $variantId) !== 1) {
                throw ProblemException::badRequest('"variantId" must be a positive whole number.');
            }
            $where .= ' AND d.articleDetailID = :variant';
            $params['variant'] = (int) $variantId;
        }

        // Positions of net orders (net = 1) and tax-free orders store net prices, the others gross prices
        $rows = $this->connection->fetchAllAssociative(
            "SELECT DATE_FORMAT(o.ordertime, '%Y-%m') AS month,
                SUM(d.price * d.quantity * CASE WHEN o.taxfree = 0 AND o.net = 1 THEN 1 + d.tax_rate / 100 ELSE 1 END
                    / CASE WHEN o.currencyFactor > 0 THEN o.currencyFactor ELSE 1 END) AS gross,
                SUM(d.price * d.quantity / CASE WHEN o.taxfree = 0 AND o.net = 0 THEN 1 + d.tax_rate / 100 ELSE 1 END
                    / CASE WHEN o.currencyFactor > 0 THEN o.currencyFactor ELSE 1 END) AS net,
                SUM(d.quantity) AS quantity,
                COUNT(DISTINCT o.id) AS orders
             FROM s_order_details d
             INNER JOIN s_order o ON o.id = d.orderID
             WHERE " . $where . '
             GROUP BY month',
            $params
        );
        $byMonth = [];
        foreach ($rows as $row) {
            $byMonth[(string) $row['month']] = $row;
        }

        $result = [];
        $total = ['gross' => 0.0, 'net' => 0.0, 'quantity' => 0, 'orders' => 0];
        foreach ($months as $month) {
            $row = $byMonth[$month] ?? [];
            $item = [
                'month' => $month,
                'gross' => round((float) ($row['gross'] ?? 0), 2),
                'net' => round((float) ($row['net'] ?? 0), 2),
                'quantity' => (int) ($row['quantity'] ?? 0),
                'orders' => (int) ($row['orders'] ?? 0),
            ];
            $result[] = $item;
            $total['gross'] += $item['gross'];
            $total['net'] += $item['net'];
            $total['quantity'] += $item['quantity'];
            $total['orders'] += $item['orders'];
        }
        $total['gross'] = round($total['gross'], 2);
        $total['net'] = round($total['net'], 2);

        $currency = $this->connection->fetchAssociative('SELECT name, templatechar FROM s_core_currencies WHERE standard = 1 ORDER BY id LIMIT 1');

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'currency' => [
                'name' => (string) ($currency['name'] ?? ''),
                // Stored as HTML for the storefront ("&euro;"); the page shows it as text
                'symbol' => html_entity_decode((string) ($currency['templatechar'] ?? ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'),
            ],
            'months' => $result,
            'total' => $total,
        ];
    }

    /**
     * Months ("Y-m") from the month of $from to the month of $to; 400 if the range is reversed or longer than
     * MAX_MONTHS.
     *
     * @return list<string>
     */
    public static function months(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($from > $to) {
            throw ProblemException::badRequest('"from" must not be after "to".');
        }
        $first = $from->modify('first day of this month');
        $last = $to->modify('first day of this month');
        $count = ((int) $last->format('Y') - (int) $first->format('Y')) * 12 + (int) $last->format('n') - (int) $first->format('n') + 1;
        if ($count > self::MAX_MONTHS) {
            throw ProblemException::badRequest(sprintf('The range must not be longer than %d months.', self::MAX_MONTHS));
        }
        $months = [];
        for ($i = 0, $month = $first; $i < $count; ++$i, $month = $month->modify('+1 month')) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    private static function date(mixed $value, DateTimeImmutable $default, string $name): DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $date = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ProblemException::badRequest(sprintf('"%s" must be a date in the form YYYY-MM-DD.', $name));
        }

        return $date;
    }
}
