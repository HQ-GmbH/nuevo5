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
 * Overview of articles with missing manufacturer details through the Admin API (roadmap R4).
 */
class GpsrApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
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

    public function testRequiresSignIn(): void
    {
        static::assertSame(401, $this->request('GET', '/v1/legal/gpsr/status')->getStatusCode());
    }

    public function testStatusAndListReportAnArticleWithoutManufacturerDetails(): void
    {
        $this->connection->executeStatement('UPDATE s_articles SET active = 0');
        $this->connection->insert('s_articles_supplier', ['name' => 'Leer GmbH', 'img' => '', 'link' => '', 'changed' => '2026-12-18 00:00:00']);
        $supplier = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_supplier_attributes', ['supplierID' => $supplier]);
        $this->connection->insert('s_articles', [
            'supplierID' => $supplier,
            'name' => 'Ohne Angaben',
            'active' => 1,
            'changetime' => '2026-12-18 00:00:00',
            'pricegroupActive' => 0,
            'laststock' => 0,
            'crossbundlelook' => 0,
            'notification' => 0,
            'template' => '',
            'mode' => 0,
        ]);

        $this->login();
        $cookies = $this->sessionCookie();

        $status = $this->decode($this->request('GET', '/v1/legal/gpsr/status', $cookies));
        static::assertFalse($status['active']);
        static::assertSame(1, $status['articles']);
        static::assertSame(1, $status['manufacturers']);

        $list = $this->decode($this->request('GET', '/v1/legal/gpsr/articles', $cookies));
        static::assertSame(1, $list['meta']['total']);
        static::assertSame('Ohne Angaben', $list['data'][0]['name']);
        static::assertSame(['address', 'email'], $list['data'][0]['missing']);

        $schema = $this->decode($this->request('GET', '/v1/legal/gpsr/articles/schema', $cookies));
        static::assertContains('noAddress', array_column($schema['columns'], 'name'));
    }

    private function login(): void
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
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
