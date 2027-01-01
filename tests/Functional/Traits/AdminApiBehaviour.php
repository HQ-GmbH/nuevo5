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

namespace Shopware\Tests\Functional\Traits;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Shopware\Tests\OpenApi\OpenApiDescription;
use Shopware\Tests\Unit\AdminApi\AdminApiModules;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional tests of the Admin API (docs/backend/README.md, "So testet ein Modul"): sign-in, users with single
 * privileges, requests. Every answer is checked against the OpenAPI description. Everything a test writes to the
 * database is rolled back, session and ACL are reset.
 *
 * Contains ContainerTrait and DatabaseTransactionBehaviour, the test class does not use them again. There is one
 * backend session at a time: signing in again replaces the user before.
 */
trait AdminApiBehaviour
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    /**
     * @var array<string, string>
     */
    private array $adminApiCookies = [];

    private ?string $adminApiCsrfToken = null;

    private string $adminApiPassword = '';

    #[Before]
    public function resetAdminApiBefore(): void
    {
        $this->resetAdminApi();
    }

    /**
     * Before the transaction is rolled back, as signing out may write to the database.
     */
    #[After(1)]
    public function resetAdminApiAfter(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $this->resetAdminApi();
    }

    /**
     * Signs in; the following requests carry the session and the CSRF token. Default: administrator of the demo data.
     */
    protected function signIn(string $username = 'demo', string $password = 'demo'): void
    {
        // Roles created in the test: the ACL reads all of them once, when it is built
        $this->getContainer()->reset('acl');
        $this->adminApiCookies = [];
        $this->adminApiCsrfToken = null;
        $csrf = $this->requestJson(200, 'POST', '/v1/auth/login', ['username' => $username, 'password' => $password])['csrfToken'] ?? null;
        static::assertIsString($csrf);
        $this->adminApiCsrfToken = $csrf;
        $this->adminApiPassword = $password;
        // As the browser would send it: the ID of the current (mock) backend session
        $this->adminApiCookies = [BackendSessionManager::SESSION_NAME => str_pad($this->getContainer()->get('backendsession')->getId(), 26, '0')];
    }

    /**
     * Signs in as a new user whose role has only the given privileges.
     *
     * @param array<string, list<string>> $privileges resource => privileges, e.g. ['customer' => ['read', 'detail']]
     *
     * @return int id of the user (s_core_auth)
     */
    protected function signInWithPrivileges(array $privileges): int
    {
        $username = 'n5_test_' . bin2hex(random_bytes(6));
        $password = bin2hex(random_bytes(12));
        $id = $this->createBackendUser($username, $password, $this->createBackendRole($privileges));
        $this->signIn($username, $password);

        return $id;
    }

    /**
     * Confirms the password of the signed-in user, as critical actions need it.
     */
    protected function confirmPassword(): void
    {
        $this->requestJson(200, 'POST', '/v1/auth/confirm-password', ['password' => $this->adminApiPassword]);
    }

    /**
     * @param array<string, list<string>> $privileges resource => privileges
     *
     * @return int id of the role (s_core_auth_roles), without admin rights
     */
    protected function createBackendRole(array $privileges): int
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth_roles', [
            'name' => 'n5_test_' . bin2hex(random_bytes(6)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $connection->lastInsertId();
        foreach ($privileges as $resource => $names) {
            foreach ($names as $name) {
                $ids = $connection->fetchAssociative(
                    'SELECT r.id AS resourceID, p.id AS privilegeID FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id WHERE r.name = ? AND p.name = ?',
                    [$resource, $name]
                );
                static::assertIsArray($ids, sprintf('Privilege %s:%s does not exist', $resource, $name));
                $connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => (int) $ids['resourceID'], 'privilegeID' => (int) $ids['privilegeID']]);
            }
        }

        return $roleId;
    }

    /**
     * @return int id of the user (s_core_auth)
     */
    protected function createBackendUser(string $username, string $password, int $roleId): int
    {
        $registry = $this->getContainer()->get('passwordencoder');
        $encoder = $registry->getEncoderByName($registry->getDefaultPasswordEncoderName());
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_auth', [
            'roleID' => $roleId,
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

        return (int) $connection->lastInsertId();
    }

    /**
     * Sends a request and expects the given status.
     *
     * @param array<string, mixed>|null $json   body
     * @param bool                      $csrf   false: without the CSRF token
     * @param array<string, string>     $server further headers, e.g. ['HTTP_AUTHORIZATION' => 'Bearer …']
     *
     * @return array<string, mixed> decoded answer, empty without a body (status 204)
     */
    protected function requestJson(int $status, string $method, string $path, ?array $json = null, bool $csrf = true, bool $signedIn = true, array $server = []): array
    {
        $response = $this->request($method, $path, $json, $csrf, $signedIn, $server);
        $content = (string) $response->getContent();
        static::assertSame($status, $response->getStatusCode(), sprintf('%s %s: %s', $method, $path, $content));
        if ($content === '') {
            return [];
        }
        $data = json_decode($content, true);
        static::assertIsArray($data, $content);

        return $data;
    }

    /**
     * Sends a request, for tests that need headers or files of the answer; otherwise requestJson().
     *
     * @param array<string, mixed>|null $json
     * @param array<string, string>     $server
     */
    protected function request(string $method, string $path, ?array $json = null, bool $csrf = true, bool $signedIn = true, array $server = []): Response
    {
        return $this->send($this->createRequest($method, $path, $json, $csrf, $signedIn, $server));
    }

    /**
     * Request with session and CSRF token, to be completed for send(), e.g. with uploaded files.
     *
     * @param array<string, mixed>|null $json
     * @param array<string, string>     $server
     */
    protected function createRequest(string $method, string $path, ?array $json = null, bool $csrf = true, bool $signedIn = true, array $server = []): Request
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
            if ($csrf && $signedIn && $this->adminApiCsrfToken !== null) {
                $server += ['HTTP_X_CSRF_TOKEN' => $this->adminApiCsrfToken];
            }
        }
        $body = $json !== null ? json_encode($json, \JSON_THROW_ON_ERROR) : null;

        return Request::create('/admin-api' . $path, $method, [], $signedIn ? $this->adminApiCookies : [], [], $server, $body);
    }

    /**
     * Handles the request and checks the answer against the OpenAPI description.
     */
    protected function send(Request $request): Response
    {
        $response = $this->getContainer()->get(AdminApiHandler::class)->handle($request);
        $path = substr($request->getPathInfo(), \strlen('/admin-api'));
        $violations = $this->openApiDescription()->checkResponse($request->getMethod(), $path, $response);
        static::assertSame([], $violations, sprintf(
            "%s %s answers %d, not as described in OpenAPI:\n%s\n%s",
            $request->getMethod(),
            $path,
            $response->getStatusCode(),
            implode("\n", $violations),
            mb_substr((string) $response->getContent(), 0, 2000)
        ));

        return $response;
    }

    /**
     * Tests of a plugin return OpenApiDescription::fromFile() with their own file.
     */
    protected function openApiDescription(): OpenApiDescription
    {
        return OpenApiDescription::fromFile();
    }

    /**
     * Every endpoint of the module answers 401 without a session and 403 to a role without any privilege. Reads the
     * route table tests/Unit/AdminApi/routes/<module>.php, so new endpoints are included. Endpoints for every signed-in
     * user ("authenticated") are only checked for 401: what their controller checks needs a test of its own.
     *
     * @param array<string, string> $values placeholder => value for the path, only needed if its requirement is unusual
     */
    protected function assertRoutesNeedPrivileges(string $module, array $values = []): void
    {
        $routes = array_filter(
            AdminApiModules::expectedRoutes($module),
            static fn (array $route): bool => $route[1] !== AdminRoute::ACL_PUBLIC
        );
        static::assertNotEmpty($routes, sprintf('No endpoint with sign-in in tests/Unit/AdminApi/routes/%s.php', $module));

        $this->signInWithPrivileges([]);
        foreach ($routes as $name => [$methodAndPath, $acl]) {
            [$method, $path] = explode(' ', $methodAndPath, 2);
            // The privilege is checked before the parameters and the body are read
            $path = $this->fillPlaceholders(explode(' ', $name, 2)[0], $path, $values);
            $this->requestJson(401, $method, $path, signedIn: false);
            if ($acl !== AdminRoute::ACL_AUTHENTICATED) {
                $this->requestJson(403, $method, $path);
            }
        }
    }

    /**
     * @param array<string, string> $values
     */
    private function fillPlaceholders(string $routeName, string $path, array $values): string
    {
        $route = $this->getContainer()->get(AdminApiHandler::class)->getRoutes()->get($routeName);
        static::assertNotNull($route, sprintf('Route %s does not exist', $routeName));

        return (string) preg_replace_callback('/\{(\w+)\}/', static function (array $match) use ($route, $routeName, $values): string {
            $requirement = $route->getRequirement($match[1]) ?? '[^/]+';
            // Number, word, hash or the first of several fixed words
            foreach ([$values[$match[1]] ?? '1', '1', 'a', str_repeat('0', 32), explode('|', $requirement)[0]] as $value) {
                if (preg_match('~^(?:' . str_replace('~', '\~', $requirement) . ')$~D', $value) === 1) {
                    return $value;
                }
            }
            static::fail(sprintf('Route %s: pass a value for {%s} that matches %s', $routeName, $match[1], $requirement));
        }, $path);
    }

    private function resetAdminApi(): void
    {
        $this->adminApiCookies = [];
        $this->adminApiCsrfToken = null;
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        $container->reset('acl');
        Shopware_Components_Auth::resetInstance();
    }
}
