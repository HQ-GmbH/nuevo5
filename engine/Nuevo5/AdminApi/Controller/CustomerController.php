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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Customer\MerchantRequests;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ExtraColumns;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Resource\Customer as CustomerResource;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Customers (step C3a1, docs/BACKEND-ARCHITEKTUR.md): list with the columns, filters and search of the customer
 * overview of the Ext JS backend (Shopware_Controllers_Backend_CustomerQuickView), and deleting.
 *
 * Privileges of the resource "customer" as in the Ext JS backend: "read" for the list, "delete" for deleting.
 * Deleting goes through the customer resource of the REST API, so Doctrine events run as before, and also removes
 * the assignments to customer streams and the entry of the customer search index, like the Ext JS backend.
 */
final class CustomerController
{
    public const MAX_DELETE = 100;

    /**
     * @param Closure(): CustomerResource $customers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $customers,
        private readonly ExtraColumns $extraColumns,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'u.id', ListColumn::TYPE_INTEGER),
            new ListColumn('active', 'u.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('number', 'u.customernumber', searchable: true),
            new ListColumn('email', 'u.email', searchable: true),
            new ListColumn('salutation', 'u.salutation'),
            new ListColumn('title', 'u.title'),
            new ListColumn('company', 'a.company', searchable: true),
            new ListColumn('firstname', 'u.firstname', searchable: true),
            new ListColumn('lastname', 'u.lastname', searchable: true),
            new ListColumn('zipcode', 'a.zipcode', searchable: true),
            new ListColumn('city', 'a.city', searchable: true),
            new ListColumn('countryId', 'a.country_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('country', 'c.countryname', filterable: false),
            new ListColumn('customerGroupId', 'g.id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('customerGroup', 'g.description', filterable: false),
            new ListColumn('shopId', 'u.subshopID', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('shop', 's.name', filterable: false),
            new ListColumn('firstLogin', 'u.firstlogin', ListColumn::TYPE_DATETIME),
            new ListColumn('lastLogin', 'u.lastlogin', ListColumn::TYPE_DATETIME),
            new ListColumn('guest', '(u.accountmode = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('newsletter', 'u.newsletter', ListColumn::TYPE_BOOLEAN),
            new ListColumn('lockedUntil', 'u.lockedUntil', ListColumn::TYPE_DATETIME),
            new ListColumn('birthday', 'u.birthday', ListColumn::TYPE_DATETIME),
            // Waits for the approval as merchant (MerchantRequestController)
            new ListColumn('merchantRequest', '(' . MerchantRequests::OPEN . ')', ListColumn::TYPE_BOOLEAN, sortable: false),
        ], '-id', 'u.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int, extensionColumns: list<array{key: string, label: string, type: string, plugin: string, visible: bool}>}
     */
    #[AdminRoute(path: '/customers/schema', methods: ['GET'], name: 'customers.schema', acl: 'customer:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe() + ['extensionColumns' => $this->extraColumns->describe('customers', $context)];
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null, missingColumns?: list<string>, extensionErrors?: list<string>}}
     */
    #[AdminRoute(path: '/customers', methods: ['GET'], name: 'customers.list', acl: 'customer:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort', 'with'])]
    #[ListExport('kunden', personalData: true, acl: 'customer:export')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'u.id',
                'u.active',
                'u.customernumber',
                'u.email',
                'u.salutation',
                'u.title',
                'a.company',
                'u.firstname',
                'u.lastname',
                'a.zipcode',
                'a.city',
                'a.country_id',
                'c.countryname',
                'g.id AS customer_group_id',
                'g.description AS customer_group',
                'u.subshopID AS shop_id',
                's.name AS shop',
                'u.firstlogin',
                'u.lastlogin',
                'u.accountmode',
                'u.newsletter',
                'u.lockedUntil AS locked_until',
                'u.birthday',
                'u.validation',
                'rg.description AS requested_group'
            )
            ->from('s_user', 'u')
            ->leftJoin('u', 's_user_addresses', 'a', 'a.id = u.default_billing_address_id')
            ->leftJoin('a', 's_core_countries', 'c', 'c.id = a.country_id')
            ->leftJoin('u', 's_core_shops', 's', 's.id = u.subshopID');
        // The keys of the groups have no unique index: the database would look them up for every customer it counts
        $groupsFirst = $query->reads('g');
        if ($groupsFirst) {
            $builder->leftJoin('u', 's_core_customergroups', 'g', 'g.groupkey = u.customergroup');
        }
        $total = $definition->apply($builder, $query, true);
        if (!$groupsFirst) {
            $builder->leftJoin('u', 's_core_customergroups', 'g', 'g.groupkey = u.customergroup');
        }
        $builder->leftJoin('u', 's_core_customergroups', 'rg', 'rg.groupkey = u.validation');

        $data = [];
        $rows = $builder->executeQuery()->fetchAllAssociative();
        foreach ($rows as $row) {
            $data[] = [
                'id' => (int) $row['id'],
                'active' => (int) $row['active'] === 1,
                'number' => self::text($row['customernumber']),
                'email' => (string) $row['email'],
                'salutation' => self::text($row['salutation']),
                'title' => self::text($row['title']),
                'company' => self::text($row['company']),
                'firstname' => (string) $row['firstname'],
                'lastname' => (string) $row['lastname'],
                'zipcode' => self::text($row['zipcode']),
                'city' => self::text($row['city']),
                'countryId' => $row['country_id'] !== null ? (int) $row['country_id'] : null,
                'country' => self::text($row['countryname']),
                'customerGroupId' => $row['customer_group_id'] !== null ? (int) $row['customer_group_id'] : null,
                'customerGroup' => self::text($row['customer_group']),
                'shopId' => (int) $row['shop_id'],
                'shop' => self::text($row['shop']),
                'firstLogin' => self::date($row['firstlogin'], false),
                'lastLogin' => self::date($row['lastlogin'], true),
                'guest' => (int) $row['accountmode'] === 1,
                'newsletter' => (int) $row['newsletter'] === 1,
                'lockedUntil' => self::date($row['locked_until'], true),
                'birthday' => self::date($row['birthday'], false),
                'requestedGroup' => \in_array((string) $row['validation'], ['', '0'], true) ? null : (string) ($row['requested_group'] ?? $row['validation']),
            ];
        }

        return $this->extraColumns->add('customers', ListDefinition::result($data, $total, $query, $rows), $request, $context);
    }

    /**
     * Choices for the filters of the list: customer groups, shops and countries, as the filter panel of the Ext JS
     * backend offers them (countries: active first, then by name).
     *
     * @return array{customerGroups: list<array{id: int, name: string}>, shops: list<array{id: int, name: string}>, countries: list<array{id: int, name: string, active: bool}>}
     */
    #[AdminRoute(path: '/customers/filter-options', methods: ['GET'], name: 'customers.filter_options', acl: 'customer:read')]
    public function filterOptions(Request $request, AdminApiContext $context): array
    {
        $pairs = static fn (array $rows): array => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $rows);

        return [
            'customerGroups' => $pairs($this->connection->fetchAllAssociative('SELECT id, description AS name FROM s_core_customergroups ORDER BY description, id')),
            'shops' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops ORDER BY position, name, id')),
            'countries' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'active' => (int) $row['active'] === 1],
                $this->connection->fetchAllAssociative('SELECT id, countryname AS name, active FROM s_core_countries ORDER BY active DESC, countryname, id')
            ),
        ];
    }

    #[AdminRoute(path: '/customers/{id}', methods: ['DELETE'], name: 'customers.delete', acl: 'customer:delete')]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request->attributes->get('id'));
        if (!$this->deleteCustomer($id)) {
            throw ProblemException::notFound('Unknown customer.');
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Deletes several customers, as "Delete selected" in the Ext JS backend. Unknown ids are reported, not an error.
     *
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/customers/delete', methods: ['POST'], name: 'customers.delete_many', acl: 'customer:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::decode($request)['ids'] ?? null;
        if (!\is_array($ids) || $ids === [] || \count($ids) > self::MAX_DELETE || !array_is_list($ids)) {
            throw ProblemException::badRequest(sprintf('"ids" must be a list of 1 to %d customer ids.', self::MAX_DELETE));
        }
        $result = ['deleted' => [], 'notFound' => []];
        foreach (array_unique(array_map(self::id(...), $ids)) as $id) {
            $result[$this->deleteCustomer($id) ? 'deleted' : 'notFound'][] = $id;
        }

        return $result;
    }

    private function deleteCustomer(int $id): bool
    {
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement('DELETE FROM s_customer_streams_mapping WHERE customer_id = ?', [$id]);
            $this->connection->executeStatement('DELETE FROM s_customer_search_index WHERE id = ?', [$id]);
            ($this->customers)()->delete($id);
            $this->connection->commit();

            return true;
        } catch (NotFoundException) {
            $this->connection->rollBack();

            return false;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    private static function id(mixed $value): int
    {
        if (\is_int($value) ? $value > 0 : (\is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) === 1)) {
            return (int) $value;
        }
        throw ProblemException::badRequest('A customer id must be a positive whole number.');
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Dates as in the list of the Ext JS backend: empty and "zero" dates are no date.
     */
    private static function date(mixed $value, bool $withTime): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }
        $date = date_create_immutable($value);
        if ($date === false) {
            return null;
        }

        return $withTime ? $date->format(DATE_ATOM) : $date->format('Y-m-d');
    }
}
