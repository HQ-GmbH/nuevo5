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
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerException;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Components\Privacy\IpAnonymizerInterface;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware_Components_Acl;

/**
 * "Log in as customer" (step C3a8): one-time link of the Admin API (POST /v1/customers/{id}/login-as) and the
 * token rules of {@see LoginAsCustomerService}. The shop side is tested in LoginAsCustomerControllerTest.
 */
class CustomerLoginApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private LoginAsCustomerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $this->connection = $container->get(Connection::class);
        $this->service = $container->get(LoginAsCustomerService::class);
    }

    public function testIssuesAOneTimeLinkIntoTheShopOfTheCustomer(): void
    {
        $customerId = $this->customer();
        $this->signIn();
        $path = '/v1/customers/' . $customerId . '/login-as';

        static::assertTrue($this->requestJson(200, 'GET', '/v1/customers/' . $customerId)['canLoginAs']);
        $this->requestJson(403, 'POST', $path, csrf: false);
        $this->requestJson(401, 'POST', $path, signedIn: false);

        $response = $this->request('POST', $path);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        // The link signs in without a password, no cache may keep it
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);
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
        $this->signIn();

        $this->requestJson(404, 'POST', '/v1/customers/999999999/login-as');
        $response = $this->requestJson(409, 'POST', '/v1/customers/' . $inactive . '/login-as');
        static::assertSame('inactive', $response['code']);
        static::assertSame('locked', $this->requestJson(409, 'POST', '/v1/customers/' . $locked . '/login-as')['code']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));
    }

    public function testNeedsThePrivilegePerformOrder(): void
    {
        $customerId = $this->customer();
        $restricted = $this->signInWithPrivileges(['customer' => ['read', 'detail']]);
        static::assertFalse($this->requestJson(200, 'GET', '/v1/customers/' . $customerId)['canLoginAs']);
        $this->requestJson(403, 'POST', '/v1/customers/' . $customerId . '/login-as');
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));

        // The shop checks the privilege again when the link is redeemed
        $service = $this->freshService();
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

        $this->requestJson(403, 'POST', '/v1/customers/' . $customerId . '/login-as', signedIn: false, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_optin WHERE type = ?', [LoginAsCustomerService::OPTIN_TYPE]));
        static::assertFalse($this->requestJson(200, 'GET', '/v1/customers/' . $customerId, signedIn: false, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token])['canLoginAs']);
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
}
