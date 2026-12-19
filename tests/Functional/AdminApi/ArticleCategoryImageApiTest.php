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
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Category as CategoryResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Categories and images of the article page (steps C3c4, C3c5) through the Admin API (docs/admin-api/README.md,
 * "Artikel").
 */
class ArticleCategoryImageApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    /**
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
        $this->marker = 'n5i' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        $media = $container->get(MediaServiceInterface::class);
        foreach ($this->files as $path) {
            if ($media->has($path)) {
                $media->delete($path);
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

    public function testCategoriesWithSeoCategoryThroughTheCore(): void
    {
        $id = $this->createArticle('Kategorie');
        $shopCategory = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE id = 1');
        static::assertGreaterThan(1, $shopCategory);
        $first = $this->createCategory('Erste', $shopCategory);
        $second = $this->createCategory('Zweite', $first);
        $elsewhere = $this->createCategory('Anderswo', 1);
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $response = $this->request('GET', '/v1/articles/' . $id . '/categories', $cookies);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $read = $this->decode($response);
        static::assertSame([], $read['categories']);
        static::assertTrue($read['canSave']);
        static::assertContains(1, array_column($read['shops'], 'id'));

        $tree = $this->decode($this->request('GET', '/v1/articles/category-tree?parent=' . $first, $cookies));
        static::assertSame([['id' => $second, 'name' => 'Zweite ' . $this->marker, 'active' => true, 'blog' => false, 'childCount' => 0]], $tree['items']);
        static::assertSame(1, $tree['total']);
        static::assertSame(404, $this->request('GET', '/v1/articles/category-tree?parent=999999999', $cookies)->getStatusCode());

        $found = $this->decode($this->request('GET', '/v1/articles/category-search?q=' . rawurlencode('Zweite ' . $this->marker), $cookies));
        static::assertSame($second, $found['items'][0]['id']);
        static::assertSame([$shopCategory, $first], $found['items'][0]['pathIds']);
        static::assertSame('Erste ' . $this->marker, $found['items'][0]['path'][1]);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/categories', $cookies, $writing, [
            'changed' => $read['changed'],
            'categories' => [$first, $second],
            'seoCategories' => [['shopId' => 1, 'categoryId' => $second]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertEqualsCanonicalizing([$first, $second], array_column($saved['categories'], 'id'));
        static::assertSame([['shopId' => 1, 'categoryId' => $second]], $saved['seoCategories']);
        static::assertNotSame($read['changed'], $saved['changed'], 'saving sets the time of the change');
        static::assertSame(
            1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ?', [$id, $second]),
            'the core denormalizes the assignment'
        );

        // Removing a category removes its denormalized rows and the SEO category of the shop
        $response = $this->request('PUT', '/v1/articles/' . $id . '/categories', $cookies, $writing, [
            'changed' => $saved['changed'],
            'categories' => [$first],
            'seoCategories' => [],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame([$first], array_column($saved['categories'], 'id'));
        static::assertSame([], $saved['seoCategories']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ?', [$id, $second]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_categories_ro WHERE articleID = ? AND categoryID = ?', [$id, $first]));

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/categories', $cookies, $writing, [
            'changed' => $saved['changed'],
            'categories' => [$first, $elsewhere, 999999999],
            'seoCategories' => [['shopId' => 1, 'categoryId' => $elsewhere]],
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'categories.2', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'seoCategories.0.categoryId', 'code' => 'not_in_shop'], $errors);

        $conflict = $this->request('PUT', '/v1/articles/' . $id . '/categories', $cookies, $writing, [
            'changed' => '2001-01-01 00:00:00',
            'categories' => [],
        ]);
        static::assertSame(409, $conflict->getStatusCode());
        static::assertSame('changed', $this->decode($conflict)['code']);
    }

    public function testImagesWithOrderPreviewImageAndAlternativeText(): void
    {
        $id = $this->createArticle('Bild');
        $front = $this->createMedia('vorn');
        $back = $this->createMedia('hinten');
        $vector = $this->createMedia('logo', 'VECTOR', 'svg');
        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $read = $this->decode($this->request('GET', '/v1/articles/' . $id . '/images', $cookies));
        static::assertSame([], $read['images']);
        static::assertSame([], $read['imageWarnings']);
        static::assertFalse($read['configurator']);
        static::assertTrue($read['canUpload']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, [
            'changed' => $read['changed'],
            'images' => [['mediaId' => $front, 'description' => 'Flasche von vorn'], ['mediaId' => $back]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame([$front, $back], array_column($saved['images'], 'mediaId'));
        static::assertSame([true, false], array_column($saved['images'], 'main'), 'without a preview image the first one becomes it');
        static::assertSame('Flasche von vorn', $saved['images'][0]['description']);
        static::assertSame([['imageId' => $saved['images'][1]['id'], 'code' => 'missing_alt']], $saved['imageWarnings'], 'a missing alternative text is a hint, saving works');

        // New order, other preview image, alternative text; then remove the first image
        $response = $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, [
            'changed' => $saved['changed'],
            'images' => [
                ['id' => $saved['images'][1]['id'], 'main' => true, 'description' => 'Flasche von hinten'],
                ['id' => $saved['images'][0]['id'], 'description' => 'Flasche von vorn'],
            ],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $reordered = $this->decode($response);
        static::assertSame([$back, $front], array_column($reordered['images'], 'mediaId'));
        static::assertSame([true, false], array_column($reordered['images'], 'main'));
        static::assertSame([1, 2], array_column($reordered['images'], 'position'));
        static::assertSame([], $reordered['imageWarnings']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, [
            'changed' => $reordered['changed'],
            'images' => [['id' => $reordered['images'][0]['id'], 'main' => true, 'description' => 'Flasche von hinten']],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([$back], array_column($this->decode($response)['images'], 'mediaId'));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media WHERE id = ?', [$front]), 'the medium stays in the media manager');
        $changed = $this->decode($response)['changed'];

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, [
            'changed' => $changed,
            'images' => [['mediaId' => $vector], ['mediaId' => 999999999], ['id' => 999999999], ['mediaId' => $back], ['mediaId' => $front, 'mappings' => [[1]]]],
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'images.0.mediaId', 'code' => 'not_image'], $errors);
        static::assertContains(['field' => 'images.1.mediaId', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'images.2.id', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'images.3.mediaId', 'code' => 'duplicate'], $errors);
        static::assertContains(['field' => 'images.4.mappings', 'code' => 'no_configurator'], $errors);

        $media = $this->decode($this->request('GET', '/v1/articles/media?albumId=-1&q=' . rawurlencode($this->marker), $cookies));
        static::assertEqualsCanonicalizing([$front, $back], array_column($media['data'], 'mediaId'), 'only images, no vector graphics');
        static::assertSame(2, $media['meta']['total']);
    }

    public function testUploadWithTheChecksOfTheMediaManager(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();

        $png = $this->temporaryFile('bild.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
        $response = $this->upload($png, $this->marker . '.png', $cookies, $csrf);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $media = $this->decode($response);
        $row = $this->connection->fetchAssociative('SELECT albumID, type, path FROM s_media WHERE id = ?', [$media['mediaId']]);
        static::assertIsArray($row);
        $this->files[] = (string) $row['path'];
        static::assertSame(-1, (int) $row['albumID'], 'album "Artikel"');
        static::assertSame('IMAGE', $row['type']);

        $svg = $this->temporaryFile('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $response = $this->upload($svg, 'logo.svg', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'file', 'code' => 'not_image']], $this->decode($response)['errors']);

        $php = $this->temporaryFile('x.php', '<?php echo 1;');
        $response = $this->upload($php, 'bild.php', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'file', 'code' => 'extension']], $this->decode($response)['errors']);

        // The content must fit the extension (decided 19.12.2026)
        $html = $this->temporaryFile('seite.jpg', '<html><body><script>alert(1)</script></body></html>');
        $response = $this->upload($html, $this->marker . '-seite.jpg', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([['field' => 'file', 'code' => 'content_type']], $this->decode($response)['errors']);

        $pngAsJpeg = $this->temporaryFile('bild2.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
        $response = $this->upload($pngAsJpeg, $this->marker . '-bild.jpg', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode(), 'a PNG named .jpg');
        static::assertSame([['field' => 'file', 'code' => 'content_type']], $this->decode($response)['errors']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media WHERE name LIKE ?', [$this->marker . '-%']), 'nothing stored');
    }

    public function testPrivilegesOfTheExtJsModuleAndTheMediaManager(): void
    {
        $id = $this->createArticle('Rechte');
        $this->createUser('n5_images_' . $this->marker, $this->roleWith(['article' => ['read']]));
        // The ACL is cached in the container; it must be read again to know the new role
        $this->getContainer()->reset('acl');
        $csrf = $this->login('n5_images_' . $this->marker, 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $images = $this->request('GET', '/v1/articles/' . $id . '/images', $cookies);
        static::assertSame(200, $images->getStatusCode());
        $read = $this->decode($images);
        static::assertFalse($read['canSave']);
        static::assertFalse($read['canUpload']);
        static::assertFalse($read['canSelectMedia']);
        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/categories', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/images', $cookies, $writing, ['changed' => $read['changed'], 'images' => []])->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/categories', $cookies, $writing, ['changed' => $read['changed'], 'categories' => []])->getStatusCode());
        static::assertSame(403, $this->request('GET', '/v1/articles/media', $cookies)->getStatusCode());
    }

    private function createArticle(string $name): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        $id = (int) $resource->create([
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
        // An old time of the change, so that every save visibly sets a new one
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2020-01-01 00:00:00' WHERE id = ?", [$id]);

        return $id;
    }

    private function createCategory(string $name, int $parent): int
    {
        $resource = $this->getContainer()->get('shopware.api.category');
        static::assertInstanceOf(CategoryResource::class, $resource);

        return (int) $resource->create(['name' => $name . ' ' . $this->marker, 'parent' => $parent, 'active' => true])->getId();
    }

    /**
     * A row of the media manager without a file (enough for assigning it to an article).
     */
    private function createMedia(string $name, string $type = 'IMAGE', string $extension = 'jpg'): int
    {
        $this->connection->insert('s_media', [
            'albumID' => -1,
            'name' => $this->marker . '-' . $name,
            'description' => '',
            'path' => 'media/' . strtolower($type) . '/' . $this->marker . '-' . $name . '.' . $extension,
            'type' => $type,
            'extension' => $extension,
            'file_size' => 100,
            'width' => 10,
            'height' => 10,
            'userID' => 0,
            'created' => date('Y-m-d'),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function temporaryFile(string $name, string $content): string
    {
        $path = sys_get_temp_dir() . '/' . $this->marker . '-' . $name;
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * @param array<string, string> $cookies
     */
    private function upload(string $path, string $clientName, array $cookies, string $csrf): Response
    {
        $request = Request::create(
            '/admin-api/v1/articles/media',
            'POST',
            [],
            $cookies,
            ['file' => new UploadedFile($path, $clientName, null, null, true)],
            ['HTTP_X_CSRF_TOKEN' => $csrf, 'HTTP_ORIGIN' => 'http://localhost', 'CONTENT_TYPE' => 'multipart/form-data; boundary=x']
        );

        return $this->handler->handle($request);
    }

    /**
     * A role with exactly the given privileges, e.g. ["article" => ["read"]].
     *
     * @param array<string, list<string>> $privileges
     */
    private function roleWith(array $privileges): int
    {
        $this->connection->insert('s_core_auth_roles', [
            'name' => 'n5_article_images_role_' . bin2hex(random_bytes(4)),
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
