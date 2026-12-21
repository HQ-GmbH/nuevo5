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
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requests to the Admin API as the administrator of the demo data or as a user with single privileges. Everything the
 * tests write is rolled back.
 */
trait AdminApiRequestTrait
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    #[Before]
    protected function prepareAdminApi(): void
    {
        $this->signOut();
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->handler = $this->getContainer()->get(AdminApiHandler::class);
    }

    #[After]
    protected function signOut(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        $container->reset('acl');
        Shopware_Components_Auth::resetInstance();
    }

    private function loginAsAdministrator(): void
    {
        $this->login('demo');
    }

    /**
     * Creates and signs in a user whose role has only the given privileges.
     *
     * @param list<array{0: string, 1: string}> $privileges
     */
    private function loginWith(array $privileges): void
    {
        $this->signOut();
        $name = 'n5_shared_records_' . bin2hex(random_bytes(4));
        $this->connection->insert('s_core_auth_roles', ['name' => $name, 'description' => 'Test', 'source' => 'test', 'enabled' => 1, 'admin' => 0]);
        $roleId = (int) $this->connection->lastInsertId();
        foreach ($privileges as [$resource, $privilege]) {
            $row = $this->connection->fetchAssociative(
                'SELECT r.id AS resourceID, p.id AS privilegeID FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id WHERE r.name = ? AND p.name = ?',
                [$resource, $privilege]
            );
            static::assertIsArray($row, $resource . ':' . $privilege . ' exists');
            $this->connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => (int) $row['resourceID'], 'privilegeID' => (int) $row['privilegeID']]);
        }
        $this->connection->insert('s_core_auth', [
            'roleID' => $roleId,
            'username' => $name,
            'password' => password_hash('demo', PASSWORD_BCRYPT, ['cost' => 4]),
            'encoder' => 'bcrypt',
            'localeID' => 1,
            'name' => 'Test',
            'email' => $name . '@example.com',
            'active' => 1,
            'lastlogin' => '2026-01-01 00:00:00',
            'failedlogins' => 0,
            'sessionID' => '',
            'extended_editor' => 0,
            'disabled_cache' => 0,
        ]);
        $this->getContainer()->reset('acl');
        $this->login($name);
    }

    private function login(string $username): void
    {
        $response = $this->send('POST', '/v1/auth/login', ['username' => $username, 'password' => 'demo'], signedIn: false);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    /**
     * @param array<string, mixed>|null   $json
     * @param array<string, mixed>        $form  fields of a form with files
     * @param array<string, UploadedFile> $files
     */
    private function send(string $method, string $path, ?array $json = null, array $form = [], array $files = [], bool $signedIn = true): Response
    {
        $cookies = [];
        $server = $files === [] ? ['CONTENT_TYPE' => 'application/json'] : ['CONTENT_TYPE' => 'multipart/form-data'];
        if ($signedIn) {
            $session = $this->getContainer()->get('backendsession');
            $cookies = [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
        }
        if ($method !== 'GET') {
            $server['HTTP_ORIGIN'] = 'http://localhost';
            if ($signedIn) {
                $me = $this->decoded($this->send('GET', '/v1/me'));
                $server['HTTP_X_CSRF_TOKEN'] = (string) $me['csrfToken'];
            }
        }

        return $this->handler->handle(Request::create(
            '/admin-api' . $path,
            $method,
            $form,
            $cookies,
            $files,
            $server,
            $json !== null ? json_encode($json, JSON_THROW_ON_ERROR) : null
        ));
    }

    /**
     * Sends a request, checks the status and returns the decoded answer.
     *
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed>
     */
    private function call(int $status, string $method, string $path, ?array $json = null): array
    {
        $response = $this->send($method, $path, $json);
        static::assertSame($status, $response->getStatusCode(), $method . ' ' . $path . ': ' . $response->getContent());

        return $this->decoded($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function decoded(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
