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
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Customer list and deleting through the Admin API (step C3a1, docs/admin-api/README.md).
 */
class CustomerApiTest extends TestCase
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
        $this->marker = 'n5c' . bin2hex(random_bytes(4));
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

    public function testListSearchFilterAndSort(): void
    {
        $guest = $this->insertCustomer('Zeta', 'Berlin', true, '2026-01-15');
        $customer = $this->insertCustomer('Alpha', 'Hamburg', false, null);
        $this->login();
        $cookies = $this->sessionCookie();

        $response = $this->request('GET', '/v1/customers?q=' . $this->marker . '&sort=lastname', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(2, $data['meta']['total']);
        static::assertSame([$customer, $guest], array_column($data['data'], 'id'));
        $row = $data['data'][1];
        static::assertSame('Zeta', $row['lastname']);
        static::assertSame('Berlin', $row['city']);
        static::assertTrue($row['guest']);
        static::assertSame('2026-01-15', $row['birthday']);
        static::assertIsString($row['country']);
        static::assertIsString($row['customerGroup']);
        static::assertArrayNotHasKey('password', $row);
        static::assertArrayNotHasKey('hashPassword', $row);

        $filtered = $this->decode($this->request('GET', '/v1/customers?q=' . $this->marker . '&filter[guest]=true', $cookies));
        static::assertSame([$guest], array_column($filtered['data'], 'id'));
        $byCity = $this->decode($this->request('GET', '/v1/customers?q=' . $this->marker . '&filter[city][contains]=ambur', $cookies));
        static::assertSame([$customer], array_column($byCity['data'], 'id'));

        static::assertSame(400, $this->request('GET', '/v1/customers?filter[password]=x', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/customers?sort=country,-nope', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', '/v1/customers')->getStatusCode());

        $schema = $this->decode($this->request('GET', '/v1/customers/schema', $cookies));
        static::assertSame('-id', $schema['defaultSort']);
        static::assertContains('email', array_column(array_filter($schema['columns'], static fn (array $column): bool => $column['searchable']), 'name'));

        $options = $this->decode($this->request('GET', '/v1/customers/filter-options', $cookies));
        static::assertNotEmpty($options['customerGroups']);
        static::assertNotEmpty($options['shops']);
        static::assertNotEmpty($options['countries']);
        static::assertSame(['id', 'name', 'active'], array_keys($options['countries'][0]));
        static::assertTrue($options['countries'][0]['active'], 'active countries first');
    }

    public function testDeleteRemovesStreamAssignmentsAndNeedsCsrf(): void
    {
        $first = $this->insertCustomer('Eins', 'Köln', false, null);
        $second = $this->insertCustomer('Zwei', 'Bonn', false, null);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        static::assertSame(403, $this->request('DELETE', '/v1/customers/' . $first, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('DELETE', '/v1/customers/' . $first, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$first]));
        static::assertSame(404, $this->request('DELETE', '/v1/customers/' . $first, $cookies, $writing)->getStatusCode());
        static::assertSame(400, $this->request('DELETE', '/v1/customers/abc', $cookies, $writing)->getStatusCode());

        $many = $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => [$second, $first]]);
        static::assertSame(200, $many->getStatusCode(), (string) $many->getContent());
        static::assertSame(['deleted' => [$second], 'notFound' => [$first]], $this->decode($many));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_user WHERE id = ?', [$second]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user_addresses WHERE user_id IN (?, ?)', [$first, $second]));

        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => []])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => ['x']])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/customers/delete', $cookies, $writing, ['ids' => range(1, 101)])->getStatusCode());
    }

    /**
     * A copy of the first customer of the test shop with its default billing address, marked for the search.
     */
    private function insertCustomer(string $lastname, string $city, bool $guest, ?string $birthday): int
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
            'accountmode' => $guest ? 1 : 0,
            'birthday' => $birthday,
            'default_billing_address_id' => null,
            'default_shipping_address_id' => null,
        ]);
        $id = $this->insertRow('s_user', $user);
        $address = array_merge($address, ['user_id' => $id, 'city' => $city, 'zipcode' => '12345', 'lastname' => $lastname]);
        $addressId = $this->insertRow('s_user_addresses', $address);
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
