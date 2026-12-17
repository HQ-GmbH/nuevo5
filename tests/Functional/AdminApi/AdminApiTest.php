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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API step C1a against the database: sign-in shared with the Ext JS backend, lock, CSRF, origin, ACL,
 * error format and menu (docs/admin-api/README.md).
 */
class AdminApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORIGIN = 'http://localhost';

    private AdminApiHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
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

    public function testWrongPasswordGivesProblem(): void
    {
        $response = $this->login('demo', 'wrong');

        static::assertSame(401, $response->getStatusCode());
        static::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $problem = $this->decode($response);
        static::assertSame(401, $problem['status']);
        static::assertSame('Unauthorized', $problem['title']);
        static::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        static::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function testLoginSetsCookieForBothBackendsAndMeWorks(): void
    {
        $response = $this->login('demo', 'demo');
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $data = $this->decode($response);
        static::assertSame('demo', $data['user']['username']);
        static::assertIsString($data['csrfToken']);
        static::assertSame(['admin' => 'admin', 'adminApi' => 'admin-api', 'legacyBackend' => 'backend'], $data['paths']);
        static::assertArrayNotHasKey('password', $data['user']);

        $paths = [];
        foreach ($response->headers->getCookies() as $cookie) {
            static::assertSame(BackendSessionManager::SESSION_NAME, $cookie->getName());
            static::assertTrue($cookie->isHttpOnly());
            static::assertSame('lax', $cookie->getSameSite());
            $paths[] = $cookie->getPath();
        }
        sort($paths);
        static::assertSame(['/admin-api/', '/backend/'], $paths);

        $me = $this->request('GET', '/v1/me', $this->sessionCookie());
        static::assertSame(200, $me->getStatusCode(), (string) $me->getContent());
        static::assertSame('demo', $this->decode($me)['user']['username']);
    }

    public function testMeWithoutSessionIsUnauthorized(): void
    {
        $response = $this->request('GET', '/v1/me');

        static::assertSame(401, $response->getStatusCode());
        static::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function testLogoutNeedsCsrfTokenAndEndsTheSession(): void
    {
        $token = $this->decode($this->login('demo', 'demo'))['csrfToken'];
        $cookies = $this->sessionCookie();

        static::assertSame(403, $this->request('POST', '/v1/auth/logout', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/auth/logout', $cookies, ['HTTP_X_CSRF_TOKEN' => 'wrong'])->getStatusCode());

        $logout = $this->request('POST', '/v1/auth/logout', $cookies, ['HTTP_X_CSRF_TOKEN' => $token]);
        static::assertSame(204, $logout->getStatusCode(), (string) $logout->getContent());
        static::assertCount(2, $logout->headers->getCookies());

        static::assertSame(401, $this->request('GET', '/v1/me', $cookies)->getStatusCode());
    }

    public function testOtherOriginIsRejected(): void
    {
        $response = $this->request('POST', '/v1/auth/login', [], ['HTTP_ORIGIN' => 'https://evil.example'], ['username' => 'demo', 'password' => 'demo']);

        static::assertSame(403, $response->getStatusCode());
        static::assertFalse($this->getContainer()->initialized('backendsession') && $this->getContainer()->get('auth')->hasIdentity());
    }

    public function testBodyMustBeJson(): void
    {
        $request = Request::create('/admin-api/v1/auth/login', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ORIGIN' => self::ORIGIN], 'username=demo&password=demo');

        static::assertSame(415, $this->handler->handle($request)->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/auth/login', [], [], null, '{no json')->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo'])->getStatusCode());
    }

    public function testUnknownRouteAndWrongMethod(): void
    {
        static::assertSame(404, $this->request('GET', '/v1/does-not-exist')->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v2/me')->getStatusCode());

        $response = $this->request('GET', '/v1/auth/login');
        static::assertSame(405, $response->getStatusCode());
        static::assertSame('POST', $response->headers->get('Allow'));
    }

    public function testAccountIsLockedAfterFailedAttempts(): void
    {
        $username = 'adminapi' . bin2hex(random_bytes(4));
        $this->createUser($username, 'correct-password');

        for ($i = 0; $i < 6; ++$i) {
            static::assertSame(401, $this->login($username, 'wrong-password')->getStatusCode());
        }

        $locked = $this->login($username, 'correct-password');
        static::assertSame(401, $locked->getStatusCode());
        $wrong = $this->login($username, 'wrong-password');
        static::assertSame($this->decode($wrong), $this->decode($locked), 'locked and wrong password must give the same answer');
    }

    public function testMenuIsFilteredTreeWithLegacyTargets(): void
    {
        $this->login('demo', 'demo');
        $response = $this->request('GET', '/v1/menu', $this->sessionCookie());

        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $items = $this->decode($response)['items'];
        static::assertNotEmpty($items);
        foreach ($items as $item) {
            static::assertSame('legacy', $item['target']);
            static::assertIsString($item['label']);
            static::assertIsArray($item['children']);
        }
    }

    public function testAclOfRoutes(): void
    {
        $container = $this->getContainer();
        $handler = new AdminApiHandler(
            [new AclFixtureController()],
            $container,
            $container->get(AdminPaths::class),
            $container->get(BackendSessionManager::class),
            new NullLogger()
        );

        $this->login('demo', 'demo');
        $cookies = $this->sessionCookie();

        $allowed = $handler->handle($this->createRequest('GET', '/v1/fixture/customer', $cookies));
        static::assertSame(200, $allowed->getStatusCode(), (string) $allowed->getContent());

        $missingResource = $handler->handle($this->createRequest('GET', '/v1/fixture/unknown', $cookies));
        static::assertSame(403, $missingResource->getStatusCode());

        $anonymous = $handler->handle($this->createRequest('GET', '/v1/fixture/customer'));
        static::assertSame(401, $anonymous->getStatusCode());
    }

    /**
     * The Ext JS sign-in (Shopware_Controllers_Backend_Login) uses this to set the cookie for the Admin API path.
     */
    public function testApiCookieForTheExtJsSignIn(): void
    {
        $manager = $this->getContainer()->get(BackendSessionManager::class);
        $request = Request::create('/backend/Login/login');
        $response = new Response();
        $manager->addApiCookie($request, $response, 'abcdefghijklmnopqrstuvwxyz');

        $cookies = $response->headers->getCookies();
        static::assertCount(1, $cookies);
        static::assertSame('/admin-api/', $cookies[0]->getPath());
        static::assertSame('abcdefghijklmnopqrstuvwxyz', $cookies[0]->getValue());
    }

    private function login(string $username, string $password): Response
    {
        return $this->request('POST', '/v1/auth/login', [], [], ['username' => $username, 'password' => $password]);
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null, ?string $raw = null): Response
    {
        return $this->handler->handle($this->createRequest($method, $path, $cookies, $server, $json, $raw));
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function createRequest(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null, ?string $raw = null): Request
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => self::ORIGIN];
        }
        $content = $raw ?? ($json !== null ? (string) json_encode($json) : null);

        return Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $content);
    }

    /**
     * Cookie as the browser would send it: the ID of the current (mock) backend session.
     *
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

    private function createUser(string $username, string $password): void
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());

        $this->getContainer()->get(Connection::class)->insert('s_core_auth', [
            'roleID' => 1,
            'username' => $username,
            'password' => $encoder->encodePassword($password),
            'encoder' => $encoder->getName(),
            'localeID' => 1,
            'name' => $username,
            'email' => $username . '@example.org',
            'active' => 1,
            'failedlogins' => 0,
            'lockeduntil' => (new DateTime('1970-01-01'))->format('Y-m-d H:i:s'),
        ]);
    }
}

/**
 * @internal
 */
final class AclFixtureController
{
    /**
     * @return array{ok: bool}
     */
    #[AdminRoute(path: '/fixture/customer', methods: ['GET'], name: 'fixture.customer', acl: 'customer:read')]
    public function customer(Request $request, AdminApiContext $context): array
    {
        return ['ok' => true];
    }

    /**
     * @return array{ok: bool}
     */
    #[AdminRoute(path: '/fixture/unknown', methods: ['GET'], name: 'fixture.unknown', acl: 'resource_that_does_not_exist:read')]
    public function unknown(Request $request, AdminApiContext $context): array
    {
        return ['ok' => true];
    }
}
