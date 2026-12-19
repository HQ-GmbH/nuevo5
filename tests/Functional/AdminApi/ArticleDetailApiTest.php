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
use Nuevo5\Components\PriceHistory\PriceHistoryRecorder;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Article detail and prices (steps C3c2, C3c3) through the Admin API (docs/admin-api/README.md, "Artikel").
 */
class ArticleDetailApiTest extends TestCase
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
        $this->marker = 'n5d' . bin2hex(random_bytes(4));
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

    public function testReadAndSaveMasterData(): void
    {
        $id = $this->createArticle('Stamm');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('GET', '/v1/articles/' . $id, $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $article = $this->decode($response);
        static::assertSame('Stamm ' . $this->marker, $article['name']);
        static::assertSame($this->marker . ' Hersteller', $article['supplierName']);
        static::assertSame(1, $article['taxId']);
        static::assertSame($this->marker . '-Stamm', $article['mainVariant']['number']);
        static::assertSame(5, $article['mainVariant']['inStock']);
        static::assertFalse($article['configurator']);
        static::assertTrue($article['canSave']);
        static::assertIsString($article['changed']);
        static::assertCount(1, $article['prices']);
        static::assertSame('EK', $article['prices'][0]['customerGroupKey']);
        static::assertEqualsWithDelta(119.0, $article['prices'][0]['price'], 0.000001, 'EK enters gross prices');
        static::assertNull($article['prices'][0]['to'], '"beliebig"');

        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => $article['changed'],
            'name' => 'Neu ' . $this->marker,
            'descriptionLong' => '<p>Beschreibung <strong>fett</strong></p>',
            'keywords' => 'eins, zwei',
            'highlight' => true,
            'active' => false,
            'supplierName' => $this->marker . ' Neuer Hersteller',
            'mainVariant' => [
                'number' => $this->marker . '-Neu',
                'inStock' => 12,
                'lastStock' => true,
                'weight' => 1.25,
                'length' => 30,
                'ean' => '4006381333931',
                'minPurchase' => 2,
                'maxPurchase' => 10,
            ],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame('Neu ' . $this->marker, $saved['name']);
        static::assertSame('<p>Beschreibung <strong>fett</strong></p>', $saved['descriptionLong'], 'HTML is stored as sent, as the Ext JS backend does');
        static::assertSame($this->marker . ' Neuer Hersteller', $saved['supplierName']);
        static::assertTrue($saved['highlight']);
        static::assertFalse($saved['active']);
        static::assertSame($this->marker . '-Neu', $saved['mainVariant']['number']);
        static::assertSame(12, $saved['mainVariant']['inStock']);
        static::assertTrue($saved['mainVariant']['lastStock']);
        static::assertEqualsWithDelta(30.0, $saved['mainVariant']['length'], 0.001);
        static::assertSame(2, $saved['mainVariant']['minPurchase']);
        static::assertSame(
            ['active' => 0, 'laststock' => 1],
            array_map('intval', (array) $this->connection->fetchAssociative('SELECT active, laststock FROM s_articles_details WHERE articleID = ?', [$id])),
            'the main variant follows "active" of the article, the article "lastStock" of the main variant'
        );
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT laststock FROM s_articles WHERE id = ?', [$id]));
        static::assertNotNull($saved['changed']);

        // Changes of the main variant only also set the time of the change
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2020-01-01 00:00:00' WHERE id = ?", [$id]);
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['changed' => '2020-01-01 00:00:00', 'mainVariant' => ['inStock' => 3]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertNotSame('2020-01-01 00:00:00', $this->decode($response)['changed']);

        $invalid = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => null,
            'force' => true,
            'name' => '',
            'taxId' => 999999,
            'mainVariant' => ['minPurchase' => 0, 'releaseDate' => 'morgen', 'unknown' => 1],
            'unknown' => 1,
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'name', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'taxId', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'mainVariant.minPurchase', 'code' => 'min'], $errors);
        static::assertContains(['field' => 'mainVariant.releaseDate', 'code' => 'type'], $errors);
        static::assertContains(['field' => 'mainVariant.unknown', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'unknown', 'code' => 'unknown'], $errors);

        static::assertSame(404, $this->request('GET', '/v1/articles/999999999', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id, $cookies, [], ['changed' => null])->getStatusCode(), 'without CSRF token');
    }

    public function testConflictWithAChangeInTheMeantime(): void
    {
        $id = $this->createArticle('Konflikt');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2026-12-01 10:00:00' WHERE id = ?", [$id]);

        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['changed' => '2026-11-30 09:00:00', 'name' => 'Später']);
        static::assertSame(409, $response->getStatusCode());
        $problem = $this->decode($response);
        static::assertSame('changed', $problem['code']);
        static::assertSame('2026-12-01 10:00:00', $problem['changed']);
        static::assertSame('Konflikt ' . $this->marker, $this->connection->fetchOne('SELECT name FROM s_articles WHERE id = ?', [$id]));

        $forced = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['changed' => '2026-11-30 09:00:00', 'force' => true, 'name' => 'Später']);
        static::assertSame(200, $forced->getStatusCode(), (string) $forced->getContent());
        static::assertSame(400, $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['name' => 'ohne changed'])->getStatusCode());
    }

    public function testArticleNumberAsTheCore(): void
    {
        $id = $this->createArticle('Nummer');
        $this->createArticle('Andere');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);

        $check = fn (string $query): array => $this->decode($this->request('GET', '/v1/articles/number-check?' . $query, $cookies));
        static::assertSame(['valid' => false, 'code' => 'taken'], $check('number=' . $this->marker . '-Andere'));
        static::assertSame(['valid' => true, 'code' => null], $check('number=' . $this->marker . '-Nummer&variantId=' . $variantId), 'own number');
        static::assertSame(['valid' => false, 'code' => 'taken'], $check('number=' . $this->marker . '-Nummer'));
        static::assertSame(['valid' => false, 'code' => 'format'], $check('number=' . urlencode('mit Leerzeichen')));
        static::assertSame(['valid' => false, 'code' => 'required'], $check('number='));
        static::assertSame(['valid' => true, 'code' => null], $check('number=' . $this->marker . '-frei.1_A'));
        static::assertSame(400, $this->request('GET', '/v1/articles/number-check?number=x&variantId=abc', $cookies)->getStatusCode());

        $changed = $this->decode($this->request('GET', '/v1/articles/' . $id, $cookies))['changed'];
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $changed, 'mainVariant' => ['number' => $this->marker . '-Andere']]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'mainVariant.number', 'code' => 'taken']], $this->decode($response)['errors']);
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $changed, 'mainVariant' => ['number' => 'ä ö']]);
        static::assertSame([['field' => 'mainVariant.number', 'code' => 'format']], $this->decode($response)['errors']);
    }

    public function testGraduatedPricesPerCustomerGroup(): void
    {
        $id = $this->createArticle('Preise');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        $priceRows = fn (): array => $this->connection->fetchAllAssociative(
            'SELECT id, pricegroup, `from`, `to`, ROUND(price, 4) AS price, ROUND(pseudoprice, 4) AS pseudoprice FROM s_articles_prices WHERE articledetailsID = ? ORDER BY pricegroup, `from`',
            [$variantId]
        );
        $before = $priceRows();
        static::assertCount(1, $before);

        $changed = $this->decode($this->request('GET', '/v1/articles/' . $id, $cookies))['changed'];
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => $changed,
            'prices' => [
                ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 119, 'pseudoPrice' => 142.8],
                ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 107.1],
                ['customerGroupKey' => 'H', 'from' => 1, 'price' => 80],
            ],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        $rows = $priceRows();
        static::assertSame(
            [['EK', 1, '9', '100.0000', '120.0000'], ['EK', 10, 'beliebig', '90.0000', '0.0000'], ['H', 1, 'beliebig', '80.0000', '0.0000']],
            array_map(static fn (array $row): array => [$row['pricegroup'], (int) $row['from'], (string) $row['to'], number_format((float) $row['price'], 4, '.', ''), number_format((float) $row['pseudoprice'], 4, '.', '')], $rows),
            'gross prices of EK stored net, "to" from the next step'
        );
        static::assertSame((int) $before[0]['id'], (int) $rows[0]['id'], 'the stored row of quantity 1 is kept');
        static::assertSame([9, null, null], array_column($saved['prices'], 'to'));
        static::assertSame([], $saved['priceWarnings']);
        static::assertEqualsWithDelta(142.8, $saved['prices'][0]['pseudoPrice'], 0.000001);

        // Saving the same prices again changes nothing in the price history (R7)
        $history = fn (): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . PriceHistoryRecorder::TABLE . ' WHERE article_detail_id = ?', [$variantId]);
        $count = $history();
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['changed' => $saved['changed'], 'prices' => $saved['prices']]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame($count, $history());
        static::assertSame(array_column($rows, 'id'), array_column($priceRows(), 'id'));

        // A higher step that is not cheaper is saved with a warning (decided 19.12.2026)
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => $this->decode($response)['changed'],
            'prices' => [
                ['customerGroupKey' => 'EK', 'from' => 1, 'price' => 119],
                ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 119],
            ],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([['customerGroupKey' => 'EK', 'from' => 10, 'previousFrom' => 1, 'code' => 'not_lower']], $this->decode($response)['priceWarnings']);

        // Removing a step and a customer group
        $response = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => $this->decode($response)['changed'],
            'prices' => [['customerGroupKey' => 'EK', 'from' => 1, 'price' => 119]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $rows = $priceRows();
        static::assertCount(1, $rows);
        static::assertSame('beliebig', $rows[0]['to']);
        static::assertEqualsWithDelta(0.0, (float) $rows[0]['pseudoprice'], 0.0001, 'removed crossed-out price');

        $invalid = $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, [
            'changed' => null,
            'force' => true,
            'prices' => [
                ['customerGroupKey' => 'H', 'from' => 2, 'price' => 10],
                ['customerGroupKey' => 'H', 'from' => 2, 'price' => 0],
                ['customerGroupKey' => 'XX', 'from' => 1, 'price' => 1],
            ],
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'prices.0.from', 'code' => 'first'], $errors);
        static::assertContains(['field' => 'prices.1.from', 'code' => 'order'], $errors);
        static::assertContains(['field' => 'prices.1.price', 'code' => 'min'], $errors);
        static::assertContains(['field' => 'prices.2.customerGroupKey', 'code' => 'option'], $errors);
        static::assertContains(['field' => 'prices.EK', 'code' => 'required'], $errors, 'the customer group of the shop needs prices');
        static::assertCount(1, $priceRows(), 'nothing saved');

        $history = $this->decode($this->request('GET', '/v1/articles/' . $id . '/price-history', $cookies));
        static::assertSame(30, $history['periodDays']);
        static::assertContains('EK', array_column($history['groups'], 'customerGroupKey'));
    }

    public function testCreateAndDuplicate(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $options = $this->decode($this->request('GET', '/v1/articles/form-options', $cookies));
        $groups = array_column($options['customerGroups'], null, 'key');
        static::assertTrue($groups['EK']['taxInput']);
        static::assertTrue($groups['EK']['requiresPrices']);
        static::assertContains(1, array_column($options['taxes'], 'id'));
        static::assertIsInt($options['classicModuleId']);

        $missing = $this->request('POST', '/v1/articles', $cookies, $writing, ['name' => 'Ohne Nummer']);
        static::assertSame(422, $missing->getStatusCode());
        $errors = $this->decode($missing)['errors'];
        static::assertContains(['field' => 'taxId', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'mainVariant.number', 'code' => 'required'], $errors);
        static::assertContains(['field' => 'prices', 'code' => 'required'], $errors);

        $response = $this->request('POST', '/v1/articles', $cookies, $writing, [
            'name' => 'Angelegt ' . $this->marker,
            'taxId' => 1,
            'supplierName' => $this->marker . ' Hersteller',
            'active' => true,
            'mainVariant' => ['number' => $this->marker . '-NEU', 'inStock' => 7],
            'prices' => [['customerGroupKey' => 'EK', 'from' => 1, 'price' => 23.8]],
        ]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $created = $this->decode($response);
        static::assertSame($this->marker . '-NEU', $created['mainVariant']['number']);
        static::assertSame(date('Y-m-d'), $created['added']);
        static::assertEqualsWithDelta(20.0, (float) $this->connection->fetchOne('SELECT price FROM s_articles_prices WHERE articleID = ?', [$created['id']]), 0.0001);

        $response = $this->request('POST', '/v1/articles/' . $created['id'] . '/duplicate', $cookies, $writing, ['number' => $this->marker . '-KOPIE']);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $copy = $this->decode($response);
        static::assertNotSame($created['id'], $copy['id']);
        static::assertSame('Angelegt ' . $this->marker . '-Copy', $copy['name']);
        static::assertSame($this->marker . '-KOPIE', $copy['mainVariant']['number']);
        static::assertSame(7, $copy['mainVariant']['inStock']);
        static::assertEqualsWithDelta(23.8, $copy['prices'][0]['price'], 0.000001);

        $taken = $this->request('POST', '/v1/articles/' . $created['id'] . '/duplicate', $cookies, $writing, ['number' => $this->marker . '-KOPIE']);
        static::assertSame(422, $taken->getStatusCode());
        static::assertSame([['field' => 'number', 'code' => 'taken']], $this->decode($taken)['errors']);
        static::assertSame(404, $this->request('POST', '/v1/articles/999999999/duplicate', $cookies, $writing, [])->getStatusCode());
    }

    public function testPrivilegesOfTheExtJsModule(): void
    {
        $id = $this->createArticle('Rechte');
        $this->createUser('n5_article_reader', $this->roleWith(['article' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_article_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $article = $this->decode($this->request('GET', '/v1/articles/' . $id, $cookies));
        static::assertFalse($article['canSave']);
        static::assertSame(200, $this->request('GET', '/v1/articles/form-options', $cookies)->getStatusCode());
        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/price-history', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id, $cookies, $writing, ['changed' => null, 'name' => 'x'])->getStatusCode(), 'saving needs article/save');
        static::assertSame(403, $this->request('POST', '/v1/articles', $cookies, $writing, ['name' => 'x'])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/' . $id . '/duplicate', $cookies, $writing, [])->getStatusCode());
        static::assertSame('Rechte ' . $this->marker, $this->connection->fetchOne('SELECT name FROM s_articles WHERE id = ?', [$id]));
    }

    public function testReadingNeedsTheArticleModule(): void
    {
        $id = $this->createArticle('Ohne');
        $this->createUser('n5_article_none', $this->roleWith(['articlelist' => ['read']]));
        $this->getContainer()->reset('acl');

        $this->login('n5_article_none', 'secret-password-1');
        $cookies = $this->sessionCookie();
        static::assertSame(403, $this->request('GET', '/v1/articles/' . $id, $cookies)->getStatusCode(), 'reading needs article/read');
        static::assertSame(403, $this->request('GET', '/v1/articles/form-options', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('GET', '/v1/articles/number-check?number=x', $cookies)->getStatusCode());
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
            'name' => 'n5_article_detail_role_' . bin2hex(random_bytes(4)),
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
