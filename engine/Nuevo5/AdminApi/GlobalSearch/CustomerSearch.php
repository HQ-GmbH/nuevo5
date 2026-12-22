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
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Customers by the start of number, mail address, last name (with first name) and company. Each is a query of its own, as
 * one condition with OR over several columns would read the whole table. Indexes: migration 3216.
 */
final class CustomerSearch implements SearchProvider
{
    /**
     * Addresses read for a company; one customer may have many with the same name
     */
    private const ADDRESSES = 100;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function name(): string
    {
        return 'customers';
    }

    public function rights(): array
    {
        return [['customer', 'read']];
    }

    /**
     * @return list<array{id: int, number: string|null, name: string, company: string|null, email: string, city: string|null}>
     */
    public function search(string $term, int $limit, AdminApiContext $context, string $language): array
    {
        $prefix = SearchText::prefix($term);
        $queries = [
            ['SELECT id FROM s_user WHERE customernumber LIKE ? ORDER BY customernumber, id LIMIT ' . $limit, [$prefix]],
            ['SELECT id FROM s_user WHERE email LIKE ? ORDER BY email, id LIMIT ' . $limit, [$prefix]],
        ];
        foreach (SearchText::names($term) as $name) {
            $queries[] = $name['first'] === '%'
                ? ['SELECT id FROM s_user WHERE lastname LIKE ? ORDER BY lastname, id LIMIT ' . $limit, [$name['last']]]
                : ['SELECT id FROM s_user WHERE lastname LIKE ? AND firstname LIKE ? ORDER BY lastname, id LIMIT ' . $limit, [$name['last'], $name['first']]];
        }
        $queries[] = ['SELECT user_id FROM s_user_addresses WHERE company LIKE ? ORDER BY company, id LIMIT ' . self::ADDRESSES, [$prefix]];

        $ids = [];
        foreach ($queries as [$sql, $parameters]) {
            foreach ($this->connection->fetchFirstColumn($sql, $parameters) as $id) {
                $ids[(int) $id] = (int) $id;
            }
            if (\count($ids) >= $limit) {
                break;
            }
        }
        if ($ids === []) {
            return [];
        }
        $ids = \array_slice(array_values($ids), 0, $limit);
        $rows = $this->connection->fetchAllAssociativeIndexed(
            'SELECT u.id, u.customernumber, u.firstname, u.lastname, u.email, a.company, a.city
             FROM s_user u LEFT JOIN s_user_addresses a ON a.id = u.default_billing_address_id WHERE u.id IN (?)',
            [$ids],
            [ArrayParameterType::INTEGER]
        );

        $hits = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $row = $rows[$id];
                $hits[] = [
                    'id' => $id,
                    'number' => (string) $row['customernumber'] !== '' ? (string) $row['customernumber'] : null,
                    'name' => trim($row['firstname'] . ' ' . $row['lastname']),
                    'company' => trim((string) $row['company']) !== '' ? trim((string) $row['company']) : null,
                    'email' => (string) $row['email'],
                    'city' => (string) $row['city'] !== '' ? (string) $row['city'] : null,
                ];
            }
        }

        return $hits;
    }
}
