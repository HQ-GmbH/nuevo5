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
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\CustomerAddressInput;
use Nuevo5\AdminApi\Form\CustomerPaymentInput;
use Nuevo5\AdminApi\Form\CustomerStreamConditions;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\CustomerSearchBundle\CustomerNumberSearchInterface;
use Shopware\Bundle\CustomerSearchBundle\Sorting as S;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Components\Api\Resource\CustomerStream as StreamResource;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer streams (step C3a6, docs/BACKEND-ARCHITEKTUR.md): list, detail with conditions, creating, changing and
 * deleting, a preview of the customers that match conditions, and the customers assigned to a stream.
 *
 * Privileges of the resource "customerstream" as in the Ext JS backend: "read" for reading and the preview, "save"
 * for creating, changing and assigning customers, "delete" for deleting. Unlike the Ext JS backend, reading never
 * writes: a stream whose freeze time has passed is reported with "frozen": false; the cron job and the indexer
 * update it as before.
 */
final class CustomerStreamController
{
    public const ATTRIBUTE_TABLE = 's_customer_streams_attributes';
    public const MAX_PREVIEW_LIMIT = 200;
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'customerId' => '[1-9][0-9]{0,9}'];

    /**
     * Sort keys of the preview and the sorting classes of the customer search.
     */
    private const PREVIEW_SORTINGS = [
        'number' => S\NumberSorting::class,
        'lastname' => S\LastNameSorting::class,
        'age' => S\AgeSorting::class,
        'customerGroup' => S\CustomerGroupSorting::class,
        'customerSince' => S\CustomerSinceSorting::class,
        'street' => S\StreetNameSorting::class,
        'zipcode' => S\ZipCodeSorting::class,
        'city' => S\CitySorting::class,
        'orderCount' => S\OrderCountSorting::class,
        'totalAmount' => S\TotalAmountSorting::class,
        'averageAmount' => S\AverageAmountSorting::class,
        'averageProductAmount' => S\AverageProductAmountSorting::class,
        'lastOrder' => S\LastOrderSorting::class,
    ];

    /**
     * @param Closure(): StreamResource $streams
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $streams,
        private readonly CustomerNumberSearchInterface $search,
        private readonly AttributeForm $attributeForm,
        private readonly CustomerPaymentInput $paymentInput,
        private readonly Shopware_Components_Config $config,
        private readonly Shopware_Components_Snippet_Manager $snippets,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'cs.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'cs.name', searchable: true),
            new ListColumn('description', 'cs.description', searchable: true, sortable: false),
            new ListColumn('static', 'COALESCE(cs.static, 0)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('freezeUp', 'cs.freeze_up', ListColumn::TYPE_DATETIME),
            new ListColumn('customerCount', '(SELECT COUNT(*) FROM s_customer_streams_mapping cm WHERE cm.stream_id = cs.id)', ListColumn::TYPE_INTEGER, filterable: false),
        ], 'name', 'cs.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/customer-streams/schema', methods: ['GET'], name: 'customer_streams.schema', acl: 'customerstream:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/customer-streams', methods: ['GET'], name: 'customer_streams.list', acl: 'customerstream:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('customer-streams', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('cs.id', 'cs.name', 'cs.description', 'cs.static', 'cs.freeze_up', 'cs.conditions')
            ->from('s_customer_streams', 'cs');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $counts = $this->counts(array_map(static fn (array $row): int => (int) $row['id'], $rows));

        $data = [];
        foreach ($rows as $row) {
            $data[] = $this->summary($row, $counts[(int) $row['id']] ?? ['customers' => 0, 'newsletter' => 0]);
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Condition types with their parameters and the choices the conditions refer to.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customer-streams/form-options', methods: ['GET'], name: 'customer_streams.form_options', acl: 'customerstream:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        $pairs = static fn (array $rows): array => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $rows);
        $salutationSnippets = $this->snippets->getNamespace('frontend/salutation');
        $salutations = [];
        foreach (CustomerAddressInput::salutationKeys($this->config) as $key) {
            $label = $salutationSnippets->get($key);
            $salutations[] = ['value' => $key, 'label' => \is_string($label) && $label !== '' ? $label : $key];
        }

        return [
            'conditionTypes' => CustomerStreamConditions::describe(),
            'customerGroups' => $pairs($this->connection->fetchAllAssociative('SELECT id, description AS name FROM s_core_customergroups ORDER BY description, id')),
            'shops' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops ORDER BY position, name, id')),
            'countries' => $pairs($this->connection->fetchAllAssociative('SELECT id, countryname AS name FROM s_core_countries ORDER BY active DESC, countryname, id')),
            'payments' => array_map(static fn (array $payment): array => ['id' => $payment['id'], 'name' => $payment['name']], $this->paymentInput->options($locale instanceof Locale ? $locale->getId() : null)),
            'dispatches' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_premium_dispatch ORDER BY position, name, id')),
            'manufacturers' => $pairs($this->connection->fetchAllAssociative('SELECT id, name FROM s_articles_supplier ORDER BY name, id')),
            'salutations' => $salutations,
            'weekdays' => CustomerStreamConditions::WEEKDAYS,
            'devices' => CustomerStreamConditions::DEVICES,
            'attributeFields' => $this->attributeFields(),
            'attributes' => $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customer-streams/{id}', methods: ['GET'], name: 'customer_streams.detail', acl: 'customerstream:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load(self::id($request->attributes->get('id')), $context);
    }

    #[AdminRoute(path: '/customer-streams', methods: ['POST'], name: 'customer_streams.create', acl: 'customerstream:save')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $data = $this->check(JsonBody::decode($request), null, null, $context);
        $stream = ($this->streams)()->create($data['stream']);
        $id = (int) $stream->getId();
        $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $data['attributes']);

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customer-streams/{id}', methods: ['PUT'], name: 'customer_streams.update', acl: 'customerstream:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request->attributes->get('id'));
        $stored = $this->row($id);
        $data = $this->check(JsonBody::decode($request), $stored, $id, $context);
        ($this->streams)()->update($id, $data['stream']);
        $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $data['attributes']);

        return $this->load($id, $context);
    }

    #[AdminRoute(path: '/customer-streams/{id}', methods: ['DELETE'], name: 'customer_streams.delete', acl: 'customerstream:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request->attributes->get('id'));
        $this->row($id);
        ($this->streams)()->delete($id);

        return ResponseFactory::noContent();
    }

    /**
     * Customers matching conditions, from the customer search index, as the preview of the Ext JS backend. The
     * conditions are not saved; customers missing in the search index are not found (see "Kunden analysieren").
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    #[AdminRoute(path: '/customer-streams/preview', methods: ['POST'], name: 'customer_streams.preview', acl: 'customerstream:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $checked = $this->conditions()->check($body['conditions'] ?? null);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        [$page, $limit] = self::paging($body['page'] ?? 1, $body['limit'] ?? 20);
        $criteria = new Criteria();
        foreach (CustomerStreamConditions::create($checked['conditions']) as $condition) {
            $criteria->addCondition($condition);
        }
        $sort = $body['sort'] ?? null;
        if ($sort !== null) {
            $direction = \is_string($sort) && str_starts_with($sort, '-') ? 'DESC' : 'ASC';
            $class = \is_string($sort) ? (self::PREVIEW_SORTINGS[ltrim($sort, '-')] ?? null) : null;
            if ($class === null) {
                throw ProblemException::invalidFields([['field' => 'sort', 'code' => 'option']]);
            }
            $criteria->addSorting(new $class($direction));
        }
        $criteria->addSorting(new S\NumberSorting('ASC'));
        $criteria->offset(($page - 1) * $limit);
        $criteria->limit($limit);
        $result = $this->search->search($criteria);
        $ids = array_values(array_map('intval', $result->getIds()));

        return ['items' => $this->indexRows($ids), 'total' => (int) $result->getTotal(), 'page' => $page, 'limit' => $limit];
    }

    /**
     * Customers assigned to the stream (the result of the last indexing of a dynamic stream, the chosen customers of
     * a static one), with the figures of the search index where it has the customer.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    #[AdminRoute(path: '/customer-streams/{id}/customers', methods: ['GET'], name: 'customer_streams.customers', acl: 'customerstream:read', requirements: self::ID, query: ['limit', 'page', 'search'])]
    public function customers(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request->attributes->get('id'));
        $this->row($id);
        [$page, $limit] = self::paging($request->query->get('page', '1'), $request->query->get('limit', '20'));
        $search = trim((string) $request->query->get('search', ''));
        if (mb_strlen($search) > 100) {
            throw ProblemException::badRequest('"search" must not be longer than 100 characters.');
        }
        $where = 'm.stream_id = :id';
        $parameters = ['id' => $id];
        if ($search !== '') {
            $where .= ' AND (u.customernumber LIKE :search OR u.email LIKE :search OR u.lastname LIKE :search OR u.firstname LIKE :search)';
            $parameters['search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_customer_streams_mapping m INNER JOIN s_user u ON u.id = m.customer_id WHERE ' . $where, $parameters);
        $ids = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT u.id FROM s_customer_streams_mapping m INNER JOIN s_user u ON u.id = m.customer_id WHERE ' . $where
            . ' ORDER BY u.customernumber, u.id LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $parameters
        ));

        return ['items' => $this->indexRows($ids), 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /**
     * Assigns a customer to a static stream, as "Kunde hinzufügen" in the Ext JS backend. Assigning twice is no error.
     */
    #[AdminRoute(path: '/customer-streams/{id}/customers', methods: ['POST'], name: 'customer_streams.customers.add', acl: 'customerstream:save', requirements: self::ID)]
    public function addCustomer(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request->attributes->get('id'));
        $this->requireStatic($this->row($id));
        $customerId = JsonBody::decode($request)['customerId'] ?? null;
        if (!\is_int($customerId) || $customerId < 1) {
            throw ProblemException::invalidFields([['field' => 'customerId', 'code' => 'type']]);
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_user WHERE id = ?', [$customerId]) === false) {
            throw ProblemException::invalidFields([['field' => 'customerId', 'code' => 'option']]);
        }
        $this->connection->executeStatement('INSERT IGNORE INTO s_customer_streams_mapping (stream_id, customer_id) VALUES (?, ?)', [$id, $customerId]);

        return ResponseFactory::noContent();
    }

    #[AdminRoute(path: '/customer-streams/{id}/customers/{customerId}', methods: ['DELETE'], name: 'customer_streams.customers.remove', acl: 'customerstream:save', requirements: self::IDS)]
    public function removeCustomer(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request->attributes->get('id'));
        $this->requireStatic($this->row($id));
        $customerId = self::id($request->attributes->get('customerId'));
        $deleted = $this->connection->executeStatement('DELETE FROM s_customer_streams_mapping WHERE stream_id = ? AND customer_id = ?', [$id, $customerId]);
        if ($deleted === 0) {
            throw ProblemException::notFound('The customer is not assigned to the stream.');
        }

        return ResponseFactory::noContent();
    }

    private function conditions(): CustomerStreamConditions
    {
        return new CustomerStreamConditions($this->attributeFields());
    }

    /**
     * Columns of the customer free text fields a condition may compare.
     *
     * @return list<string>
     */
    private function attributeFields(): array
    {
        $fields = [];
        $columns = $this->connection->fetchFirstColumn(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_user_attributes'"
        );
        foreach ($columns as $column) {
            $name = strtolower((string) $column);
            if ($name !== 'id' && $name !== 'userid') {
                $fields[] = $name;
            }
        }
        sort($fields);

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, description, static, freeze_up, conditions FROM s_customer_streams WHERE id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown customer stream.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function requireStatic(array $row): void
    {
        if ((int) $row['static'] !== 1) {
            throw new ProblemException(409, 'Conflict', 'Customers can only be assigned to a static stream.', 'about:blank', [], null, ['code' => 'not_static']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $conditions = $this->conditions()->fromStored(\is_string($row['conditions']) ? $row['conditions'] : null);
        $attributeFields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return $this->summary($row, $this->counts([$id])[$id] ?? ['customers' => 0, 'newsletter' => 0]) + [
            'conditions' => $conditions['conditions'],
            'unsupportedConditions' => array_map(
                static fn (string $key): string => explode('|', $key, 2)[0],
                array_keys($conditions['unsupported'])
            ),
            'attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $attributeFields),
        ];
    }

    /**
     * @param array<string, mixed>                   $row
     * @param array{customers: int, newsletter: int} $counts
     *
     * @return array<string, mixed>
     */
    private function summary(array $row, array $counts): array
    {
        $freezeUp = \is_string($row['freeze_up']) && $row['freeze_up'] !== '' ? new DateTimeImmutable($row['freeze_up']) : null;

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => (string) ($row['description'] ?? ''),
            'static' => (int) $row['static'] === 1,
            'freezeUp' => $freezeUp?->format(DATE_ATOM),
            'frozen' => $freezeUp !== null && $freezeUp > new DateTimeImmutable(),
            'hasConditions' => \is_string($row['conditions']) && !\in_array(trim($row['conditions']), ['', '[]', '{}', 'null'], true),
            'customerCount' => $counts['customers'],
            'newsletterCount' => $counts['newsletter'],
        ];
    }

    /**
     * Assigned customers and how many of them receive the newsletter, as the list of the Ext JS backend shows.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{customers: int, newsletter: int}>
     */
    private function counts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.stream_id, COUNT(DISTINCT m.customer_id) AS customers, COUNT(DISTINCT n.id) AS newsletter
             FROM s_customer_streams_mapping m
             INNER JOIN s_user u ON u.id = m.customer_id
             LEFT JOIN s_campaigns_mailaddresses n ON n.email = u.email
             WHERE m.stream_id IN (:ids)
             GROUP BY m.stream_id',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['stream_id']] = ['customers' => (int) $row['customers'], 'newsletter' => (int) $row['newsletter']];
        }

        return $counts;
    }

    /**
     * Customers with the figures of the search index, in the order of $ids, and their streams.
     *
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function indexRows(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT u.id, u.customernumber, u.email, u.salutation, u.title, u.firstname, u.lastname,
                    i.company, i.customer_group_name, i.age, u.firstlogin, i.street, i.zipcode, i.city, i.country_name,
                    i.count_orders, i.invoice_amount_sum, i.invoice_amount_avg, i.product_avg, i.last_order_time,
                    i.id IS NOT NULL AS indexed
             FROM s_user u
             LEFT JOIN s_customer_search_index i ON i.id = u.id
             WHERE u.id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        );
        $streams = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT m.customer_id, cs.id, cs.name FROM s_customer_streams_mapping m INNER JOIN s_customer_streams cs ON cs.id = m.stream_id
             WHERE m.customer_id IN (:ids) ORDER BY cs.name, cs.id',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        ) as $stream) {
            $streams[(int) $stream['customer_id']][] = ['id' => (int) $stream['id'], 'name' => (string) $stream['name']];
        }
        $float = static fn (mixed $value): ?float => $value !== null ? round((float) $value, 2) : null;
        $date = static fn (mixed $value): ?string => \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? substr($value, 0, 10) : null;
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['customernumber'],
                'email' => (string) $row['email'],
                'salutation' => (string) $row['salutation'],
                'title' => $row['title'] !== null && $row['title'] !== '' ? (string) $row['title'] : null,
                'firstname' => (string) $row['firstname'],
                'lastname' => (string) $row['lastname'],
                'company' => $row['company'] !== null && $row['company'] !== '' ? (string) $row['company'] : null,
                'customerGroup' => $row['customer_group_name'] !== null ? (string) $row['customer_group_name'] : null,
                'age' => $row['age'] !== null ? (int) $row['age'] : null,
                'firstLogin' => $date($row['firstlogin']),
                'street' => $row['street'] !== null ? (string) $row['street'] : null,
                'zipcode' => $row['zipcode'] !== null ? (string) $row['zipcode'] : null,
                'city' => $row['city'] !== null ? (string) $row['city'] : null,
                'country' => $row['country_name'] !== null ? (string) $row['country_name'] : null,
                'orderCount' => $row['count_orders'] !== null ? (int) $row['count_orders'] : null,
                'totalAmount' => $float($row['invoice_amount_sum']),
                'averageAmount' => $float($row['invoice_amount_avg']),
                'averageProductAmount' => $float($row['product_avg']),
                'lastOrder' => $date($row['last_order_time']),
                'indexed' => (bool) $row['indexed'],
                'streams' => $streams[(int) $row['id']] ?? [],
            ];
        }

        return array_values(array_filter(array_map(static fn (int $id): ?array => $byId[$id] ?? null, $ids)));
    }

    /**
     * Checks the body of POST/PUT. $stored is the stream as stored (null when creating); missing fields keep its
     * values, conditions of plugins are kept.
     *
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored
     *
     * @return array{stream: array<string, mixed>, attributes: array<string, mixed>}
     */
    private function check(array $body, ?array $stored, ?int $streamId, AdminApiContext $context): array
    {
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['name', 'description', 'static', 'freezeUp', 'conditions', 'attributes'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $storedConditions = $this->conditions()->fromStored($stored !== null && \is_string($stored['conditions']) ? $stored['conditions'] : null);

        // Tags are removed as in the forms of the Ext JS backend, which shows the name as HTML.
        $name = \array_key_exists('name', $body) ? $body['name'] : ($stored['name'] ?? null);
        if (!\is_string($name) || trim(strip_tags($name)) === '') {
            $errors[] = ['field' => 'name', 'code' => \is_string($name) || $name === null ? 'required' : 'type'];
        } elseif (mb_strlen(trim(strip_tags($name))) > 255) {
            $errors[] = ['field' => 'name', 'code' => 'length'];
        }
        $description = \array_key_exists('description', $body) ? $body['description'] : ($stored['description'] ?? '');
        if ($description !== null && !\is_string($description)) {
            $errors[] = ['field' => 'description', 'code' => 'type'];
        } elseif (mb_strlen(strip_tags((string) $description)) > 5000) {
            $errors[] = ['field' => 'description', 'code' => 'length'];
        }
        $static = \array_key_exists('static', $body) ? $body['static'] : ($stored !== null && (int) $stored['static'] === 1);
        if (!\is_bool($static)) {
            $errors[] = ['field' => 'static', 'code' => 'type'];
            $static = false;
        }

        $freezeUp = null;
        if (\array_key_exists('freezeUp', $body)) {
            $value = $body['freezeUp'];
            if ($value !== null) {
                $freezeUp = \is_string($value) ? DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value) : false;
                if ($freezeUp === false) {
                    $errors[] = ['field' => 'freezeUp', 'code' => 'type'];
                    $freezeUp = null;
                } elseif (!$static) {
                    $errors[] = ['field' => 'freezeUp', 'code' => 'static'];
                } elseif ($freezeUp <= new DateTimeImmutable()) {
                    $errors[] = ['field' => 'freezeUp', 'code' => 'past'];
                }
            }
        } elseif ($static && $stored !== null && \is_string($stored['freeze_up']) && $stored['freeze_up'] !== '') {
            $freezeUp = new DateTimeImmutable($stored['freeze_up']);
        }

        $conditions = $storedConditions['conditions'];
        if (\array_key_exists('conditions', $body)) {
            $checked = $this->conditions()->check($body['conditions']);
            array_push($errors, ...$checked['errors']);
            $conditions = $checked['conditions'];
        }
        if (!$static && $conditions === [] && $storedConditions['unsupported'] === [] && !self::hasError($errors, 'conditions')) {
            $errors[] = ['field' => 'conditions', 'code' => 'required'];
        }

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($fields, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $streamId, context: $context);
            array_push($errors, ...$result['errors']);
            $attributes = $result['values'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return [
            'stream' => [
                'name' => trim(strip_tags((string) $name)),
                'description' => trim(strip_tags((string) $description)),
                'static' => $static,
                'freezeUp' => $static ? $freezeUp : null,
                'conditions' => CustomerStreamConditions::toStored($conditions, $storedConditions['unsupported']),
            ],
            'attributes' => $attributes,
        ];
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private static function hasError(array $errors, string $prefix): bool
    {
        foreach ($errors as $error) {
            if (str_starts_with($error['field'], $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function paging(mixed $page, mixed $limit): array
    {
        $number = static fn (mixed $value): ?int => \is_int($value) ? $value : (\is_string($value) && preg_match('/^\d{1,6}$/', $value) === 1 ? (int) $value : null);
        $page = $number($page);
        $limit = $number($limit);
        if ($page === null || $page < 1 || $limit === null || $limit < 1 || $limit > self::MAX_PREVIEW_LIMIT) {
            throw ProblemException::badRequest(sprintf('"page" must be at least 1, "limit" between 1 and %d.', self::MAX_PREVIEW_LIMIT));
        }

        return [$page, $limit];
    }

    private static function id(mixed $value): int
    {
        if (\is_int($value) ? $value > 0 : (\is_string($value) && preg_match('/^[1-9]\d{0,9}$/', $value) === 1)) {
            return (int) $value;
        }
        throw ProblemException::badRequest('An id must be a positive whole number.');
    }
}
