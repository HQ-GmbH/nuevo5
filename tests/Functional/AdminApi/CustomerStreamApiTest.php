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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CustomerSearchBundle\Condition\IsInCustomerGroupCondition;
use Shopware\Bundle\CustomerSearchBundleDBAL\Indexing\SearchIndexerInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer streams through the Admin API (steps C3a6a and C3a6b, docs/admin-api/customer-streams.md).
 */
class CustomerStreamApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5s' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testCreateChangeAndDelete(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $options = $this->decode($this->request('GET', '/v1/customer-streams/form-options', $cookies));
        static::assertContains('hasOrderCount', array_column($options['conditionTypes'], 'type'));
        static::assertNotEmpty($options['customerGroups']);
        static::assertSame(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], $options['weekdays']);

        $missing = $this->request('POST', '/v1/customer-streams', $cookies, $writing, ['name' => $this->marker]);
        static::assertSame(422, $missing->getStatusCode());
        static::assertContains(['field' => 'conditions', 'code' => 'required'], $this->decode($missing)['errors']);

        $invalid = $this->request('POST', '/v1/customer-streams', $cookies, $writing, [
            'name' => $this->marker,
            'conditions' => [['type' => 'Shopware\Some\Class'], ['type' => 'age', 'operator' => 'LIKE', 'value' => 3], ['type' => 'hasCanceledOrders', 'x' => 1]],
            'password' => 'x',
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'conditions.0.type', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'conditions.1.operator', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'conditions.2.x', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'password', 'code' => 'unknown'], $errors);

        $created = $this->request('POST', '/v1/customer-streams', $cookies, $writing, [
            'name' => '<b>' . $this->marker . '</b>',
            'description' => 'Stammkunden',
            'conditions' => [['type' => 'isInCustomerGroup', 'ids' => [1]], ['type' => 'hasOrderCount', 'minimumOrderCount' => 2]],
        ]);
        static::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $stream = $this->decode($created);
        static::assertSame($this->marker, $stream['name'], 'tags removed');
        static::assertFalse($stream['static']);
        static::assertSame([['type' => 'isInCustomerGroup', 'ids' => [1]], ['type' => 'hasOrderCount', 'minimumOrderCount' => 2, 'operator' => '>=']], $stream['conditions']);
        $stored = json_decode((string) $this->connection->fetchOne('SELECT conditions FROM s_customer_streams WHERE id = ?', [$stream['id']]), true);
        static::assertSame(['ids' => [1]], $stored[IsInCustomerGroupCondition::class], 'stored in the format of the Ext JS backend');

        $list = $this->decode($this->request('GET', '/v1/customer-streams?q=' . $this->marker, $cookies));
        static::assertSame([$stream['id']], array_column($list['data'], 'id'));
        static::assertSame(0, $list['data'][0]['customerCount']);

        $path = '/v1/customer-streams/' . $stream['id'];
        static::assertSame(422, $this->request('PUT', $path, $cookies, $writing, ['freezeUp' => '2030-01-01T00:00:00+00:00'])->getStatusCode(), 'freeze time only for static streams');
        $past = $this->request('PUT', $path, $cookies, $writing, ['static' => true, 'freezeUp' => '2020-01-01T00:00:00+00:00']);
        static::assertContains(['field' => 'freezeUp', 'code' => 'past'], $this->decode($past)['errors']);
        $frozen = $this->request('PUT', $path, $cookies, $writing, ['static' => true, 'freezeUp' => '2099-01-01T10:00:00+00:00']);
        static::assertSame(200, $frozen->getStatusCode(), (string) $frozen->getContent());
        static::assertTrue($this->decode($frozen)['static']);
        static::assertTrue($this->decode($frozen)['frozen']);
        static::assertCount(2, $this->decode($frozen)['conditions'], 'conditions kept');

        // Conditions of plugins stay as they are
        $plugin = ['Acme\Condition\VipCondition' => ['level' => 3]];
        $this->connection->update('s_customer_streams', ['conditions' => (string) json_encode($plugin + $stored), 'static' => 0, 'freeze_up' => null], ['id' => (int) $stream['id']]);
        $detail = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame(['Acme\Condition\VipCondition'], $detail['unsupportedConditions']);
        static::assertCount(2, $detail['conditions']);
        $changed = $this->request('PUT', $path, $cookies, $writing, ['conditions' => []]);
        static::assertSame(200, $changed->getStatusCode(), (string) $changed->getContent());
        static::assertSame($plugin, json_decode((string) $this->connection->fetchOne('SELECT conditions FROM s_customer_streams WHERE id = ?', [$stream['id']]), true));

        static::assertSame(403, $this->request('DELETE', $path, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', $path, $cookies)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode());
    }

    public function testPreviewAndAssignedCustomers(): void
    {
        $first = $this->insertCustomer('Alpha');
        $second = $this->insertCustomer('Beta');
        $this->getContainer()->get(SearchIndexerInterface::class)->populate([$first, $second]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $preview = $this->request('POST', '/v1/customer-streams/preview', $cookies, $writing, [
            'conditions' => [['type' => 'searchTerm', 'term' => $this->marker]],
            'sort' => '-lastname',
            'limit' => 10,
        ]);
        static::assertSame(200, $preview->getStatusCode(), (string) $preview->getContent());
        $result = $this->decode($preview);
        static::assertSame(2, $result['total']);
        static::assertSame([$second, $first], array_column($result['items'], 'id'));
        static::assertTrue($result['items'][0]['indexed']);
        static::assertArrayNotHasKey('password', $result['items'][0]);
        static::assertSame(422, $this->request('POST', '/v1/customer-streams/preview', $cookies, $writing, ['conditions' => [], 'sort' => 'password'])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/customer-streams/preview', $cookies, $writing, ['conditions' => [], 'limit' => 500])->getStatusCode());

        $static = $this->decode($this->request('POST', '/v1/customer-streams', $cookies, $writing, ['name' => $this->marker . ' fest', 'static' => true]));
        $path = '/v1/customer-streams/' . $static['id'] . '/customers';
        static::assertSame(204, $this->request('POST', $path, $cookies, $writing, ['customerId' => $first])->getStatusCode());
        static::assertSame(204, $this->request('POST', $path, $cookies, $writing, ['customerId' => $first])->getStatusCode(), 'twice is no error');
        static::assertSame(422, $this->request('POST', $path, $cookies, $writing, ['customerId' => 999999999])->getStatusCode());
        $members = $this->decode($this->request('GET', $path, $cookies));
        static::assertSame(1, $members['total']);
        static::assertSame($first, $members['items'][0]['id']);
        static::assertSame([['id' => $static['id'], 'name' => $this->marker . ' fest']], $members['items'][0]['streams']);
        static::assertSame(1, $this->decode($this->request('GET', '/v1/customer-streams/' . $static['id'], $cookies))['customerCount']);

        $dynamic = $this->decode($this->request('POST', '/v1/customer-streams', $cookies, $writing, ['name' => $this->marker . ' dyn', 'conditions' => [['type' => 'hasNoCanceledOrders']]]));
        $notStatic = $this->request('POST', '/v1/customer-streams/' . $dynamic['id'] . '/customers', $cookies, $writing, ['customerId' => $first]);
        static::assertSame(409, $notStatic->getStatusCode());
        static::assertSame('not_static', $this->decode($notStatic)['code']);

        static::assertSame(204, $this->request('DELETE', $path . '/' . $first, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', $path . '/' . $first, $cookies, $writing)->getStatusCode());
        static::assertSame(0, $this->decode($this->request('GET', $path, $cookies))['total']);
    }

    public function testIndexingAndCharts(): void
    {
        $first = $this->insertCustomer('Gamma');
        $second = $this->insertCustomer('Delta');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $state = $this->decode($this->request('GET', '/v1/customer-streams/index-state', $cookies));
        static::assertGreaterThanOrEqual(2, $state['notIndexedCount']);
        static::assertGreaterThanOrEqual($state['notIndexedCount'], $state['customerCount']);

        $lastId = 0;
        for ($step = 0; $step < 1000; ++$step) {
            $batch = $this->request('POST', '/v1/customer-streams/search-index', $cookies, $writing, ['lastId' => $lastId, 'full' => false]);
            static::assertSame(200, $batch->getStatusCode(), (string) $batch->getContent());
            $batch = $this->decode($batch);
            if ($batch['finished']) {
                break;
            }
            static::assertGreaterThan($lastId, $batch['lastId']);
            $lastId = $batch['lastId'];
        }
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_customer_search_index WHERE id IN (?, ?)', [$first, $second]));
        static::assertNotNull($this->decode($this->request('GET', '/v1/customer-streams/index-state', $cookies))['lastIndexTime']);
        static::assertSame(400, $this->request('POST', '/v1/customer-streams/search-index', $cookies, $writing, ['lastId' => -1])->getStatusCode());

        $dynamic = $this->decode($this->request('POST', '/v1/customer-streams', $cookies, $writing, ['name' => $this->marker, 'conditions' => [['type' => 'searchTerm', 'term' => $this->marker]]]));
        $index = $this->request('POST', '/v1/customer-streams/' . $dynamic['id'] . '/index', $cookies, $writing, ['offset' => 0]);
        static::assertSame(200, $index->getStatusCode(), (string) $index->getContent());
        static::assertSame(['indexed' => true, 'total' => 2, 'offset' => 250, 'finished' => true], $this->decode($index));
        $members = $this->decode($this->request('GET', '/v1/customer-streams/' . $dynamic['id'] . '/customers', $cookies));
        static::assertEqualsCanonicalizing([$first, $second], array_column($members['items'], 'id'));

        $static = $this->decode($this->request('POST', '/v1/customer-streams', $cookies, $writing, ['name' => $this->marker . ' fest', 'static' => true]));
        static::assertFalse($this->decode($this->request('POST', '/v1/customer-streams/' . $static['id'] . '/index', $cookies, $writing, []))['indexed']);
        static::assertSame(404, $this->request('POST', '/v1/customer-streams/999999999/index', $cookies, $writing, [])->getStatusCode());

        $chart = $this->decode($this->request('GET', '/v1/customer-streams/chart?months=3&streamId=' . $dynamic['id'], $cookies));
        static::assertCount(3, $chart['months']);
        static::assertSame(date('Y-m'), $chart['months'][2]['month']);
        static::assertSame(['month', 'orderCount', 'minAmount', 'maxAmount', 'averageProductAmount'], array_keys($chart['months'][0]));
        static::assertCount(12, $this->decode($this->request('GET', '/v1/customer-streams/chart', $cookies))['months']);
        static::assertSame(400, $this->request('GET', '/v1/customer-streams/chart?months=0', $cookies)->getStatusCode());
        $perStream = $this->decode($this->request('GET', '/v1/customer-streams/chart/amount-per-stream?months=2', $cookies));
        static::assertContains(['id' => $dynamic['id'], 'name' => $this->marker], $perStream['streams']);
        static::assertCount(2, $perStream['months']);
        static::assertArrayHasKey((string) $dynamic['id'], $perStream['months'][1]['streams']);
    }

    private function insertCustomer(string $lastname): int
    {
        $user = $this->connection->fetchAssociative('SELECT * FROM s_user ORDER BY id LIMIT 1');
        $address = $this->connection->fetchAssociative('SELECT * FROM s_user_addresses ORDER BY id LIMIT 1');
        static::assertIsArray($user);
        static::assertIsArray($address);
        unset($user['id'], $address['id']);
        $user = array_merge($user, [
            'email' => $this->marker . '.' . strtolower($lastname) . '@example.org',
            'customernumber' => $this->marker . $lastname,
            'firstname' => 'Test',
            'lastname' => $lastname,
            'default_billing_address_id' => null,
            'default_shipping_address_id' => null,
        ]);
        $id = $this->insertRow('s_user', $user);
        $addressId = $this->insertRow('s_user_addresses', array_merge($address, ['user_id' => $id, 'lastname' => $lastname]));
        $this->connection->update('s_user', ['default_billing_address_id' => $addressId, 'default_shipping_address_id' => $addressId], ['id' => $id]);

        return $id;
    }

    /**
     * @param array<string, mixed> $row all columns of a row read with SELECT *
     */
    private function insertRow(string $table, array $row): int
    {
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($row)));
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->connection->quoteIdentifier($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($row), '?')) . ')',
            array_values($row)
        );

        return (int) $this->connection->lastInsertId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
