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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\Math\Rounding;

class Shopware_Controllers_Backend_Overview extends Shopware_Controllers_Backend_ExtJs
{
    public function getOrderSummaryAction()
    {
        $timeStamp = (int) mktime(0, 0, 0, (int) date('m'), 1, (int) date('Y'));
        $startDate = $this->Request()->getParam('fromDate', date('Y-m-d', $timeStamp));
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));

        // The days of all three sources, a day with orders but without visitors counts as well
        $sql = '
            SELECT
                visitors.visits AS visits,
                visitors.hits AS hits,
                orders.order_count AS countOrders,
                customers.new_customer_count AS countUsers,
                customers.new_customer_order_count AS countCustomers,
                orders.amount AS amount,
                days.day AS `date`
            FROM (
                SELECT datum AS day FROM s_statistics_visitors WHERE datum >= :startDate AND datum <= :endDate
                UNION
                SELECT DATE(ordertime) FROM s_order WHERE status NOT IN (-1, 4) AND DATE(ordertime) >= :startDate AND DATE(ordertime) <= :endDate
                UNION
                SELECT DATE(firstlogin) FROM s_user WHERE DATE(firstlogin) >= :startDate AND DATE(firstlogin) <= :endDate
            ) AS days
            LEFT JOIN (
                SELECT datum, SUM(uniquevisits) AS visits, SUM(pageimpressions) AS hits
                FROM s_statistics_visitors
                WHERE datum >= :startDate AND datum <= :endDate
                GROUP BY datum
            ) AS visitors
                ON visitors.datum = days.day
            LEFT JOIN (
                SELECT COUNT(id) AS order_count, SUM(invoice_amount / currencyFactor) AS amount, DATE(ordertime) AS order_date
                FROM s_order
                WHERE status NOT IN (-1, 4)
                GROUP BY DATE(ordertime)
            ) AS orders
                ON orders.order_date = days.day
            LEFT JOIN (
                SELECT
                    COUNT(DISTINCT s_user.id) AS new_customer_count,
                    COUNT(DISTINCT s_order.id) AS new_customer_order_count,
                    DATE(firstlogin) AS first_login_date
                FROM s_user
                LEFT JOIN s_order ON s_order.userID = s_user.id
                    AND DATE(s_order.ordertime) = DATE(s_user.firstlogin)
                    AND s_order.status NOT IN (-1, 4)
                GROUP BY DATE(firstlogin)
            ) AS customers
                ON customers.first_login_date = days.day
            ORDER BY days.day DESC
        ';

        $stmt = Shopware()->Db()->query($sql, [
            'endDate' => $endDate,
            'startDate' => $startDate,
        ]);

        $orders = [];

        while ($order = $stmt->fetch()) {
            foreach ($order as $key => $value) {
                if (empty($value)) {
                    $order[$key] = 0;
                }
            }
            if ($order['countOrders'] != 0) {
                $order['averageOrders'] = $order['amount'] / $order['countOrders'];
                $order['averageUsers'] = $order['visits'] / $order['countOrders'];
            } else {
                $order['averageOrders'] = 0;
                $order['averageUsers'] = 0;
            }
            $order['amount'] = Rounding::round($order['amount'], 2);
            $orders[] = $order;
        }

        $this->View()->assign([
            'success' => true,
            'data' => $orders,
            'total' => \count($orders),
        ]);
    }

    /**
     * Method to define acl dependencies in backend controllers
     */
    protected function initAcl()
    {
        $this->addAclPermission('getOrderSummary', 'read');
    }
}
