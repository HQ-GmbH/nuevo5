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
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Row editing of the article overview and free text fields as columns (step C3c13) through the Admin API
 * (docs/admin-api/article-mass-edit.md).
 */
class ArticleRowApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ATTRIBUTES = 's_articles_attributes';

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
        $this->marker = 'n5r' . bin2hex(random_bytes(4));
        $this->configureAttributes();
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

    public function testSaveRow(): void
    {
        $articleId = $this->createArticle('Hemd');
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2026-01-02 10:00:00' WHERE id = ?", [$articleId]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $cookies));
        static::assertTrue($options['canEditRows']);

        $row = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker, $cookies))['data'][0];
        $values = [
            'name' => '  Hemd neu ' . $this->marker,
            'number' => $this->marker . '-NEU',
            'inStock' => 7,
            'price' => 23.8,
            'pseudoPrice' => 29.75,
            'active' => false,
            'attr.attr4' => 'Notiz ' . $this->marker,
            'attr.attr6' => true,
        ];
        $response = $this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, $writing, ['changed' => $row['changed'], 'values' => $values]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertTrue($saved['saved']);
        static::assertSame('Hemd neu ' . $this->marker, $saved['row']['name'], 'trimmed as on the article page');
        static::assertSame($this->marker . '-NEU', $saved['row']['number']);
        static::assertSame(7, $saved['row']['inStock']);
        static::assertSame(23.8, $saved['row']['price']);
        static::assertSame(29.75, $saved['row']['pseudoPrice']);
        static::assertFalse($saved['row']['active']);
        static::assertFalse($saved['row']['variantActive'], 'the main variant follows "active" of the article, as on the article page');
        static::assertSame('Notiz ' . $this->marker, $saved['row']['attributes']['attr4']);
        static::assertTrue($saved['row']['attributes']['attr6']);
        static::assertNotSame($row['changed'], $saved['row']['changed']);
        static::assertSame(20.0, round((float) $this->connection->fetchOne(
            "SELECT price FROM s_articles_prices WHERE articledetailsID = ? AND pricegroup = 'EK' AND `from` = 1",
            [$row['id']]
        ), 2), 'stored net, as the Ext JS module did');

        // Nothing changed: no new time of change
        $again = $this->decode($this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, $writing, ['changed' => $saved['row']['changed'], 'values' => ['inStock' => 7, 'pseudoPrice' => 29.75]]));
        static::assertFalse($again['saved']);

        // The old state of the list: 409, unless "force"
        $conflict = $this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, $writing, ['changed' => $row['changed'], 'values' => ['inStock' => 8]]);
        static::assertSame(409, $conflict->getStatusCode());
        static::assertSame('changed', $this->decode($conflict)['code']);
        static::assertSame(7, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$row['id']]));
        $forced = $this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, $writing, ['changed' => $row['changed'], 'force' => true, 'values' => ['inStock' => 8, 'pseudoPrice' => null, 'attr.attr4' => null]]);
        static::assertSame(200, $forced->getStatusCode(), (string) $forced->getContent());
        $forcedRow = $this->decode($forced)['row'];
        static::assertSame(8, $forcedRow['inStock']);
        static::assertNull($forcedRow['pseudoPrice']);
        static::assertNull($forcedRow['attributes']['attr4']);
    }

    public function testOtherVariantSetsTheTimeOfChangeOfTheArticle(): void
    {
        $articleId = $this->createConfiguratorArticle();
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2026-01-02 10:00:00' WHERE id = ?", [$articleId]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();

        $rows = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&sort=number', $cookies))['data'];
        static::assertCount(2, $rows);
        static::assertFalse($rows[1]['mainVariant']);
        $response = $this->request('PUT', '/v1/articles/rows/' . $rows[1]['id'], $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $rows[1]['changed'], 'values' => ['inStock' => 4, 'variantActive' => false, 'ean' => '4006381333931']]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $row = $this->decode($response)['row'];
        static::assertSame(4, $row['inStock']);
        static::assertFalse($row['variantActive']);
        static::assertSame('4006381333931', $row['ean']);
        static::assertTrue($row['active'], 'the article stays active');
        static::assertNotSame('2026-01-02 10:00:00', $this->connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$articleId]));

        // The main variant row still has the old state: 409
        $conflict = $this->request('PUT', '/v1/articles/rows/' . $rows[0]['id'], $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $rows[0]['changed'], 'values' => ['inStock' => 1]]);
        static::assertSame(409, $conflict->getStatusCode());
    }

    public function testInvalidValues(): void
    {
        $this->createArticle('Eins');
        $this->createArticle('Zwei');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $rows = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&sort=number', $cookies))['data'];
        $id = $rows[0]['id'];

        $duplicate = $this->request('PUT', '/v1/articles/rows/' . $id, $cookies, $writing, ['changed' => $rows[0]['changed'], 'values' => ['number' => $this->marker . '-Zwei']]);
        static::assertSame(422, $duplicate->getStatusCode());
        static::assertSame('number', $this->decode($duplicate)['errors'][0]['field']);

        $invalid = $this->request('PUT', '/v1/articles/rows/' . $id, $cookies, $writing, ['changed' => $rows[0]['changed'], 'values' => ['name' => '', 'price' => -1, 'supplier' => 1]]);
        static::assertSame(422, $invalid->getStatusCode());
        $fields = array_column($this->decode($invalid)['errors'], 'code', 'field');
        static::assertSame('unknown', $fields['supplier']);
        static::assertSame('min', $fields['price']);

        $name = $this->request('PUT', '/v1/articles/rows/' . $id, $cookies, $writing, ['changed' => $rows[0]['changed'], 'values' => ['name' => '   ']]);
        static::assertSame(422, $name->getStatusCode());
        static::assertSame([['field' => 'name', 'code' => 'required']], $this->decode($name)['errors']);

        static::assertSame(400, $this->request('PUT', '/v1/articles/rows/' . $id, $cookies, $writing, ['values' => ['inStock' => 1]])->getStatusCode(), '"changed" is required');
        static::assertSame(404, $this->request('PUT', '/v1/articles/rows/999999999', $cookies, $writing, ['changed' => null, 'values' => ['inStock' => 1]])->getStatusCode());
        static::assertSame($this->marker . '-Eins', $this->connection->fetchOne('SELECT ordernumber FROM s_articles_details WHERE id = ?', [$id]));
    }

    public function testRowEditingNeedsEditSingleArticle(): void
    {
        $this->createArticle('Recht');
        $this->createUser('n5_row_reader', $this->roleWith(['articlelist' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_row_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $row = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker, $cookies))['data'][0];
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/filter-options', $cookies))['canEditRows']);
        $response = $this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $row['changed'], 'values' => ['inStock' => 99]]);
        static::assertSame(403, $response->getStatusCode());
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$row['id']]));
    }

    public function testRowEditingNeedsArticleSave(): void
    {
        $this->createArticle('Recht');
        $this->createUser('n5_row_editor', $this->roleWith(['articlelist' => ['read', 'editSingleArticle']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_row_editor', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $row = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker, $cookies))['data'][0];
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/filter-options', $cookies))['canEditRows'], 'also needs article/save');
        $response = $this->request('PUT', '/v1/articles/rows/' . $row['id'], $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['changed' => $row['changed'], 'values' => ['inStock' => 99]]);
        static::assertSame(403, $response->getStatusCode());
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$row['id']]));
    }

    public function testFreeTextFieldsAsColumns(): void
    {
        $first = $this->createArticle('Alpha');
        $second = $this->createArticle('Beta');
        $update = 'UPDATE s_articles_attributes at INNER JOIN s_articles_details d ON d.id = at.articledetailsID SET at.attr4 = ?, at.attr6 = ? WHERE d.articleID = ?';
        $this->connection->executeStatement($update, ['b-' . $this->marker, null, $first]);
        $this->connection->executeStatement($update, ['a-' . $this->marker, '1', $second]);
        $this->login();
        $cookies = $this->sessionCookie();

        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $cookies));
        $columns = array_column($options['attributeColumns'], null, 'name');
        static::assertSame('Notiz', $columns['attr.attr4']['label']);
        static::assertSame('text', $columns['attr.attr4']['type']);
        static::assertTrue($columns['attr.attr4']['editable']);
        static::assertSame('boolean', $columns['attr.attr6']['type']);
        static::assertArrayNotHasKey('attr.attr5', $columns, 'hidden in the backend');

        $schema = array_column($this->decode($this->request('GET', '/v1/articles/schema', $cookies))['columns'], null, 'name');
        static::assertTrue($schema['attr.attr4']['sortable']);
        static::assertContains('contains', $schema['attr.attr4']['filters']);

        $list = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&attributes=attr.attr4,attr.attr6&sort=attr.attr4', $cookies));
        static::assertSame([$this->marker . '-Beta', $this->marker . '-Alpha'], array_column($list['data'], 'number'));
        static::assertSame(['attr4' => 'a-' . $this->marker, 'attr6' => true], $list['data'][0]['attributes']);
        static::assertSame(['attr4' => 'b-' . $this->marker, 'attr6' => false], $list['data'][1]['attributes']);

        $filtered = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[attr.attr4][contains]=' . urlencode('b-' . $this->marker), $cookies));
        static::assertSame([$this->marker . '-Alpha'], array_column($filtered['data'], 'number'));
        static::assertArrayNotHasKey('attributes', $filtered['data'][0], 'only with "attributes"');
        $flag = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[attr.attr6]=false', $cookies));
        static::assertSame([$this->marker . '-Alpha'], array_column($flag['data'], 'number'));

        static::assertSame(400, $this->request('GET', '/v1/articles?attributes=attr.attr5', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/articles?attributes=attr.unknown', $cookies)->getStatusCode());
    }

    /**
     * Free text fields of the tests: attr4 (text), attr6 (yes/no) shown in the backend, attr5 hidden.
     */
    private function configureAttributes(): void
    {
        $columns = ['attr4', 'attr5', 'attr6'];
        $this->connection->executeStatement(
            'DELETE FROM s_attribute_configuration WHERE table_name = :table AND column_name IN (:columns)',
            ['table' => self::ATTRIBUTES, 'columns' => $columns],
            ['columns' => ArrayParameterType::STRING]
        );
        foreach ([['attr4', 'string', 'Notiz', 1], ['attr5', 'string', 'Versteckt', 0], ['attr6', 'boolean', 'Sperrgut', 1]] as $position => [$column, $type, $label, $display]) {
            $this->connection->insert('s_attribute_configuration', [
                'table_name' => self::ATTRIBUTES,
                'column_name' => $column,
                'column_type' => $type,
                'position' => $position,
                'translatable' => 0,
                'display_in_backend' => $display,
                'readonly' => 0,
                'custom' => 0,
                'label' => $label,
            ]);
        }
    }

    private function createArticle(string $name): int
    {
        return $this->resource()->create([
            'name' => $name . ' ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'mainDetail' => [
                'number' => $this->marker . '-' . $name,
                'active' => true,
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 11.9]],
            ],
        ])->getId();
    }

    /**
     * Article with two variants (options "Rot" for the main variant, "Blau").
     */
    private function createConfiguratorArticle(): int
    {
        $group = $this->marker . ' Farbe';

        return $this->resource()->create([
            'name' => 'Variantenartikel ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'configuratorSet' => [
                'name' => $this->marker . ' Set',
                'groups' => [['name' => $group, 'options' => [['name' => 'Rot'], ['name' => 'Blau']]]],
            ],
            'mainDetail' => [
                'number' => $this->marker . '-1',
                'prices' => [['customerGroupKey' => 'EK', 'price' => 59.5]],
            ],
            'variants' => [
                [
                    'isMain' => true,
                    'number' => $this->marker . '-1',
                    'inStock' => 3,
                    'active' => true,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 59.5]],
                    'configuratorOptions' => [['group' => $group, 'option' => 'Rot']],
                ],
                [
                    'isMain' => false,
                    'number' => $this->marker . '-2',
                    'inStock' => 0,
                    'active' => true,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 59.5]],
                    'configuratorOptions' => [['group' => $group, 'option' => 'Blau']],
                ],
            ],
        ])->getId();
    }

    private function resource(): ArticleResource
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource;
    }

    /**
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_row_test_role_' . $this->marker . '_' . bin2hex(random_bytes(2)),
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
