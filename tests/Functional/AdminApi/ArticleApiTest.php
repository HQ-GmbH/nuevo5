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
 * Article list and deleting (step C3c1) through the Admin API (docs/admin-api/README.md, "Artikel").
 * Articles are created with the REST resource, so that variants, prices and categories are complete.
 */
class ArticleApiTest extends TestCase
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
        $this->marker = 'n5a' . bin2hex(random_bytes(4));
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

    public function testListSearchFilterAndSort(): void
    {
        $category = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent = 1 ORDER BY id LIMIT 1');
        static::assertGreaterThan(0, $category);
        $simple = $this->createArticle('Zeta', ['categories' => [['id' => $category]]]);
        $configurator = $this->createConfiguratorArticle('Alpha');
        $this->login();
        $cookies = $this->sessionCookie();

        // Search in article name, number and manufacturer, as the quick search of the Ext JS list
        $response = $this->request('GET', '/v1/articles?q=' . $this->marker . '&sort=name,number', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->decode($response);
        static::assertSame(3, $data['meta']['total'], 'every variant is a row');
        static::assertSame(
            [$this->marker . '-Alpha-1', $this->marker . '-Alpha-2', $this->marker . '-Zeta'],
            array_column($data['data'], 'number')
        );
        [$main, $variant, $row] = $data['data'];
        static::assertSame($configurator, $main['articleId']);
        static::assertTrue($main['mainVariant']);
        static::assertFalse($variant['mainVariant']);
        static::assertTrue($main['configurator']);
        static::assertSame('Rot', $main['additionalText'], 'option text when the variant has no own text');
        static::assertSame('Blau', $variant['additionalText']);
        static::assertSame($simple, $row['articleId']);
        static::assertSame('Zeta ' . $this->marker, $row['name']);
        static::assertSame($this->marker . ' Hersteller', $row['supplier']['name']);
        static::assertEqualsWithDelta(119.0, $row['price'], 0.01, 'gross price of the customer group EK');
        static::assertSame(1, $row['tax']['id']);
        static::assertEqualsWithDelta(19.0, $row['tax']['rate'], 0.001);
        static::assertSame(5, $row['inStock']);
        static::assertTrue($row['active']);
        static::assertTrue($row['hasCategory']);
        static::assertFalse($row['hasImage']);
        static::assertFalse($row['configurator']);
        static::assertNull($row['additionalText']);

        $bySupplier = $this->decode($this->request('GET', '/v1/articles?q=' . urlencode($this->marker . ' Hersteller'), $cookies));
        static::assertSame(3, $bySupplier['meta']['total']);

        $mainOnly = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[mainVariant]=true&sort=number', $cookies));
        static::assertSame([$this->marker . '-Alpha-1', $this->marker . '-Zeta'], array_column($mainOnly['data'], 'number'));
        $noStock = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[inStock][lte]=0', $cookies));
        static::assertSame([$this->marker . '-Alpha-2'], array_column($noStock['data'], 'number'));
        $inCategory = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[categoryId]=' . $category, $cookies));
        static::assertSame([$this->marker . '-Zeta'], array_column($inCategory['data'], 'number'));
        $withoutCategory = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[hasCategory]=false&filter[mainVariant]=true', $cookies));
        static::assertSame([$this->marker . '-Alpha-1'], array_column($withoutCategory['data'], 'number'));
        $withPrices = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&filter[priceGroup][in]=EK,H', $cookies));
        static::assertSame(3, $withPrices['meta']['total']);
        $byPriceDesc = $this->decode($this->request('GET', '/v1/articles?q=' . $this->marker . '&sort=-price,number', $cookies));
        static::assertSame($this->marker . '-Zeta', $byPriceDesc['data'][0]['number']);

        static::assertSame(400, $this->request('GET', '/v1/articles?filter[price]=1', $cookies)->getStatusCode(), 'price is not a filter');
        static::assertSame(400, $this->request('GET', '/v1/articles?sort=hasImage', $cookies)->getStatusCode());
        static::assertSame(400, $this->request('GET', '/v1/articles?filter[categoryId][gt]=1', $cookies)->getStatusCode());
        static::assertSame(401, $this->request('GET', '/v1/articles')->getStatusCode());

        $schema = $this->decode($this->request('GET', '/v1/articles/schema', $cookies));
        static::assertSame('number', $schema['defaultSort']);
        static::assertSame(['number', 'name', 'supplier'], array_column(array_filter($schema['columns'], static fn (array $column): bool => $column['searchable']), 'name'));

        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $cookies));
        static::assertContains($this->marker . ' Hersteller', array_column($options['suppliers'], 'name'));
        static::assertContains(1, array_column($options['taxes'], 'id'));
        static::assertContains('EK', array_column($options['customerGroups'], 'key'));
        static::assertIsInt($options['editModuleId'], 'administrators get the entry that opens an article');

        $name = (string) $this->connection->fetchOne('SELECT description FROM s_categories WHERE id = ?', [$category]);
        $categories = $this->decode($this->request('GET', '/v1/articles/category-options?q=' . urlencode($name), $cookies));
        static::assertContains($category, array_column($categories['items'], 'id'));
        static::assertSame(400, $this->request('GET', '/v1/articles/category-options', $cookies)->getStatusCode());
    }

    public function testDeleteRowsAsTheExtJsList(): void
    {
        $simple = $this->createArticle('Einfach');
        $configurator = $this->createConfiguratorArticle('Varianten');
        $other = $this->createConfiguratorArticle('Andere');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $variantOf = fn (int $articleId, int $kind): int => (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE articleID = ? AND kind = ? ORDER BY id LIMIT 1', [$articleId, $kind]);

        static::assertSame(403, $this->request('DELETE', '/v1/articles/' . $simple, $cookies)->getStatusCode(), 'without CSRF token');
        static::assertSame(204, $this->request('DELETE', '/v1/articles/' . $simple, $cookies, $writing)->getStatusCode());
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$simple]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$simple]));
        static::assertSame(404, $this->request('DELETE', '/v1/articles/' . $simple, $cookies, $writing)->getStatusCode());

        // Another variant only deletes itself; a main variant deletes its article with all variants
        $otherVariant = $variantOf($other, 2);
        $main = $variantOf($configurator, 1);
        $variant = $variantOf($configurator, 2);
        $response = $this->request('POST', '/v1/articles/delete', $cookies, $writing, ['variantIds' => [$otherVariant, $variant, $main, 999999999]]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['deletedArticles' => [$configurator], 'deletedVariants' => [$otherVariant], 'notFound' => [999999999]], $this->decode($response));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$configurator]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_articles_details WHERE id = ?', [$otherVariant]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$other]), 'main variant stays');
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_prices WHERE articleID = ?', [$configurator]));

        static::assertSame(400, $this->request('POST', '/v1/articles/delete', $cookies, $writing, ['variantIds' => []])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/articles/delete', $cookies, $writing, ['variantIds' => ['x']])->getStatusCode());
        static::assertSame(400, $this->request('POST', '/v1/articles/delete', $cookies, $writing, ['variantIds' => range(1, 101)])->getStatusCode());
    }

    public function testPrivilegesOfTheExtJsModules(): void
    {
        $id = $this->createArticle('Rechte');
        $this->createUser('n5_articlelist_read', $this->roleWith(['articlelist' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_articlelist_read', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        static::assertSame(200, $this->request('GET', '/v1/articles?q=' . $this->marker, $cookies)->getStatusCode());
        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $cookies));
        static::assertNull($options['editModuleId'], 'no edit link without article/read');
        static::assertSame(403, $this->request('DELETE', '/v1/articles/' . $id, $cookies, $writing)->getStatusCode(), 'deleting needs article/delete');
        static::assertSame(403, $this->request('POST', '/v1/articles/delete', $cookies, $writing, ['variantIds' => [1]])->getStatusCode());
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$id]));
    }

    public function testEditLinkForRolesThatMayReadArticles(): void
    {
        $this->createUser('n5_article_reader', $this->roleWith(['articlelist' => ['read'], 'article' => ['read']]));
        $this->getContainer()->reset('acl');

        $this->login('n5_article_reader', 'secret-password-1');
        $options = $this->decode($this->request('GET', '/v1/articles/filter-options', $this->sessionCookie()));
        static::assertIsInt($options['editModuleId'], 'article/read is enough for the edit link (decided 19.12.2026)');
    }

    public function testListRejectsUnknownQueryParameters(): void
    {
        $this->createArticle('Zeta');
        $this->login();
        $cookies = $this->sessionCookie();

        // "search" instead of "q" must not return the unfiltered list
        $typo = $this->request('GET', '/v1/articles?search=' . $this->marker, $cookies);
        static::assertSame(400, $typo->getStatusCode(), (string) $typo->getContent());
        $problem = $this->decode($typo);
        static::assertSame(['search'], $problem['unknownParameters']);
        static::assertSame(['after', 'attributes', 'conditions', 'filter', 'limit', 'page', 'q', 'sort'], $problem['allowedParameters']);

        $search = $this->request('GET', '/v1/articles?q=' . $this->marker . '&limit=10&page=1&sort=number&filter[mainVariant]=true', $cookies);
        static::assertSame(200, $search->getStatusCode(), (string) $search->getContent());
        static::assertSame(1, $this->decode($search)['meta']['total']);
    }

    public function testListNeedsTheArticleOverview(): void
    {
        $this->createUser('n5_article_only', $this->roleWith(['article' => ['read']]));
        $this->getContainer()->reset('acl');

        $this->login('n5_article_only', 'secret-password-1');
        static::assertSame(403, $this->request('GET', '/v1/articles', $this->sessionCookie())->getStatusCode());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createArticle(string $name, array $data = []): int
    {
        return $this->resource()->create($data + [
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
     * Article with two variants (options "Rot" for the main variant, "Blau" without stock), without category.
     */
    private function createConfiguratorArticle(string $name): int
    {
        $group = $this->marker . ' Farbe ' . $name;

        return $this->resource()->create([
            'name' => $name . ' ' . $this->marker,
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'configuratorSet' => [
                'name' => $this->marker . ' ' . $name,
                'groups' => [['name' => $group, 'options' => [['name' => 'Rot'], ['name' => 'Blau']]]],
            ],
            // as in the documentation of the REST API: the main variant is also listed under "variants"
            'mainDetail' => [
                'number' => $this->marker . '-' . $name . '-1',
                'prices' => [['customerGroupKey' => 'EK', 'price' => 59.5]],
            ],
            'variants' => [
                [
                    'isMain' => true,
                    'number' => $this->marker . '-' . $name . '-1',
                    'inStock' => 3,
                    'prices' => [['customerGroupKey' => 'EK', 'price' => 59.5]],
                    'configuratorOptions' => [['group' => $group, 'option' => 'Rot']],
                ],
                [
                    'isMain' => false,
                    'number' => $this->marker . '-' . $name . '-2',
                    'inStock' => 0,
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
     * A role with exactly the given privileges, e.g. ["articlelist" => ["read"]].
     *
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_article_test_role_' . $this->marker,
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
