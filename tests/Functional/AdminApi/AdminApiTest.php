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
use Nuevo5\AdminApi\Security\IntegrationTokenRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSaveSubscriber;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Models\Article\Detail;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Cookie;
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

    /**
     * The routes of the core come prepared with the container, so a request creates only the controller it calls.
     */
    public function testRequestCreatesOnlyItsController(): void
    {
        $controllers = new ReflectionProperty(AdminApiHandler::class, 'controllers');
        $controllers->setValue($this->handler, null);
        (new ReflectionProperty(AdminApiHandler::class, 'routes'))->setValue($this->handler, null);

        $response = $this->handler->handle(Request::create(self::ORIGIN . '/admin-api/v1/me'));
        static::assertSame(401, $response->getStatusCode());
        static::assertNull($controllers->getValue($this->handler));

        // An unknown address is compared with the routes of all controllers, those of plugins included
        $response = $this->handler->handle(Request::create(self::ORIGIN . '/admin-api/v1/unknown-address'));
        static::assertSame(404, $response->getStatusCode());
        static::assertNotEmpty($controllers->getValue($this->handler));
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
        static::assertTrue($this->decode($me)['user']['role']['admin'], 'demo has the administrator role');
        $extensions = $this->decode($this->request('GET', '/v1/extensions', $this->sessionCookie()));
        static::assertSame([[], $extensions], [$extensions['data'], $this->decode($me)['extensions']], 'without plugins the backend need not ask');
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

    public function testEmojiInTheUserNameIsAnsweredLikeAnUnknownUser(): void
    {
        $sum = fn (): string => (string) $this->getContainer()->get(Connection::class)->fetchOne('SELECT SUM(failedlogins) FROM s_core_auth');
        $before = $sum();
        $unknown = $this->login('n5-nobody', 'wrong-password');
        $emoji = $this->login('demo😀', 'wrong-password');

        static::assertSame([401, 401], [$unknown->getStatusCode(), $emoji->getStatusCode()]);
        static::assertSame($this->decode($unknown), $this->decode($emoji));
        static::assertSame($before, $sum());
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

    public function testUnknownQueryParametersAreRejected(): void
    {
        $container = $this->getContainer();
        $handler = new AdminApiHandler(
            [new AclFixtureController()],
            $container,
            $container->get(AdminPaths::class),
            $container->get(BackendSessionManager::class),
            new NullLogger()
        );

        // Checked after the sign-in: anonymous callers do not learn the parameters
        static::assertSame(401, $handler->handle($this->createRequest('GET', '/v1/fixture/customer?search=x'))->getStatusCode());

        $token = $this->decode($this->login('demo', 'demo'))['csrfToken'];
        $cookies = $this->sessionCookie();

        $typo = $handler->handle($this->createRequest('GET', '/v1/fixture/customer?search=x&limit=5', $cookies));
        static::assertSame(400, $typo->getStatusCode(), (string) $typo->getContent());
        static::assertSame('application/problem+json', $typo->headers->get('Content-Type'));
        $problem = $this->decode($typo);
        static::assertSame('Bad Request', $problem['title']);
        static::assertSame(['search'], $problem['unknownParameters']);
        static::assertSame(['q', 'limit', 'filter'], $problem['allowedParameters']);
        static::assertSame('Unknown query parameter(s): search. Allowed: q, limit, filter.', $problem['detail']);

        $allowed = $handler->handle($this->createRequest('GET', '/v1/fixture/customer?q=x&limit=5&filter[active]=1&filter[name][contains]=a', $cookies));
        static::assertSame(200, $allowed->getStatusCode(), (string) $allowed->getContent());

        // Array parameters count by their root name
        $nested = $handler->handle($this->createRequest('GET', '/v1/fixture/customer?filters[active]=1', $cookies));
        static::assertSame(400, $nested->getStatusCode());
        static::assertSame(['filters'], $this->decode($nested)['unknownParameters']);

        $none = $handler->handle($this->createRequest('GET', '/v1/fixture/unknown?_=1', $cookies));
        static::assertSame(403, $none->getStatusCode(), 'the privilege is checked first');

        $me = $this->request('GET', '/v1/me?_=123', $cookies);
        static::assertSame(400, $me->getStatusCode());
        $problem = $this->decode($me);
        static::assertSame(['_'], $problem['unknownParameters']);
        static::assertSame([], $problem['allowedParameters']);
        static::assertStringContainsString('This route accepts no query parameters.', $problem['detail']);

        // Also for writing requests
        $logout = $this->request('POST', '/v1/auth/logout?force=1', $cookies, ['HTTP_X_CSRF_TOKEN' => $token]);
        static::assertSame(400, $logout->getStatusCode());
        static::assertSame(200, $this->request('GET', '/v1/me', $cookies)->getStatusCode(), 'the session is still there');
    }

    public function testIntegrationTokenLifecycle(): void
    {
        $csrf = $this->decode($this->login('demo', 'demo'))['csrfToken'];
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $roles = $this->decode($this->request('GET', '/v1/roles', $cookies))['items'];
        static::assertContains(1, array_column($roles, 'id'));

        $body = ['name' => 'ERP test', 'roleId' => 1, 'expiresAt' => null];
        $unconfirmed = $this->request('POST', '/v1/integration-tokens', $cookies, $writing, $body);
        static::assertSame([403, 'password_required'], [$unconfirmed->getStatusCode(), $this->decode($unconfirmed)['code'] ?? null]);
        static::assertSame(200, $this->request('POST', '/v1/auth/confirm-password', $cookies, $writing, ['password' => 'demo'])->getStatusCode());
        $created = $this->request('POST', '/v1/integration-tokens', $cookies, $writing, $body);
        static::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $data = $this->decode($created);
        $token = $data['token'];
        static::assertIsString($token);
        static::assertTrue(IntegrationTokenRepository::looksLikeToken($token));
        static::assertNull($data['expiresAt']);

        $stored = $this->getContainer()->get(Connection::class)->fetchAssociative('SELECT * FROM s_nuevo5_admin_api_token WHERE id = ?', [$data['id']]);
        static::assertIsArray($stored);
        static::assertSame(hash('sha256', $token), $stored['token_hash']);
        static::assertNotContains($token, $stored, 'the token itself must not be stored');

        $list = $this->decode($this->request('GET', '/v1/integration-tokens', $cookies))['items'];
        $entry = array_values(array_filter($list, static fn (array $item): bool => $item['id'] === $data['id']))[0] ?? null;
        static::assertIsArray($entry);
        static::assertSame('ERP test', $entry['name']);
        static::assertSame(substr($token, 0, 14), $entry['prefix']);
        static::assertArrayNotHasKey('token', $entry);

        $bearer = ['HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        $me = $this->request('GET', '/v1/me', [], $bearer);
        static::assertSame(200, $me->getStatusCode(), (string) $me->getContent());
        static::assertSame('integration:ERP test', $this->decode($me)['user']['username']);
        static::assertNull($this->decode($me)['csrfToken']);
        static::assertSame(200, $this->request('GET', '/v1/menu', [], $bearer)->getStatusCode());
        static::assertNotNull($this->getContainer()->get(Connection::class)->fetchOne('SELECT last_used_at FROM s_nuevo5_admin_api_token WHERE id = ?', [$data['id']]));

        // A token can neither manage tokens nor end a session
        static::assertSame(403, $this->request('GET', '/v1/integration-tokens', [], $bearer)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/integration-tokens', [], $bearer, ['name' => 'x', 'roleId' => 1])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/auth/logout', [], $bearer)->getStatusCode());

        static::assertSame(403, $this->request('DELETE', '/v1/integration-tokens/' . $data['id'], $cookies)->getStatusCode(), 'CSRF token required');
        static::assertSame(204, $this->request('DELETE', '/v1/integration-tokens/' . $data['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/integration-tokens/' . $data['id'], $cookies, $writing)->getStatusCode());

        $revoked = $this->request('GET', '/v1/me', [], $bearer);
        static::assertSame(401, $revoked->getStatusCode());
        static::assertSame('Bearer error="invalid_token"', $revoked->headers->get('WWW-Authenticate'));
    }

    public function testExpiredUnknownAndMalformedTokensAreRejected(): void
    {
        $tokens = $this->getContainer()->get(IntegrationTokenRepository::class);
        $expired = $tokens->create('expired', 1, new DateTime('-1 day'), null)['token'];

        foreach ([$expired, 'nv5at_' . str_repeat('A', 43), 'not-a-token', ''] as $token) {
            $response = $this->request('GET', '/v1/me', [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
            static::assertSame(401, $response->getStatusCode(), $token);
        }
    }

    public function testCreatingTokensValidatesInput(): void
    {
        $csrf = $this->decode($this->login('demo', 'demo'))['csrfToken'];
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        static::assertSame(200, $this->request('POST', '/v1/auth/confirm-password', $cookies, $writing, ['password' => 'demo'])->getStatusCode());

        foreach ([
            ['name' => '', 'roleId' => 1],
            ['name' => 'x'],
            ['name' => 'x', 'roleId' => 999999],
            ['name' => 'x', 'roleId' => 1, 'expiresAt' => '2000-01-01'],
            ['name' => 'x', 'roleId' => 1, 'expiresAt' => (new DateTime('+800 days'))->format('Y-m-d')],
            ['name' => 'x', 'roleId' => 1, 'expiresAt' => '31.12.2030'],
        ] as $body) {
            $response = $this->request('POST', '/v1/integration-tokens', $cookies, $writing, $body);
            static::assertSame(400, $response->getStatusCode(), (string) json_encode($body));
        }

        $valid = $this->request('POST', '/v1/integration-tokens', $cookies, $writing, ['name' => 'x', 'roleId' => 1, 'expiresAt' => (new DateTime('+30 days'))->format('Y-m-d')]);
        static::assertSame(201, $valid->getStatusCode(), (string) $valid->getContent());
        static::assertStringContainsString('T23:59:59', (string) $this->decode($valid)['expiresAt']);
    }

    public function testTokenActsWithThePrivilegesOfItsRole(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth_roles', [
            'name' => 'nuevo5_token_test_role',
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $restrictedRole = (int) $connection->lastInsertId();
        $tokens = $this->getContainer()->get(IntegrationTokenRepository::class);
        $restricted = $tokens->create('restricted', $restrictedRole, null, null)['token'];
        $admin = $tokens->create('admin', 1, null, null)['token'];

        $container = $this->getContainer();
        $handler = new AdminApiHandler(
            [new AclFixtureController()],
            $container,
            $container->get(AdminPaths::class),
            $container->get(BackendSessionManager::class),
            new NullLogger()
        );
        $call = static fn (string $token): int => $handler->handle(
            Request::create('/admin-api/v1/fixture/customer', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $token])
        )->getStatusCode();

        static::assertSame(200, $call($admin));
        static::assertSame(403, $call($restricted));

        $connection->update('s_core_auth_roles', ['enabled' => 0], ['id' => $restrictedRole]);
        $container->get('models')->clear();
        static::assertSame(401, $call($restricted), 'inactive role');
    }

    /**
     * The Admin API does not run the dispatch loop, at whose end the noted changes were saved for the search index.
     */
    public function testChangedVariantIsNotedForTheSearchIndex(): void
    {
        $container = $this->getContainer();
        $connection = $container->get(Connection::class);
        $connection->executeStatement('DELETE FROM s_es_backlog');
        $settings = new Container();
        $settings->setParameter('shopware.es.enabled', true);
        $settings->setParameter('shopware.es.write_backlog', true);
        $settings->set(BacklogProcessorInterface::class, $container->get('shopware_elastic_search.backlog_processor'));
        $subscriber = new ORMBacklogSubscriber($settings);
        $models = $container->get('models');
        $models->getEventManager()->addEventSubscriber($subscriber);

        try {
            $handler = new AdminApiHandler(
                [new AclFixtureController()],
                $container,
                $container->get(AdminPaths::class),
                $container->get(BackendSessionManager::class),
                new NullLogger(),
                null,
                new ORMBacklogSaveSubscriber($subscriber, $settings)
            );
            $token = $this->decode($this->login('demo', 'demo'))['csrfToken'];
            $response = $handler->handle($this->createRequest('POST', '/v1/fixture/stock', $this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $token]));
        } finally {
            $models->getEventManager()->removeEventSubscriber($subscriber);
        }

        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(
            [['event' => ORMBacklogSubscriber::EVENT_VARIANT_UPDATED, 'payload' => json_encode(['number' => $this->decode($response)['number']])]],
            $connection->fetchAllAssociative("SELECT event, payload FROM s_es_backlog WHERE event LIKE 'variant%'")
        );
    }

    /**
     * Every renewal of the session id, in either backend, sends the cookie for both paths.
     */
    public function testCookiesForBothBackends(): void
    {
        $manager = $this->getContainer()->get(BackendSessionManager::class);
        $request = Request::create('/backend/Login/login');
        $response = new Response();
        $manager->addCookies($request, $response, 'abcdefghijklmnopqrstuvwxyz');

        $cookies = $response->headers->getCookies();
        static::assertSame(['/admin-api/', '/backend/'], array_map(static fn (Cookie $cookie): string => $cookie->getPath(), $cookies));
        foreach ($cookies as $cookie) {
            static::assertSame('abcdefghijklmnopqrstuvwxyz', $cookie->getValue());
            static::assertTrue($cookie->isHttpOnly());
        }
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
    #[AdminRoute(path: '/fixture/customer', methods: ['GET'], name: 'fixture.customer', acl: 'customer:read', query: ['q', 'limit', 'filter'])]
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

    /**
     * @return array{number: string|null}
     */
    #[AdminRoute(path: '/fixture/stock', methods: ['POST'], name: 'fixture.stock', acl: 'article:save')]
    public function stock(Request $request, AdminApiContext $context): array
    {
        $variant = Shopware()->Models()->getRepository(Detail::class)->findOneBy([]);
        TestCase::assertInstanceOf(Detail::class, $variant);
        $variant->setInStock($variant->getInStock() + 1);
        Shopware()->Models()->flush();

        return ['number' => $variant->getNumber()];
    }
}
