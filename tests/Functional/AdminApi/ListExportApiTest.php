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
use Nuevo5\AdminApi\ListExport\ListExportLog;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\AdminApi\ListExport\ListExportStore;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Export of the lists through the Admin API (docs/admin-api/list-exports.md).
 */
class ListExportApiTest extends TestCase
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

    public function testCustomersAreExportedLikeTheList(): void
    {
        $this->insertCustomer('Zeta', 'Berlin', true, null);
        $this->insertCustomer('=Alpha', 'Hamburg', false, null);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $body = [
            'list' => '/customers',
            'query' => 'q=' . $this->marker . '&sort=lastname',
            'columns' => [['name' => 'lastname', 'title' => 'Nachname'], ['name' => 'city', 'title' => 'Ort'], ['name' => 'guest', 'title' => 'Gast']],
        ];

        static::assertSame(403, $this->request('POST', '/v1/list-exports', $cookies, [], $body)->getStatusCode(), 'without CSRF token');
        $created = $this->request('POST', '/v1/list-exports', $cookies, $writing, $body);
        static::assertSame(201, $created->getStatusCode(), (string) $created->getContent());
        $export = $this->decode($created);
        static::assertSame(['done', 2, 2, true, true], [$export['status'], $export['total'], $export['done'], $export['fileReady'], $export['personalData']]);

        $path = '/v1/list-exports/' . $export['id'];
        $file = $this->request('GET', $path . '/download', $cookies);
        static::assertInstanceOf(BinaryFileResponse::class, $file);
        static::assertStringContainsString('kunden-' . date('Y-m-d') . '.csv', (string) $file->headers->get('Content-Disposition'));
        static::assertSame("\u{FEFF}Nachname;Ort;Gast\r\n'=Alpha;Hamburg;nein\r\nZeta;Berlin;ja\r\n", (string) file_get_contents($file->getFile()->getPathname()));

        $log = $this->connection->fetchFirstColumn('SELECT text FROM s_core_log WHERE `key` = ? AND text LIKE ? ORDER BY id', [ListExportLog::KEY, '%export ' . $export['id'] . ' (%']);
        static::assertCount(2, $log, 'created and downloaded');
        static::assertStringContainsString('filters: q', (string) $log[0]);
        static::assertStringNotContainsString($this->marker, implode(' ', array_map('strval', $log)), 'no values of the filters');

        static::assertContains($export['id'], array_column($this->decode($this->request('GET', '/v1/list-exports?list=/customers', $cookies))['items'], 'id'));
        static::assertSame(401, $this->request('GET', $path)->getStatusCode());
        static::assertSame(204, $this->request('DELETE', $path, $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('GET', $path . '/download', $cookies)->getStatusCode());
        static::assertFileDoesNotExist($file->getFile()->getPathname());
    }

    public function testForeignExportsAreUnknownAndErrorsOfTheListAreReported(): void
    {
        $this->insertCustomer('Eins', 'Bonn', false, null);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $export = $this->decode($this->request('POST', '/v1/list-exports', $cookies, $writing, ['list' => '/customers', 'query' => 'q=' . $this->marker]));
        $this->connection->update(ListExportStore::TABLE, ['user_id' => 999999], ['id' => (int) $export['id']]);
        foreach ([['GET', ''], ['GET', '/download'], ['DELETE', '']] as [$method, $suffix]) {
            static::assertSame(404, $this->request($method, '/v1/list-exports/' . $export['id'] . $suffix, $cookies, $writing)->getStatusCode());
        }
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);

        $status = fn (array $body): int => $this->request('POST', '/v1/list-exports', $cookies, $writing, $body)->getStatusCode();
        static::assertSame(400, $status(['list' => '/customers', 'query' => 'filter[password]=x']));
        static::assertSame(400, $status(['list' => '/customers', 'query' => 'limit=5']));
        static::assertSame(422, $status(['list' => '/customers', 'columns' => [['name' => 'hashPassword']]]));
        static::assertSame(422, $status(['list' => '/auth/login']));
        static::assertSame(409, $status(['list' => '/customers', 'query' => 'q=' . $this->marker . 'nobody']));
    }

    /**
     * Every list of the core that has rows in the demo data can be exported, also by the worker without a session.
     */
    public function testAllListsThroughTheWorker(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $article = (int) $this->connection->fetchOne('SELECT id FROM s_articles ORDER BY id LIMIT 1');
        $runs = $this->getContainer()->get(ListExportRuns::class);
        $exported = 0;
        foreach (['/media', '/customers', '/orders', '/orders/cancelled', '/customer-streams', '/plugins', '/legal/gpsr/articles', '/articles', '/articles/' . $article . '/variants'] as $list) {
            $response = $this->request('POST', '/v1/list-exports', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['list' => $list, 'format' => 'xlsx']);
            if ($response->getStatusCode() === 409) {
                static::assertSame('no_rows', $this->decode($response)['code'], $list);
                continue;
            }
            static::assertSame(201, $response->getStatusCode(), $list . ': ' . $response->getContent());
            $id = (int) $this->decode($response)['id'];
            // Once more from the beginning, now with the rights of the record only
            $this->connection->update(ListExportStore::TABLE, ['status' => 'open', 'done' => 0, 'file_size' => 0, 'next_cursor' => null, 'background' => 1], ['id' => $id]);
            $steps = 0;
            while ($runs->runStatus($id) === 'open' && ++$steps < 1000) {
                $runs->workStep($id, 'open');
            }
            static::assertSame('done', $runs->runStatus($id), $list);
            $runs->delete($id);
            ++$exported;
        }
        static::assertGreaterThan(2, $exported);
    }

    /**
     * Variants with the same net price, stored with all digits: every one exactly once over several pages, in both
     * directions.
     */
    public function testRowsWithTheSamePriceAreNeitherSkippedNorRepeated(): void
    {
        $article = (int) $this->connection->fetchOne('SELECT articleID FROM s_articles_details GROUP BY articleID HAVING COUNT(*) BETWEEN 3 AND 50 ORDER BY articleID LIMIT 1');
        static::assertGreaterThan(0, $article);
        $this->connection->executeStatement('UPDATE s_articles_prices SET price = 100 / 1.19e0 WHERE articleID = ?', [$article]);
        $expected = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles_details WHERE articleID = ? ORDER BY id', [$article]));
        $this->login();
        $cookies = $this->sessionCookie();
        foreach (['price', '-price'] as $sort) {
            $ids = [];
            $after = null;
            do {
                $page = $this->decode($this->request('GET', '/v1/articles/' . $article . '/variants?limit=1&sort=' . $sort . ($after !== null ? '&after=' . $after : ''), $cookies));
                $ids = array_merge($ids, array_column($page['data'], 'id'));
                $after = $page['meta']['next'];
            } while ($after !== null && \count($ids) <= \count($expected));
            static::assertSame($sort === 'price' ? $expected : array_reverse($expected), $ids, $sort);
        }
    }

    /**
     * The fields the pages of the orders name for the export (admin-app/src/features/orders) exist in the lists.
     */
    public function testColumnsOfTheOrderPages(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $order = (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber IS NOT NULL AND status <> -1 ORDER BY id LIMIT 1');
        static::assertGreaterThan(0, $order);
        $names = ['customer.company', 'customer.firstname', 'customer.lastname', 'invoiceAmount', 'currency', 'orderStatus', 'paymentStatus'];
        $response = $this->request('POST', '/v1/list-exports', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], [
            'list' => '/orders',
            'columns' => array_map(static fn (string $name): array => ['name' => $name], $names),
        ]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $id = (int) $this->decode($response)['id'];
        $runs = $this->getContainer()->get(ListExportRuns::class);
        $lines = explode("\r\n", (string) file_get_contents($runs->file($runs->row($id))['path']));
        $runs->delete($id);
        $cells = str_getcsv($lines[1], ';', '"', '');
        static::assertCount(\count($names), $cells);
        static::assertDoesNotMatchRegularExpression('/^\d*$/', (string) $cells[5], 'the name of the status, not its id');
        static::assertDoesNotMatchRegularExpression('/^\d*$/', (string) $cells[6], 'the name of the status, not its id');
    }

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
