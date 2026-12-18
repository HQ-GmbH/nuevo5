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

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerException;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Acl;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Log in as customer" (step C3a8): one-time link of the Admin API (POST /v1/customers/{id}/login-as) and the
 * token rules of {@see LoginAsCustomerService}. The shop side is tested in LoginAsCustomerControllerTest.
 */
class CustomerLoginApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private LoginAsCustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->service = $container->get(LoginAsCustomerService::class);
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        $container->reset('acl');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testIssuesAOneTimeLinkIntoTheShopOfTheCustomer(): void
    {
        $customerId = $this->customer();
        $csrf = $this->login('demo', 'demo');
        $cookies = $this->sessionCookie();
        $path = '/v1/customers/' . $customerId . '/login-as';

        static::assertTrue($this->decode($this->request('GET', '/v1/customers/' . $customerId, $cookies))['canLoginAs']);
        static::assertSame(403, $this->request('POST', $path, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(401, $this->request('POST', $path, [], ['HTTP_X_CSRF_TOKEN' => $csrf])->getStatusCode(), 'without session');

        $response = $this->request('POST', $path, $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $data = $this->decode($response);
        static::assertSame(LoginAsCustomerService::TTL, $data['expiresIn']);
        static::assertSame(60, $data['expiresIn']);
        $shopId = (int) $this->connection->fetchOne('SELECT language FROM s_user WHERE id = ?', [$customerId]);
        static::assertSame($shopId, $data['shop']['id']);

        $url = parse_url($data['url']);
        static::assertIsArray($url);
        static::assertContains($url['scheme'] ?? '', ['http', 'https']);
        static::assertStringEndsWith('/loginascustomer', $url['path'] ?? '');
        parse_str($url['query'] ?? '', $query);
        static::assertSame((string) $customerId, $query['customerId'] ?? null);
        $token = $query['token'] ?? null;
        static::assertIsString($token);
        static::assertTrue(LoginAsCustomerService::looksLikeToken($token));

        // Only the hash is stored, bound to the backend user, the customer and the shop
        $stored = $this->connection->fetchAssociative(
            'SELECT hash, data, TIMESTAMPDIFF(SECOND, NOW(), datum) AS ttl FROM s_core_optin WHERE type = ? AND hash = ?',
            [LoginAsCustomerService::OPTIN_TYPE, LoginAsCustomerService::hash($token)]
        );
        static::assertIsArray($stored);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE hash = ?', [$token]));
        static::assertLessThanOrEqual(60, (int) $stored['ttl']);
        static::assertGreaterThan(50, (int) $stored['ttl']);
        $userId = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        static::assertSame(['userId' => $userId, 'customerId' => $customerId, 'shopId' => $shopId], json_decode((string) $stored['data'], true));

        // Logged without the token
        $log = $this->connection->fetchAssociative("SELECT * FROM s_core_log WHERE `key` = 'Login as customer' ORDER BY id DESC LIMIT 1");
        static::assertIsArray($log);
        static::assertStringContainsString('link issued: customer ' . $customerId, (string) $log['text']);
        static::assertStringContainsString('backend user ' . $userId . ' (demo)', (string) $log['text']);
        static::assertStringNotContainsString($token, implode(' ', array_map('strval', $log)));

        static::assertSame(['userId' => $userId, 'customerId' => $customerId, 'shopId' => $shopId], $this->service->redeem($token, $customerId, $shopId));
    }

    public function testRefusesUnknownInactiveAndLockedCustomers(): void
    {
        $inactive = $this->customer();
        $this->connection->executeStatement('UPDATE s_user SET active = 0 WHERE id = ?', [$inactive]);
        $locked = $this->customer();
        $this->connection->executeStatement('UPDATE s_user SET lockeduntil = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?', [$locked]);
        $csrf = $this->login('demo', 'demo');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        static::assertSame(404, $this->request('POST', '/v1/customers/999999999/login-as', $cookies, $writing)->getStatusCode());
        $response = $this->request('POST', '/v1/customers/' . $inactive . '/login-as', $cookies, $writing);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        static::assertSame('inactive', $this->decode($response)['code']);
        static::assertSame('locked', $this->decode($this->request('POST', '/v1/customers/' . $locked . '/login-as', $cookies, $writing))['code']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));
    }

    public function testNeedsThePrivilegePerformOrder(): void
    {
        $customerId = $this->customer();
        $roleId = $this->roleWith(['read', 'detail']);
        $this->createUser('n5_no_perform_order', $roleId);
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_no_perform_order', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $detail = $this->request('GET', '/v1/customers/' . $customerId, $cookies);
        static::assertSame(200, $detail->getStatusCode(), (string) $detail->getContent());
        static::assertFalse($this->decode($detail)['canLoginAs']);

        $response = $this->request('POST', '/v1/customers/' . $customerId . '/login-as', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf]);
        static::assertSame(403, $response->getStatusCode());
        static::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));

        // The shop checks the privilege again when the link is redeemed
        $service = $this->freshService();
        $restricted = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'n5_no_perform_order'");
        static::assertFalse($service->isAllowed($restricted));
        static::assertTrue($service->isAllowed((int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'")));
        $this->connection->executeStatement('UPDATE s_core_auth SET active = 0 WHERE id = ?', [$restricted]);
        static::assertFalse($service->isAllowed($restricted));
        static::assertFalse($service->isAllowed(999999999));
    }

    public function testNotForIntegrationTokens(): void
    {
        $customerId = $this->customer();
        $token = $this->getContainer()->get(IntegrationTokenRepository::class)->create('n5 login-as test', 1, null, null)['token'];

        $response = $this->request('POST', '/v1/customers/' . $customerId . '/login-as', [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        static::assertSame(403, $response->getStatusCode());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));
        static::assertFalse($this->decode($this->request('GET', '/v1/customers/' . $customerId, [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]))['canLoginAs']);
    }

    public function testTokenWorksOnlyOnce(): void
    {
        $token = $this->service->issue(1, 7, 1);

        static::assertSame(['userId' => 1, 'customerId' => 7, 'shopId' => 1], $this->service->redeem($token, 7, 1));
        $this->assertRejected(LoginAsCustomerException::UNKNOWN, $token, 7, 1);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));
    }

    public function testExpiredTokenIsRejectedAndDeleted(): void
    {
        $token = $this->service->issue(1, 7, 1);
        $this->connection->executeStatement(
            'UPDATE s_core_optin SET datum = NOW() - INTERVAL 1 SECOND WHERE type = ? AND hash = ?',
            [LoginAsCustomerService::OPTIN_TYPE, LoginAsCustomerService::hash($token)]
        );

        $this->assertRejected(LoginAsCustomerException::EXPIRED, $token, 7, 1);
        $this->assertRejected(LoginAsCustomerException::UNKNOWN, $token, 7, 1);

        // Issuing removes expired tokens of earlier calls
        $old = $this->service->issue(1, 8, 1);
        $this->connection->executeStatement('UPDATE s_core_optin SET datum = NOW() - INTERVAL 1 SECOND WHERE hash = ?', [LoginAsCustomerService::hash($old)]);
        $this->service->issue(1, 9, 1);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_core_optin WHERE hash = ?', [LoginAsCustomerService::hash($old)]));
    }

    public function testTokenIsBoundToCustomerAndShop(): void
    {
        $token = $this->service->issue(1, 7, 1);
        $this->assertRejected(LoginAsCustomerException::OTHER_CUSTOMER, $token, 8, 1);
        // A failed attempt uses the token up
        $this->assertRejected(LoginAsCustomerException::UNKNOWN, $token, 7, 1);

        $token = $this->service->issue(1, 7, 1);
        $this->assertRejected(LoginAsCustomerException::OTHER_SHOP, $token, 7, 2);

        $this->assertRejected(LoginAsCustomerException::UNKNOWN, 'nv5cl_' . str_repeat('a', 43), 7, 1);
        $this->assertRejected(LoginAsCustomerException::UNKNOWN, '', 7, 1);
        $this->assertRejected(LoginAsCustomerException::UNKNOWN, LoginAsCustomerService::hash($this->service->issue(1, 7, 1)), 7, 1);
    }

    private function assertRejected(string $reason, string $token, int $customerId, int $shopId): void
    {
        try {
            $this->service->redeem($token, $customerId, $shopId);
            static::fail('The token must be rejected: ' . $reason);
        } catch (LoginAsCustomerException $exception) {
            static::assertSame($reason, $exception->getReason());
        }
    }

    private function freshService(): LoginAsCustomerService
    {
        $container = $this->getContainer();
        $container->get('models')->clear();

        return new LoginAsCustomerService(
            $this->connection,
            $container->get('models'),
            new Shopware_Components_Acl($container->get('models')),
            $container->get(IpAnonymizerInterface::class),
            new NullLogger()
        );
    }

    /**
     * A copy of the first customer of the test shop, active and not locked.
     */
    private function customer(): int
    {
        $user = $this->connection->fetchAssociative('SELECT * FROM s_user ORDER BY id LIMIT 1');
        static::assertIsArray($user);
        unset($user['id']);
        $user = array_merge($user, [
            'email' => 'n5login' . bin2hex(random_bytes(4)) . '@example.org',
            'customernumber' => 'n5l' . bin2hex(random_bytes(3)),
            'active' => 1,
            'lockeduntil' => null,
            'default_billing_address_id' => null,
            'default_shipping_address_id' => null,
        ]);
        $columns = array_map(fn (string $column): string => $this->connection->quoteIdentifier($column), array_map('strval', array_keys($user)));
        $this->connection->executeStatement(
            'INSERT INTO s_user (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, \count($user), '?')) . ')',
            array_values($user)
        );

        return (int) $this->connection->lastInsertId();
    }

    /**
     * A role with the given privileges of the resource "customer" only.
     *
     * @param list<string> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_login_as_test_role',
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $this->connection->lastInsertId();
        $resourceId = (int) $this->connection->fetchOne("SELECT id FROM s_core_acl_resources WHERE name = 'customer'");
        foreach ($privileges as $privilege) {
            $privilegeId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_privileges WHERE resourceID = ? AND name = ?', [$resourceId, $privilege]);
            static::assertGreaterThan(0, $privilegeId, $privilege);
            $this->connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $resourceId, 'privilegeID' => $privilegeId]);
        }

        return $roleId;
    }

    private function createUser(string $username, int $roleId): void
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());

        $this->connection->insert('s_core_auth', [
            'roleID' => $roleId,
            'username' => $username,
            'password' => $encoder->encodePassword('secret-password-1'),
            'encoder' => $encoder->getName(),
            'localeID' => 1,
            'name' => $username,
            'email' => $username . '@example.org',
            'active' => 1,
            'failedlogins' => 0,
            'lockeduntil' => (new DateTime('1970-01-01'))->format('Y-m-d H:i:s'),
        ]);
    }

    private function login(string $username, string $password): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => $username, 'password' => $password]);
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
