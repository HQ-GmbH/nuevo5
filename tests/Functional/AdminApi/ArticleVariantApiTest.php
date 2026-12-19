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
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Controller\ArticleVariantController;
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
 * Configurator and variants of an article (step C3c6) through the Admin API (docs/admin-api/README.md, "Varianten
 * und Konfigurator").
 */
class ArticleVariantApiTest extends TestCase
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
        $this->marker = 'n5v' . bin2hex(random_bytes(4));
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

    public function testConfiguratorGenerateEditAndDelete(): void
    {
        $id = $this->createArticle('Shirt');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        // Groups and options
        $colour = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Farbe'])));
        $size = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Größe'])));
        $taken = $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Farbe']);
        static::assertSame(422, $taken->getStatusCode());
        static::assertContains(['field' => 'name', 'code' => 'taken'], $this->decode($taken)['errors']);
        $options = [];
        foreach (['Rot', 'Blau'] as $name) {
            $options[$name] = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups/' . $colour['id'] . '/options', $cookies, $writing, ['name' => $name])))['id'];
        }
        foreach (['S', 'M', 'L'] as $name) {
            $options[$name] = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups/' . $size['id'] . '/options', $cookies, $writing, ['name' => $name])))['id'];
        }

        // Configurator: 2 x 3 combinations, "Blau" + "L" excluded, 10 € net surcharge for "Rot"
        $configurator = $this->decode($this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/configurator', $cookies, $writing, [
            'type' => 1,
            'groups' => [
                ['id' => $colour['id'], 'options' => [$options['Rot'], $options['Blau']]],
                ['id' => $size['id'], 'options' => [$options['S'], $options['M'], $options['L']]],
            ],
            'dependencies' => [['parentId' => $options['Blau'], 'childId' => $options['L']]],
            'priceVariations' => [['options' => [$options['Rot']], 'variation' => 10, 'isGross' => false]],
        ])));
        static::assertSame(1, $configurator['set']['type']);
        static::assertCount(2, $configurator['groups']);
        static::assertCount(1, $configurator['dependencies']);
        static::assertCount(1, $configurator['priceVariations']);
        static::assertSame(409, $this->request('DELETE', '/v1/articles/configurator/options/' . $options['Rot'], $cookies, $writing)->getStatusCode(), 'used by the set');

        $plan = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $id . '/variants/generation', $cookies)));
        static::assertSame(6, $plan['combinations']);
        static::assertSame(1, $plan['excluded']);
        static::assertSame(0, $plan['otherVariants']);

        // Generate in two steps; the main variant gets the first combination
        $first = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge', 'limit' => 3])));
        static::assertFalse($first['finished']);
        static::assertSame(3, $first['offset']);
        static::assertIsInt($first['mainVariant']);
        static::assertCount(2, $first['created']);
        $second = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge', 'offset' => 3, 'limit' => 3])));
        static::assertTrue($second['finished']);
        static::assertCount(2, $second['created']);
        static::assertSame(1, $second['skipped']);
        static::assertSame(5, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]));

        $again = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge', 'limit' => 100])));
        static::assertSame([], $again['created'], 'merge creates only missing combinations');
        static::assertSame(409, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'replace'])->getStatusCode());

        // List: main variant first, prices of the main variant plus the surcharge
        $list = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $id . '/variants?limit=50', $cookies)));
        static::assertSame(5, $list['meta']['total']);
        static::assertTrue($list['data'][0]['mainVariant']);
        $rows = [];
        foreach ($list['data'] as $row) {
            $rows[$row['optionText']] = $row;
        }
        static::assertEqualsWithDelta(119.0, $rows['Blau S']['price'], 0.001);
        static::assertEqualsWithDelta(130.9, $rows['Rot M']['price'], 0.001, '(100 + 10) * 1.19');
        static::assertSame($this->marker . '-Shirt.1', $rows['Rot M']['number']);
        static::assertArrayNotHasKey('Blau L', $rows);

        // One variant with graduated prices
        $variantId = $rows['Blau M']['id'];
        $variant = $this->decode($this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/variants/' . $variantId, $cookies, $writing, [
            'inStock' => 7,
            'active' => false,
            'prices' => [
                ['customerGroupKey' => 'EK', 'from' => 1, 'to' => 9, 'price' => 119],
                ['customerGroupKey' => 'EK', 'from' => 10, 'price' => 107.1],
            ],
        ])));
        static::assertSame(7, $variant['inStock']);
        static::assertFalse($variant['active']);
        static::assertCount(2, $variant['prices']);
        $required = $this->request('PUT', '/v1/articles/' . $id . '/variants/' . $variantId, $cookies, $writing, ['prices' => []]);
        static::assertSame(422, $required->getStatusCode(), 'prices of EK are required');

        // Several variants at once; the number check of the article page
        $batch = $this->request('POST', '/v1/articles/' . $id . '/variants/batch', $cookies, $writing, ['variants' => [
            ['id' => $rows['Rot S']['id'], 'ean' => '4006381333931', 'inStock' => 3],
            ['id' => $rows['Rot M']['id'], 'number' => $this->marker . '-Shirt'],
        ]]);
        static::assertSame(422, $batch->getStatusCode());
        static::assertContains(['field' => 'variants.1.number', 'code' => 'taken'], $this->decode($batch)['errors']);
        $this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/batch', $cookies, $writing, ['variants' => [
            ['id' => $rows['Rot S']['id'], 'ean' => '4006381333931', 'inStock' => 3],
        ]]));
        static::assertSame(3, (int) $this->connection->fetchOne('SELECT instock FROM s_articles_details WHERE id = ?', [$rows['Rot S']['id']]));

        // Main variant
        $main = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/' . $variantId . '/main', $cookies, $writing)));
        static::assertSame($variantId, $main['mainVariantId']);
        static::assertSame($variantId, (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ? AND kind = 1', [$id]));

        // Take over the stock of the main variant and new numbers
        $applied = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/apply-main-data', $cookies, $writing, ['fields' => ['stock']])));
        static::assertTrue($applied['finished']);
        static::assertSame([7], array_values(array_unique(array_map('intval', $this->connection->fetchFirstColumn('SELECT instock FROM s_articles_details WHERE articleID = ?', [$id])))));
        $numbers = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/numbers', $cookies, $writing, ['pattern' => '{mainDetail.number}-{n}'])));
        static::assertSame(4, $numbers['total']);
        static::assertSame([], $numbers['errors']);

        // Delete: one variant, the main variant is refused, then all others in steps
        static::assertSame(409, $this->request('DELETE', '/v1/articles/' . $id . '/variants/' . $variantId, $cookies, $writing)->getStatusCode());
        $this->expect(204, $this->request('DELETE', '/v1/articles/' . $id . '/variants/' . $rows['Rot S']['id'], $cookies, $writing));
        $deleted = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/delete', $cookies, $writing, ['scope' => 'all', 'limit' => 2])));
        static::assertCount(2, $deleted['deleted']);
        static::assertSame(1, $deleted['remaining']);
        $deleted = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/delete', $cookies, $writing, ['scope' => 'all'])));
        static::assertSame(0, $deleted['remaining']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]));
    }

    public function testDuplicateCopiesTheConfiguratorAndAllVariants(): void
    {
        $id = $this->createArticle('Kopie');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $colour = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Farbe'])));
        $size = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Größe'])));
        $options = [];
        foreach (['Grün', 'Gelb'] as $name) {
            $options[$name] = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups/' . $colour['id'] . '/options', $cookies, $writing, ['name' => $name])))['id'];
        }
        foreach (['S', 'M'] as $name) {
            $options[$name] = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups/' . $size['id'] . '/options', $cookies, $writing, ['name' => $name])))['id'];
        }
        $this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/configurator', $cookies, $writing, [
            'groups' => [
                ['id' => $colour['id'], 'options' => [$options['Grün'], $options['Gelb']]],
                ['id' => $size['id'], 'options' => [$options['S'], $options['M']]],
            ],
            'priceVariations' => [['options' => [$options['Grün']], 'variation' => 2.5, 'isGross' => true]],
        ]));
        $this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge']));
        static::assertSame(4, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]));

        // Data of one variant that the copy must keep
        $list = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $id . '/variants?limit=50', $cookies)));
        $sourceRows = [];
        foreach ($list['data'] as $row) {
            $sourceRows[$row['optionText']] = $row;
        }
        $special = $sourceRows['Gelb M']['id'];
        $this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/variants/' . $special, $cookies, $writing, [
            'inStock' => 11,
            'active' => false,
            'prices' => [
                ['customerGroupKey' => 'EK', 'from' => 1, 'to' => 4, 'price' => 119],
                ['customerGroupKey' => 'EK', 'from' => 5, 'price' => 95.2],
            ],
        ]));
        $this->connection->executeStatement('UPDATE s_articles_attributes SET attr1 = ? WHERE articledetailsID = ?', ['Freitext ' . $this->marker, $special]);

        // An image with a rule for "Gelb", if the demo data has an image
        $mediaId = (int) $this->connection->fetchOne("SELECT id FROM s_media WHERE type = 'IMAGE' AND albumID <> -13 ORDER BY id LIMIT 1");
        if ($mediaId > 0) {
            $images = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $id . '/images', $cookies)));
            $this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, [
                'changed' => $images['changed'] ?? null,
                'images' => [['mediaId' => $mediaId, 'main' => true, 'mappings' => [[$options['Gelb']]]]],
            ]));
        }

        $copy = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/' . $id . '/duplicate', $cookies, $writing, ['number' => $this->marker . '-Kopie2'])));
        static::assertTrue($copy['configurator']);
        $source = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $id . '/configurator', $cookies)));
        $target = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $copy['id'] . '/configurator', $cookies)));
        static::assertNotSame($source['set']['id'], $target['set']['id'], 'own set for the copy');
        static::assertFalse((bool) $this->connection->fetchOne('SELECT public FROM s_article_configurator_sets WHERE id = ?', [$target['set']['id']]));
        static::assertSame($source['groups'], $target['groups']);
        static::assertCount(1, $target['priceVariations']);
        static::assertSame(4, $target['variantCount'], 'all variants are copied (decided 19.12.2026)');

        $copied = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $copy['id'] . '/variants?limit=50', $cookies)));
        $targetRows = [];
        foreach ($copied['data'] as $row) {
            $targetRows[$row['optionText']] = $row;
        }
        static::assertEqualsCanonicalizing(array_keys($sourceRows), array_keys($targetRows), 'same combinations');
        static::assertTrue($targetRows[array_key_first(array_filter($sourceRows, static fn (array $row): bool => $row['mainVariant']))]['mainVariant'], 'same main variant');
        foreach ($targetRows as $text => $row) {
            static::assertStringStartsWith($this->marker . '-Kopie2', $row['number'], $text);
        }
        $copiedSpecial = $targetRows['Gelb M']['id'];
        static::assertSame($this->marker . '-Kopie2' . substr($sourceRows['Gelb M']['number'], \strlen($this->marker . '-Kopie')), $targetRows['Gelb M']['number'], 'number with the suffix of the source');
        $detail = $this->decode($this->expect(200, $this->request('GET', '/v1/articles/' . $copy['id'] . '/variants/' . $copiedSpecial, $cookies)));
        static::assertSame(11, $detail['inStock']);
        static::assertFalse($detail['active']);
        static::assertCount(2, $detail['prices']);
        static::assertSame(
            'Freitext ' . $this->marker,
            $this->connection->fetchOne('SELECT attr1 FROM s_articles_attributes WHERE articledetailsID = ?', [$copiedSpecial]),
            'free text fields of the variant'
        );
        static::assertSame(
            (float) $this->connection->fetchOne("SELECT price FROM s_articles_prices WHERE articledetailsID = ? AND pricegroup = 'EK' AND `from` = 1", [$sourceRows['Grün S']['id']]),
            (float) $this->connection->fetchOne("SELECT price FROM s_articles_prices WHERE articledetailsID = ? AND pricegroup = 'EK' AND `from` = 1", [$targetRows['Grün S']['id']]),
            'prices with the surcharge of the source'
        );
        if ($mediaId > 0) {
            static::assertSame(1, (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM s_article_img_mappings mp INNER JOIN s_articles_img i ON i.id = mp.image_id WHERE i.articleID = ?',
                [$copy['id']]
            ), 'rule of the image copied');
            static::assertSame(2, (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM s_articles_img WHERE parent_id IS NOT NULL AND article_detail_id IN (SELECT id FROM s_articles_details WHERE articleID = ?)',
                [$copy['id']]
            ), 'variant images of "Gelb S" and "Gelb M"');
        }
        static::assertSame(4, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]), 'the source keeps its variants');
    }

    public function testGeneratingFiresTheFilterEventOfTheExtJsModule(): void
    {
        $id = $this->createArticle('Ereignis');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        $group = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker . ' Farbe'])));
        $optionIds = [];
        foreach (['Rot', 'Blau', 'Weiß'] as $name) {
            $optionIds[] = $this->decode($this->expect(201, $this->request('POST', '/v1/articles/configurator/groups/' . $group['id'] . '/options', $cookies, $writing, ['name' => $name])))['id'];
        }
        $this->expect(200, $this->request('PUT', '/v1/articles/' . $id . '/configurator', $cookies, $writing, [
            'groups' => [['id' => $group['id'], 'options' => $optionIds]],
        ]));

        $calls = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$calls): array {
            $data = $args->getReturn();
            static::assertIsArray($data);
            $calls[] = ['existentDetailModel' => $args->get('existentDetailModel'), 'subject' => $args->get('subject')];
            if (!$args->get('existentDetailModel')) {
                $data['ean'] = 'plugin';
            }

            return $data;
        };
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $events->addListener(ArticleVariantController::FILTER_EVENT, $listener);
        try {
            $result = $this->decode($this->expect(200, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge'])));
        } finally {
            foreach ($events->getListeners(ArticleVariantController::FILTER_EVENT) as $handler) {
                if ($handler->getListener() === $listener) {
                    $events->removeListener($handler);
                }
            }
        }

        static::assertCount(3, $calls, 'once per variant, also for the main variant');
        static::assertSame([true, false, false], array_column($calls, 'existentDetailModel'));
        static::assertInstanceOf(ArticleVariantController::class, $calls[0]['subject']);
        static::assertCount(2, $result['created']);
        static::assertSame(
            ['plugin', 'plugin'],
            array_map('strval', $this->connection->fetchFirstColumn('SELECT ean FROM s_articles_details WHERE id IN (?, ?) ORDER BY id', $result['created'])),
            'the returned data is saved'
        );
    }

    public function testPrivileges(): void
    {
        $id = $this->createArticle('Rechte');
        $this->createUser($this->marker . 'r', $this->roleWith(['article' => ['read']]));
        // The ACL is loaded once per container; the new role is only known after a reset (as in ArticleDetailApiTest)
        $this->getContainer()->reset('acl');
        $csrf = $this->login($this->marker . 'r', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/variants', $cookies)->getStatusCode());
        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/configurator', $cookies)->getStatusCode());
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/' . $id . '/configurator', $cookies))['canSave']);
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/configurator', $cookies, $writing, ['type' => 0])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/' . $id . '/variants/generate', $cookies, $writing, ['mode' => 'merge'])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/' . $id . '/variants/delete', $cookies, $writing, ['scope' => 'all'])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/configurator/groups', $cookies, $writing, ['name' => $this->marker])->getStatusCode());
    }

    private function expect(int $status, Response $response): Response
    {
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());

        return $response;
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
            'name' => 'n5_article_variant_role_' . bin2hex(random_bytes(4)),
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
