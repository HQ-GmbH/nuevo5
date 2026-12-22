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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Partner\PartnerDetails;
use Nuevo5\AdminApi\Report\DayRange;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Symfony\Component\HttpFoundation\Request;

/**
 * Orders, turnover and commission of a partner (docs/backend/banners-partners.md), privilege "statistic" of the
 * resource "partner". Amounts are net, without shipping costs and in the default currency. The commission is always
 * calculated with the current rate of the partner, as in the account of the customer.
 */
final class PartnerStatisticController
{
    /**
     * Ten years by month, two years by week
     */
    public const MAX_DAYS = ['month' => 3660, 'week' => 735];

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly PartnerDetails $details,
        private readonly OrderLabels $labels,
        private readonly EntityTypeRegistry $entities,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'o.id', ListColumn::TYPE_INTEGER),
            new ListColumn('orderTime', 'o.ordertime', ListColumn::TYPE_DATETIME),
            new ListColumn('number', 'o.ordernumber', searchable: true),
            new ListColumn('orderStatusId', 'o.status', ListColumn::TYPE_INTEGER),
            new ListColumn('netAmount', PartnerDetails::NET_AMOUNT, ListColumn::TYPE_DECIMAL),
        ], '-orderTime', 'o.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/partners/{id}/orders/schema', methods: ['GET'], name: 'partners.orders.schema', acl: 'partner:statistic', requirements: self::ID)]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * Orders that count for the partner. Customers are named only with the right to see customers or orders.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/partners/{id}/orders', methods: ['GET'], name: 'partners.orders.list', acl: 'partner:statistic', requirements: self::ID, query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('partnerbestellungen', personalData: true)]
    public function orders(Request $request, AdminApiContext $context): array
    {
        $partner = $this->details->row((int) $request->attributes->get('id'));
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('o.id', 'o.ordertime', 'o.ordernumber', 'o.status', PartnerDetails::NET_AMOUNT . ' AS net_amount', PartnerDetails::CURRENCY . ' AS currency', 'u.id AS customer_id', 'u.customernumber', 'u.firstname', 'u.lastname')
            ->from('s_order', 'o')
            ->leftJoin('o', 's_user', 'u', 'u.id = o.userID');
        $builder->where("o.partnerID <> '' AND o.partnerID = " . $builder->createNamedParameter((string) $partner['idcode']))->andWhere(PartnerDetails::COUNTED);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $states = $this->labels->forUser($context)->states()['state'];
        $withCustomer = RegisteredRights::isAllowed($context, $this->entities->get('customer')?->rights());
        $data = [];
        foreach ($rows as $row) {
            $known = $withCustomer && $row['customer_id'] !== null;
            $data[] = [
                'id' => (int) $row['id'],
                'orderTime' => $row['ordertime'] !== null ? (string) $row['ordertime'] : null,
                'number' => (string) $row['ordernumber'],
                'orderStatusId' => (int) $row['status'],
                'orderStatus' => OrderLabels::state($states, (int) $row['status'])['name'],
                'netAmount' => round((float) $row['net_amount'], 2),
                'commission' => round((float) $row['net_amount'] * (float) $partner['percent'] / 100, 2),
                'currency' => $row['currency'] !== null ? (string) $row['currency'] : null,
                'customerId' => $known ? (int) $row['customer_id'] : null,
                'customerNumber' => $known ? (string) $row['customernumber'] : null,
                'customer' => $known ? trim($row['firstname'] . ' ' . $row['lastname']) : null,
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Totals and values per month or week, those without orders included; the last twelve months without "from" and "to".
     *
     * @return array{from: string, to: string, interval: 'month'|'week', currency: string|null, percent: float, orders: int, turnover: float, commission: float, steps: list<array{start: string, orders: int, turnover: float, commission: float}>}
     */
    #[AdminRoute(path: '/partners/{id}/statistic', methods: ['GET'], name: 'partners.statistic', acl: 'partner:statistic', requirements: self::ID, query: ['from', 'interval', 'to'])]
    public function statistic(Request $request, AdminApiContext $context): array
    {
        $partner = $this->details->row((int) $request->attributes->get('id'));
        $interval = $request->query->all()['interval'] ?? 'month';
        if ($interval !== 'month' && $interval !== 'week') {
            throw ProblemException::badRequest('"interval" must be "month" or "week".');
        }
        $range = DayRange::fromRequest($request, 'first day of -11 months', self::MAX_DAYS[$interval]);
        $percent = (float) $partner['percent'];
        $rows = $this->connection->fetchAllAssociativeIndexed(
            // ISO weeks: %x-%v is "o-W" of PHP
            "SELECT DATE_FORMAT(o.ordertime, '" . ($interval === 'week' ? '%x-%v' : '%Y-%m') . "') AS step, COUNT(*) AS number, SUM(" . PartnerDetails::NET_AMOUNT . ") AS turnover
             FROM s_order o WHERE o.partnerID <> '' AND o.partnerID = ? AND " . PartnerDetails::COUNTED . ' AND o.ordertime >= ? AND o.ordertime < ? GROUP BY step',
            [(string) $partner['idcode'], $range->from->format('Y-m-d'), $range->until()]
        );
        $steps = [];
        $orders = 0;
        $turnover = 0.0;
        foreach ($range->steps($interval) as $start) {
            $row = $rows[$start->format($interval === 'week' ? 'o-W' : 'Y-m')] ?? ['number' => 0, 'turnover' => 0];
            $amount = (float) $row['turnover'];
            $orders += (int) $row['number'];
            $turnover += $amount;
            $steps[] = ['start' => $start->format('Y-m-d'), 'orders' => (int) $row['number'], 'turnover' => round($amount, 2), 'commission' => round($amount * $percent / 100, 2)];
        }
        $currency = $this->connection->fetchOne('SELECT ' . PartnerDetails::CURRENCY);

        return [
            'from' => $range->from->format('Y-m-d'),
            'to' => $range->to->format('Y-m-d'),
            'interval' => $interval,
            'currency' => \is_string($currency) ? $currency : null,
            'percent' => $percent,
            'orders' => $orders,
            'turnover' => round($turnover, 2),
            'commission' => round($turnover * $percent / 100, 2),
            'steps' => $steps,
        ];
    }
}
