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
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filter builder, filter templates and mass editing of the article overview (step C3c12) through the Admin API
 * (docs/admin-api/README.md, "Artikel").
 */
class ArticleMassEditApiTest extends TestCase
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
        $this->marker = 'n5m' . bin2hex(random_bytes(4));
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

    public function testListWithConditionsOfTheFilterBuilder(): void
    {
        $this->createArticle('Viel', 8, 119.0);
        $this->createArticle('Wenig', 1, 11.9);
        $this->login();
        $cookies = $this->sessionCookie();

        $fields = $this->decode($this->request('GET', '/v1/articles/filter-fields', $cookies));
        $names = array_column($fields['fields'], 'name');
        foreach (['active', 'supplier', 'category', 'inStock', 'price', 'releaseDate', 'mainVariant', 'hasImage'] as $name) {
            static::assertContains($name, $names);
        }
        static::assertTrue($fields['canCreate']);

        $conditions = ['match' => 'any', 'conditions' => [
            ['field' => 'inStock', 'operator' => 'gte', 'value' => 5],
            ['field' => 'price', 'operator' => 'lt', 'value' => 12, 'parameter' => 'EK'],
        ]];
        $data = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&sort=number&conditions=' . urlencode((string) json_encode($conditions)), $cookies));
        static::assertSame([$this->marker . '-Viel', $this->marker . '-Wenig'], array_column($data['data'], 'number'));

        $conditions['match'] = 'all';
        $data = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&conditions=' . urlencode((string) json_encode($conditions)), $cookies));
        static::assertSame(0, $data['meta']['total']);

        $gross = ['conditions' => [['field' => 'price', 'operator' => 'gte', 'value' => 119, 'parameter' => 'EK']]];
        $data = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&conditions=' . urlencode((string) json_encode($gross)), $cookies));
        static::assertSame([$this->marker . '-Viel'], array_column($data['data'], 'number'), 'prices are compared as the customer group enters them');

        $invalid = $this->request('GET', '/v1/articles?conditions=' . urlencode('{"conditions":[{"field":"a.id","operator":"eq","value":1}]}'), $cookies);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertSame('conditions.conditions.0.field', $this->decode($invalid)['errors'][0]['field']);
        static::assertSame(400, $this->request('GET', '/v1/articles?conditions=%7B', $cookies)->getStatusCode());
    }

    public function testFilterTemplates(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $category = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent = 1 ORDER BY id LIMIT 1');
        $conditions = ['match' => 'all', 'conditions' => [
            ['field' => 'category', 'operator' => 'in', 'value' => [$category]],
            ['field' => 'active', 'operator' => 'eq', 'value' => true],
        ]];

        $response = $this->request('POST', '/v1/articles/filter-templates', $cookies, $writing, ['name' => ' Aktiv ' . $this->marker, 'conditions' => $conditions]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $template = $this->decode($response);
        static::assertSame('Aktiv ' . $this->marker, $template['name']);
        static::assertFalse($template['public']);
        static::assertTrue($template['own']);
        static::assertSame($conditions, $template['conditions']);

        $list = $this->decode($this->request('GET', '/v1/articles/filter-templates', $cookies));
        static::assertContains($template['id'], array_column($list['items'], 'id'));
        static::assertArrayHasKey((string) $category, $list['categoryNames']);

        $updated = $this->decode($this->request('PUT', '/v1/articles/filter-templates/' . $template['id'], $cookies, $writing, ['name' => 'Alle ' . $this->marker, 'public' => true]));
        static::assertSame('Alle ' . $this->marker, $updated['name']);
        static::assertTrue($updated['public']);

        $invalid = $this->request('POST', '/v1/articles/filter-templates', $cookies, $writing, ['name' => '', 'conditions' => ['conditions' => []], 'sql' => 1]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertSame([['field' => 'sql', 'code' => 'unknown']], $this->decode($invalid)['errors']);
        $invalid = $this->request('POST', '/v1/articles/filter-templates', $cookies, $writing, ['name' => '', 'conditions' => ['conditions' => []]]);
        static::assertSame(['name', 'conditions'], array_column($this->decode($invalid)['errors'], 'field'));

        static::assertSame(204, $this->request('DELETE', '/v1/articles/filter-templates/' . $template['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(404, $this->request('DELETE', '/v1/articles/filter-templates/' . $template['id'], $cookies, $writing)->getStatusCode());
    }

    public function testPrivateTemplatesAndPrivileges(): void
    {
        $this->connection->insert('s_nuevo5_article_filter_templates', [
            'name' => 'Fremd ' . $this->marker,
            'conditions' => '{"match":"all","conditions":[{"field":"active","operator":"eq","value":true}]}',
            'user_id' => (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'"),
            'public' => 0,
            'created_at' => '2026-12-19 10:00:00',
            'changed_at' => '2026-12-19 10:00:00',
        ]);
        $foreign = (int) $this->connection->lastInsertId();
        $this->createUser('n5_filter_creator', $this->roleWith(['articlelist' => ['read', 'createFilters']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_filter_creator', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $list = $this->decode($this->request('GET', '/v1/articles/filter-templates', $cookies));
        static::assertNotContains($foreign, array_column($list['items'], 'id'), 'private templates of others are not listed');

        $body = ['name' => 'Eigen', 'conditions' => ['conditions' => [['field' => 'active', 'operator' => 'eq', 'value' => false]]]];
        static::assertSame(201, $this->request('POST', '/v1/articles/filter-templates', $cookies, $writing, $body)->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/filter-templates', $cookies, $writing, $body + ['public' => true])->getStatusCode(), 'public needs editFilters');
        static::assertSame(403, $this->request('PUT', '/v1/articles/filter-templates/' . $foreign, $cookies, $writing, ['name' => 'x'])->getStatusCode());

        // Mass editing: reading the preview, but not running
        static::assertSame(200, $this->request('POST', '/v1/articles/mass-edit/preview', $cookies, $writing, ['variantIds' => [1]])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, ['variantIds' => [1], 'operations' => [['field' => 'active', 'operator' => 'set', 'value' => true]]])->getStatusCode());
    }

    public function testRunNeedsArticleSave(): void
    {
        $this->createUser('n5_mass_editor', $this->roleWith(['articlelist' => ['read', 'doMultiEdit']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_mass_editor', 'secret-password-1');
        $fields = $this->decode($this->request('GET', '/v1/articles/mass-edit/fields', $this->sessionCookie()));
        static::assertFalse($fields['canRun']);
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/filter-options', $this->sessionCookie()))['canMassEdit'], 'also needs article/save');
        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $this->sessionCookie(), ['HTTP_X_CSRF_TOKEN' => $csrf], ['variantIds' => [1], 'operations' => [['field' => 'active', 'operator' => 'set', 'value' => true]]]);
        static::assertSame(403, $response->getStatusCode());
    }

    public function testMassEditIsOfferedWithTheRight(): void
    {
        $this->createUser('n5_no_mass_edit', $this->roleWith(['articlelist' => ['read'], 'article' => ['save']]));
        $this->createUser('n5_run_manager', $this->roleWith(['articlelist' => ['read', 'doBackup']]));
        $this->createUser('n5_may_mass_edit', $this->roleWith(['articlelist' => ['read', 'doMultiEdit'], 'article' => ['save']]));
        $this->getContainer()->reset('acl');

        $this->login('n5_no_mass_edit', 'secret-password-1');
        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $this->sessionCookie()));
        static::assertFalse($options['canMassEdit']);
        static::assertFalse($options['canManageRuns']);

        $this->login('n5_may_mass_edit', 'secret-password-1');
        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $this->sessionCookie()));
        static::assertTrue($options['canMassEdit']);
        static::assertFalse($options['canManageRuns']);

        $this->login('n5_run_manager', 'secret-password-1');
        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $this->sessionCookie()));
        static::assertFalse($options['canMassEdit']);
        static::assertTrue($options['canManageRuns']);
    }

    public function testPerishableNoticeCanBeChanged(): void
    {
        $id = $this->createArticle('Frisch', 5, 10.0);
        $detailId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $fields = array_column($this->decode($this->request('GET', '/v1/articles/mass-edit/fields', $cookies))['fields'], null, 'name');
        static::assertArrayHasKey('attr.nuevo5_perishable_notice', $fields);
        static::assertArrayNotHasKey('attr.nuevo5_gpsr_warnings', $fields, 'the other legal fields keep their checks on the article page');

        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];
        $run = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => [['field' => 'attr.nuevo5_perishable_notice', 'operator' => 'set', 'value' => 'Reduziert wegen kurzer Haltbarkeit']]]));
        $this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, []);
        static::assertSame('Reduziert wegen kurzer Haltbarkeit', $this->connection->fetchOne('SELECT nuevo5_perishable_notice FROM s_articles_attributes WHERE articledetailsID = ?', [$detailId]));

        $run = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => [['field' => 'attr.nuevo5_perishable_notice', 'operator' => 'clear']]]));
        $this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, []);
        static::assertNull($this->connection->fetchOne('SELECT nuevo5_perishable_notice FROM s_articles_attributes WHERE articledetailsID = ?', [$detailId]));

        $refused = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => [['field' => 'attr.nuevo5_gpsr_warnings', 'operator' => 'set', 'value' => 'x']]]);
        static::assertSame(422, $refused->getStatusCode());
    }

    public function testRunInStepsAndRestore(): void
    {
        $first = $this->createArticle('Eins', 5, 119.0);
        $second = $this->createArticle('Zwei', 2, 59.5);
        $category = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent = 1 ORDER BY id LIMIT 1');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $fields = $this->decode($this->request('GET', '/v1/articles/mass-edit/fields', $cookies));
        static::assertTrue($fields['canRun']);
        static::assertContains('EK', array_column($fields['customerGroups'], 'key'));

        $source = ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'startsWith', 'value' => $this->marker]]], 'mainVariantsOnly' => true];
        $operations = [
            ['field' => 'price', 'operator' => 'percent', 'value' => 10, 'customerGroup' => 'EK'],
            ['field' => 'inStock', 'operator' => 'add', 'value' => 2],
            ['field' => 'active', 'operator' => 'set', 'value' => false],
            ['field' => 'categories', 'operator' => 'add', 'value' => [$category]],
        ];
        $response = $this->request('POST', '/v1/articles/mass-edit/preview', $cookies, $writing, $source + ['operations' => $operations]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $preview = $this->decode($response);
        static::assertSame(2, $preview['variants']);
        static::assertSame(2, $preview['articles']);
        static::assertCount(2, $preview['sample']);
        $changes = array_column($preview['sample'][0]['changes'], null, 'field');
        static::assertEqualsWithDelta(119.0, $changes['price']['before'], 0.001);
        static::assertEqualsWithDelta(130.9, $changes['price']['after'], 0.001);
        static::assertSame(5, $changes['inStock']['before']);
        static::assertSame(7, $changes['inStock']['after']);
        static::assertEqualsWithDelta(119.0, $this->grossPrice($first), 0.001, 'the preview saves nothing');

        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, $source + ['operations' => $operations]);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $run = $this->decode($response);
        static::assertSame('open', $run['status']);
        static::assertSame(2, $run['total']);
        static::assertSame(2, $run['counts']['open']);

        $step = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, ['limit' => 1]));
        static::assertSame(1, $step['processed']);
        static::assertSame(1, $step['counts']['done']);
        static::assertSame('open', $step['status']);
        $step = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, []));
        static::assertSame('done', $step['status']);
        static::assertSame(2, $step['counts']['done']);
        static::assertTrue($step['canRestore']);
        static::assertSame(409, $this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, [])->getStatusCode());

        static::assertEqualsWithDelta(130.9, $this->grossPrice($first), 0.001);
        static::assertEqualsWithDelta(65.45, $this->grossPrice($second), 0.001);
        $state = $this->connection->fetchAssociative('SELECT a.active, d.active AS variant_active, d.instock FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?', [$first]);
        static::assertSame([0, 0, 7], array_map('intval', array_values((array) $state)));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = ? AND categoryID = ?', [$first, $category]));

        $detail = $this->decode($this->request('GET', '/v1/articles/mass-edit/runs/' . $run['id'], $cookies));
        static::assertSame([], $detail['failedItems']);
        static::assertSame(['field' => 'price', 'operator' => 'percent', 'value' => 10.0, 'customerGroup' => 'EK'], $detail['operations'][0]);
        static::assertContains($run['id'], array_column($this->decode($this->request('GET', '/v1/articles/mass-edit/runs', $cookies))['items'], 'id'));

        $restore = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/restore', $cookies, $writing, ['limit' => 1]));
        static::assertSame('restoring', $restore['status']);
        static::assertSame(1, $restore['counts']['restored']);
        static::assertSame(409, $this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/step', $cookies, $writing, [])->getStatusCode(), 'no further changes while restoring');
        $restore = $this->decode($this->request('POST', '/v1/articles/mass-edit/runs/' . $run['id'] . '/restore', $cookies, $writing, []));
        static::assertSame('restored', $restore['status']);
        static::assertSame(2, $restore['counts']['restored']);

        static::assertEqualsWithDelta(119.0, $this->grossPrice($first), 0.001);
        static::assertEqualsWithDelta(59.5, $this->grossPrice($second), 0.001);
        $state = $this->connection->fetchAssociative('SELECT a.active, d.active AS variant_active, d.instock FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?', [$first]);
        static::assertSame([1, 1, 5], array_map('intval', array_values((array) $state)));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories WHERE articleID = ? AND categoryID = ?', [$first, $category]));

        static::assertSame(204, $this->request('DELETE', '/v1/articles/mass-edit/runs/' . $run['id'], $cookies, $writing)->getStatusCode());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_nuevo5_article_mass_edit_items WHERE run_id = ?', [$run['id']]));
    }

    public function testInvalidRuns(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, ['variantIds' => [1], 'operations' => [['field' => 'supplierId', 'operator' => 'set', 'value' => 999999999]]]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'operations.0.value', 'code' => 'option']], $this->decode($response)['errors']);

        $response = $this->request('POST', '/v1/articles/mass-edit/runs', $cookies, $writing, ['conditions' => ['conditions' => [['field' => 'number', 'operator' => 'eq', 'value' => $this->marker]]], 'operations' => [['field' => 'active', 'operator' => 'set', 'value' => true]]]);
        static::assertSame(409, $response->getStatusCode());
        static::assertSame('no_rows', $this->decode($response)['code']);

        $response = $this->request('POST', '/v1/articles/mass-edit/preview', $cookies, $writing, ['variantIds' => [1], 'conditions' => ['conditions' => []]]);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/articles/mass-edit/runs/999999999', $cookies)->getStatusCode());
    }

    private function createArticle(string $name, int $inStock, float $price): int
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
                'active' => true,
                'inStock' => $inStock,
                'prices' => [['customerGroupKey' => 'EK', 'price' => $price]],
            ],
        ])->getId();
    }

    private function grossPrice(int $articleId): float
    {
        return round((float) $this->connection->fetchOne(
            "SELECT p.price * (100 + t.tax) / 100 FROM s_articles_prices p
             JOIN s_articles a ON a.id = p.articleID JOIN s_core_tax t ON t.id = a.taxID
             WHERE p.articleID = ? AND p.pricegroup = 'EK' AND p.`from` = 1",
            [$articleId]
        ), 4);
    }

    /**
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_mass_edit_test_role_' . $this->marker . '_' . bin2hex(random_bytes(2)),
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
