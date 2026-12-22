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

namespace Nuevo5\AdminApi\GlobalSearch;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Math\Rounding;

/**
 * Orders by the start of number, last name (with first name) and company of the billing address, newest first; by the rules
 * of the order list, so without aborted orders. Indexes: migration 3216.
 */
final class OrderSearch implements SearchProvider
{
    /**
     * Hits per column before the newest are chosen; more only for very common names
     */
    private const CANDIDATES = 200;

    public function __construct(private readonly Connection $connection, private readonly OrderLabels $labels)
    {
    }

    public function name(): string
    {
        return 'orders';
    }

    public function rights(): array
    {
        return [['order', 'read']];
    }

    /**
     * @return list<array{id: int, number: string, customer: string, amount: float, currency: string, orderTime: string, status: array{id: int, name: string}}>
     */
    public function search(string $term, int $limit, AdminApiContext $context, string $language): array
    {
        $prefix = SearchText::prefix($term);
        $ids = $this->connection->fetchFirstColumn(
            'SELECT id FROM s_order WHERE ordernumber LIKE ? AND status <> -1 ORDER BY ordernumber, id LIMIT ' . $limit,
            [$prefix]
        );
        if (\count($ids) < $limit) {
            $queries = [];
            foreach (SearchText::names($term) as $name) {
                $queries[] = $name['first'] === '%'
                    ? ['lastname LIKE ? ORDER BY lastname, id DESC', [$name['last']]]
                    : ['lastname LIKE ? AND firstname LIKE ? ORDER BY lastname, id DESC', [$name['last'], $name['first']]];
            }
            $queries[] = ['company LIKE ? ORDER BY company, id DESC', [$prefix]];
            foreach ($queries as [$condition, $parameters]) {
                array_push($ids, ...$this->connection->fetchFirstColumn('SELECT orderID FROM s_order_billingaddress WHERE ' . $condition . ' LIMIT ' . self::CANDIDATES, $parameters));
            }
        }
        if ($ids === []) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT o.id, o.ordernumber, o.invoice_amount, o.currency, o.ordertime, o.status, b.company, b.firstname, b.lastname
             FROM s_order o LEFT JOIN s_order_billingaddress b ON b.orderID = o.id
             WHERE o.id IN (?) AND o.ordernumber IS NOT NULL AND o.status <> -1
             ORDER BY (o.ordernumber = ?) DESC, o.ordertime DESC, o.id DESC LIMIT ' . $limit,
            [array_values(array_unique(array_map('intval', $ids))), $term],
            [ArrayParameterType::INTEGER]
        );
        $states = $rows === [] ? [] : $this->labels->forUser($context)->states()['state'];

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) $row['ordernumber'],
            'customer' => trim((string) $row['company']) !== '' ? trim((string) $row['company']) : trim($row['firstname'] . ' ' . $row['lastname']),
            'amount' => Rounding::round((float) $row['invoice_amount'], 2),
            'currency' => (string) $row['currency'],
            'orderTime' => (string) $row['ordertime'],
            'status' => OrderLabels::state($states, (int) $row['status']),
        ], $rows);
    }
}
