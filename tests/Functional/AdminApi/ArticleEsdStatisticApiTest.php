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
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads (ESD) with serial numbers and the sales statistic of the article page (C3c11) through the Admin API
 * (docs/admin-api/articles.md).
 */
class ArticleEsdStatisticApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    /**
     * Files written into the ESD folder, removed after the test.
     *
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5e' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        $filesystem = $container->get('shopware.filesystem.private');
        static::assertInstanceOf(FilesystemOperator::class, $filesystem);
        foreach ($this->files as $path) {
            if ($filesystem->fileExists($path)) {
                $filesystem->delete($path);
            }
        }
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testEsdWithSerialNumbers(): void
    {
        $id = $this->createArticle('Software');
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $esd = $this->decode($this->request('GET', '/v1/articles/' . $id . '/esd', $cookies));
        static::assertSame([], $esd['esds']);
        static::assertSame([$variantId], array_column($esd['candidates'], 'id'));
        static::assertTrue($esd['canSave']);

        $response = $this->request('POST', '/v1/articles/' . $id . '/esd', $cookies, $writing, ['variantId' => $variantId]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        $esdId = (int) $created['esdId'];
        static::assertSame([], $created['candidates']);
        static::assertSame(409, $this->request('POST', '/v1/articles/' . $id . '/esd', $cookies, $writing, ['variantId' => $variantId])->getStatusCode());
        $other = (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE articleID <> ? ORDER BY id LIMIT 1', [$id]);
        static::assertSame(422, $this->request('POST', '/v1/articles/' . $id . '/esd', $cookies, $writing, ['variantId' => $other])->getStatusCode(), 'a variant of another article');

        // Upload into the ESD folder with the refused extensions of the core
        $file = sys_get_temp_dir() . '/' . $this->marker . '.zip';
        file_put_contents($file, 'PK');
        $name = $this->marker . '.zip';
        $folder = trim((string) $this->getContainer()->get('config')->get('esdKey'), '/');
        $this->files[] = $folder . '/' . $name;
        $this->files[] = $folder . '/' . $this->marker . '-1.zip';
        $response = $this->upload($file, $name, 'fail', $cookies, $csrf);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['name' => $name, 'renamed' => false], $this->decode($response));
        file_put_contents($file, 'PK');
        static::assertSame(409, $this->upload($file, $name, 'fail', $cookies, $csrf)->getStatusCode());
        file_put_contents($file, 'PK');
        static::assertSame(['name' => $this->marker . '-1.zip', 'renamed' => true], $this->decode($this->upload($file, $name, 'rename', $cookies, $csrf)));
        $php = sys_get_temp_dir() . '/' . $this->marker . '.php';
        file_put_contents($php, '<?php echo 1;');
        $response = $this->upload($php, 'shell.php', 'fail', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'file', 'code' => 'extension']], $this->decode($response)['errors']);
        static::assertContains($name, array_column($this->decode($this->request('GET', '/v1/articles/esd-files', $cookies))['files'], 'name'));
        $download = $this->request('GET', '/v1/articles/esd-files/download?name=' . rawurlencode($name), $cookies);
        static::assertSame(200, $download->getStatusCode());
        static::assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        static::assertSame(400, $this->request('GET', '/v1/articles/esd-files/download?name=' . rawurlencode('../config.php'), $cookies)->getStatusCode());

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/esd/' . $esdId, $cookies, $writing, ['file' => 'gibt-es-nicht.zip']);
        static::assertSame(422, $invalid->getStatusCode());
        $response = $this->request('PUT', '/v1/articles/' . $id . '/esd/' . $esdId, $cookies, $writing, ['file' => $name, 'hasSerials' => true]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response)['esds'][0];
        static::assertSame($name, $saved['file']);
        static::assertTrue($saved['fileExists']);
        static::assertTrue($saved['lowSerials'], 'no serial numbers yet');
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$variantId]), 'stock = free serial numbers');

        // Serial numbers: trimmed, duplicates and existing ones skipped
        $this->connection->insert('s_articles_esd_serials', ['serialnumber' => $this->marker . '-OLD', 'esdID' => 0]);
        $response = $this->request('POST', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials', $cookies, $writing, [
            'serials' => [' ' . $this->marker . '-A ', $this->marker . '-B', $this->marker . '-b', '', $this->marker . '-C', $this->marker . '-OLD'],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $added = $this->decode($response);
        static::assertSame(3, $added['added']);
        static::assertSame(1, $added['skipped']);
        static::assertSame(['total' => 3, 'used' => 0, 'free' => 3], $added['counts']);
        static::assertSame(3, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$variantId]));

        // One serial number assigned to an order
        $serialA = (int) $this->connection->fetchOne('SELECT id FROM s_articles_esd_serials WHERE serialnumber = ?', [$this->marker . '-A']);
        $orderId = $this->insertOrder('-1', '2026-03-10 12:00:00', 0, 0, 1.0);
        $detailId = $this->insertPosition($orderId, $id, $variantId, 10.0, 1, 19.0);
        $this->connection->insert('s_order_esd', ['serialID' => $serialA, 'esdID' => $esdId, 'userID' => 1, 'orderID' => $orderId, 'orderdetailsID' => $detailId, 'datum' => '2026-03-10 12:00:00']);

        $serials = $this->decode($this->request('GET', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials?state=used', $cookies));
        static::assertSame(1, $serials['total']);
        static::assertSame($this->marker . '-A', $serials['items'][0]['serialNumber']);
        static::assertSame(['id' => $orderId, 'number' => $this->marker . '-1'], $serials['items'][0]['order']);
        static::assertSame(['total' => 3, 'used' => 1, 'free' => 2], $serials['counts']);
        $free = $this->decode($this->request('GET', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials?state=free&q=' . rawurlencode($this->marker . '-C'), $cookies));
        static::assertSame([$this->marker . '-C'], array_column($free['items'], 'serialNumber'));

        $response = $this->request('POST', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials/delete', $cookies, $writing, ['ids' => [$serialA]]);
        static::assertSame(422, $response->getStatusCode(), 'assigned serial numbers stay');
        static::assertSame([['field' => 'ids.0', 'code' => 'used']], $this->decode($response)['errors']);
        $response = $this->request('POST', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials/delete', $cookies, $writing, ['ids' => [(int) $free['items'][0]['id']]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['total' => 2, 'used' => 1, 'free' => 1], $this->decode($response)['counts']);
        $response = $this->request('POST', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials/delete', $cookies, $writing, ['unused' => true]);
        static::assertSame(1, $this->decode($response)['removed']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$variantId]));

        // Removing a download customers bought needs force
        $response = $this->request('DELETE', '/v1/articles/' . $id . '/esd/' . $esdId, $cookies, $writing);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('has_orders', $this->decode($response)['code']);
        $response = $this->request('DELETE', '/v1/articles/' . $id . '/esd/' . $esdId . '?force=1', $cookies, $writing);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([], $this->decode($response)['esds']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_esd_serials WHERE id = ?', [$serialA]), 'the assigned serial number stays with its order');
    }

    public function testStatisticPerMonthGrossAndNet(): void
    {
        $id = $this->createArticle('Statistik');
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        // Gross order: 2 x 11.90 gross
        $this->insertPosition($this->insertOrder('-g', '2026-01-15 10:00:00', 0, 0, 1.0), $id, $variantId, 11.9, 2, 19.0);
        // Net order: 1 x 10.00 net
        $this->insertPosition($this->insertOrder('-n', '2026-01-20 10:00:00', 1, 0, 1.0), $id, $variantId, 10.0, 1, 19.0);
        // Cancelled orders and other months are left out or counted elsewhere
        $this->insertPosition($this->insertOrder('-x', '2026-01-21 10:00:00', 0, 0, 1.0, 4), $id, $variantId, 100.0, 1, 19.0);
        $this->insertPosition($this->insertOrder('-m', '2026-03-01 00:00:00', 0, 1, 1.0), $id, $variantId, 5.0, 3, 19.0);

        $this->login();
        $cookies = $this->sessionCookie();
        // The storefront needs the symbol as HTML, the page shows it as text
        $this->getContainer()->get('dbal_connection')->update('s_core_currencies', ['templatechar' => '&euro;'], ['standard' => 1]);
        $statistic = $this->decode($this->request('GET', '/v1/articles/' . $id . '/statistic?from=2026-01-01&to=2026-03-31', $cookies));
        static::assertSame('€', $statistic['currency']['symbol']);
        static::assertSame(['2026-01', '2026-02', '2026-03'], array_column($statistic['months'], 'month'));
        static::assertSame(['month' => '2026-01', 'gross' => 35.7, 'net' => 30.0, 'quantity' => 3, 'orders' => 2], $statistic['months'][0]);
        static::assertSame(0, $statistic['months'][1]['quantity'], 'months without sales are listed');
        static::assertSame(['month' => '2026-03', 'gross' => 15.0, 'net' => 15.0, 'quantity' => 3, 'orders' => 1], $statistic['months'][2], 'tax-free order');
        static::assertSame(6, $statistic['total']['quantity']);

        static::assertSame(400, $this->request('GET', '/v1/articles/' . $id . '/statistic?from=2010-01-01&to=2026-03-31', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/articles/' . $id . '/statistic?from=2026-13-01', $cookies)->getStatusCode());
    }

    public function testSerialNumbersNeedArticleRead(): void
    {
        [$id, $esdId] = $this->esdWithSerial();
        $this->createUser('n5_article_esd_none', $this->roleWith(['customer' => ['read']]));
        $this->getContainer()->reset('acl');

        $this->login('n5_article_esd_none', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $response = $this->request('GET', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials', $cookies);
        static::assertSame(403, $response->getStatusCode(), 'serial numbers only with article/read');
        static::assertStringNotContainsString($this->marker . '-S', (string) $response->getContent());
        static::assertSame(403, $this->request('GET', '/v1/articles/' . $id . '/statistic', $cookies)->getStatusCode());
    }

    public function testPrivilegesOfTheExtJsModule(): void
    {
        [$id, $esdId] = $this->esdWithSerial();
        $this->createUser('n5_article_esd_reader', $this->roleWith(['article' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_article_esd_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/' . $id . '/esd', $cookies))['canSave']);
        $serials = $this->decode($this->request('GET', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials', $cookies));
        static::assertSame([$this->marker . '-S'], array_column($serials['items'], 'serialNumber'));
        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/statistic', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/' . $id . '/esd/' . $esdId . '/serials', $cookies, $writing, ['serials' => ['x']])->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/esd/' . $esdId, $cookies, $writing, ['hasSerials' => false])->getStatusCode());
        static::assertSame(403, $this->request('DELETE', '/v1/articles/' . $id . '/esd/' . $esdId, $cookies, $writing)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/esd-files', $cookies, $writing, [])->getStatusCode());
    }

    /**
     * An article with an ESD and one serial number, written directly for the privilege tests.
     *
     * @return array{0: int, 1: int}
     */
    private function esdWithSerial(): array
    {
        $id = $this->createArticle('Rechte');
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        $this->connection->insert('s_articles_esd', ['articleID' => $id, 'articledetailsID' => $variantId, 'file' => '', 'serials' => 1, 'datum' => '2026-01-01 00:00:00']);
        $esdId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_esd_serials', ['serialnumber' => $this->marker . '-S', 'esdID' => $esdId]);

        return [$id, $esdId];
    }

    /**
     * @param array<string, string> $cookies
     */
    private function upload(string $path, string $clientName, string $mode, array $cookies, string $csrf): Response
    {
        $request = Request::create(
            '/admin-api/v1/articles/esd-files',
            'POST',
            ['mode' => $mode],
            $cookies,
            ['file' => new UploadedFile($path, $clientName, null, null, true)],
            ['HTTP_X_CSRF_TOKEN' => $csrf, 'HTTP_ORIGIN' => 'http://localhost', 'CONTENT_TYPE' => 'multipart/form-data; boundary=x']
        );

        return $this->handler->handle($request);
    }

    /**
     * A copy of the first order of the test shop, marked with the number.
     */
    private function insertOrder(string $suffix, string $time, int $net, int $taxFree, float $currencyFactor, int $status = 0): int
    {
        $order = $this->connection->fetchAssociative('SELECT * FROM s_order ORDER BY id LIMIT 1');
        static::assertIsArray($order);
        unset($order['id']);

        return $this->insertRow('s_order', array_merge($order, [
            'ordernumber' => $this->marker . $suffix,
            'ordertime' => $time,
            'status' => $status,
            'net' => $net,
            'taxfree' => $taxFree,
            'currencyFactor' => $currencyFactor,
        ]));
    }

    private function insertPosition(int $orderId, int $articleId, int $variantId, float $price, int $quantity, float $taxRate): int
    {
        $position = $this->connection->fetchAssociative('SELECT * FROM s_order_details ORDER BY id LIMIT 1');
        static::assertIsArray($position);
        unset($position['id']);

        return $this->insertRow('s_order_details', array_merge($position, [
            'orderID' => $orderId,
            'ordernumber' => (string) $this->connection->fetchOne('SELECT ordernumber FROM s_order WHERE id = ?', [$orderId]),
            'articleID' => $articleId,
            'articleDetailID' => $variantId,
            'price' => $price,
            'quantity' => $quantity,
            'tax_rate' => $taxRate,
            'modus' => 0,
        ]));
    }

    /**
     * @param array<string, mixed> $row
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

    private function createArticle(string $name): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource->create([
            'name' => $name . ' ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'mainDetail' => [
                'number' => $this->marker . '-' . $name,
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
            ],
        ])->getId();
    }

    /**
     * A role with exactly the given privileges, e.g. ["article" => ["read"]].
     *
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_article_esd_role_' . bin2hex(random_bytes(4)),
            'description' => 'test',
            'source' => 'custom',
            'enabled' => 1,
            'admin' => 0,
        ]);
        $roleId = (int) $this->connection->lastInsertId();
        foreach ($privileges as $resource => $names) {
            $resourceId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_resources WHERE name = ?', [$resource]);
            static::assertGreaterThan(0, $resourceId, $resource);
            foreach ($names as $privilege) {
                $privilegeId = (int) $this->connection->fetchOne('SELECT id FROM s_core_acl_privileges WHERE resourceID = ? AND name = ?', [$resourceId, $privilege]);
                static::assertGreaterThan(0, $privilegeId, $resource . '/' . $privilege);
                $this->connection->insert('s_core_acl_roles', ['roleID' => $roleId, 'resourceID' => $resourceId, 'privilegeID' => $privilegeId]);
            }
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

    private function login(string $username = 'demo', string $password = 'demo'): string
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
