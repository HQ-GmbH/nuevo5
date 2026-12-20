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
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Properties (C3c7), cross-selling, links and downloads (C3c8) and legal information (C3c9) of the article page
 * through the Admin API (docs/admin-api/README.md, "Artikel").
 */
class ArticleTabsApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    /**
     * Stored paths of uploaded files, removed after the test.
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
        $this->marker = 'n5t' . bin2hex(random_bytes(4));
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

    public function testPropertiesAreAssignedAndCreated(): void
    {
        $id = $this->createArticle('Eigenschaft');
        $this->connection->insert('s_filter', ['name' => $this->marker . ' Set', 'position' => 0, 'comparable' => 1, 'sortmode' => 0]);
        $groupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_options', ['name' => $this->marker . ' Farbe', 'filterable' => 1]);
        $colorId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_options', ['name' => $this->marker . ' Material', 'filterable' => 1]);
        $materialId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_options', ['name' => $this->marker . ' Fremd', 'filterable' => 1]);
        $foreignId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_relations', ['groupID' => $groupId, 'optionID' => $materialId, 'position' => 2]);
        $this->connection->insert('s_filter_relations', ['groupID' => $groupId, 'optionID' => $colorId, 'position' => 1]);
        $this->connection->insert('s_filter_values', ['optionID' => $colorId, 'value' => 'rot', 'position' => 0]);
        $redId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_filter_values', ['optionID' => $colorId, 'value' => 'blau', 'position' => 1]);
        $this->connection->insert('s_filter_values', ['optionID' => $foreignId, 'value' => 'x', 'position' => 0]);
        $foreignValueId = (int) $this->connection->lastInsertId();

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $groups = $this->decode($this->request('GET', '/v1/articles/property-groups', $cookies))['groups'];
        $group = array_values(array_filter($groups, static fn (array $item): bool => $item['id'] === $groupId))[0] ?? null;
        static::assertIsArray($group);
        static::assertSame([$colorId, $materialId], array_column($group['options'], 'id'), 'properties in the order of the group');

        $values = $this->decode($this->request('GET', '/v1/articles/property-values?optionId=' . $colorId . '&groupId=' . $groupId, $cookies));
        static::assertSame(['blau', 'rot'], array_column($values['data'], 'value'), 'alphanumeric sort mode');
        static::assertSame(['rot'], array_column($this->decode($this->request('GET', '/v1/articles/property-values?optionId=' . $colorId . '&q=ro', $cookies))['data'], 'value'));

        // A time of the change in the past, so that the new one differs
        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2020-01-01 00:00:00' WHERE id = ?", [$id]);
        $properties = $this->decode($this->request('GET', '/v1/articles/' . $id . '/properties', $cookies));
        static::assertNull($properties['groupId']);
        static::assertSame([], $properties['values']);

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/properties', $cookies, $writing, [
            'changed' => $properties['changed'],
            'groupId' => $groupId,
            'values' => [['optionId' => $foreignId, 'id' => $foreignValueId], ['optionId' => $materialId, 'id' => $redId]],
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'values.0.optionId', 'code' => 'not_in_group'], $errors);
        static::assertContains(['field' => 'values.1.id', 'code' => 'not_found'], $errors, 'a value of another property');

        $response = $this->request('PUT', '/v1/articles/' . $id . '/properties', $cookies, $writing, [
            'changed' => $properties['changed'],
            'groupId' => $groupId,
            'values' => [['optionId' => $colorId, 'id' => $redId], ['optionId' => $materialId, 'value' => $this->marker . ' Wolle']],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame($groupId, $saved['groupId']);
        static::assertSame(['rot', $this->marker . ' Wolle'], array_column($saved['values'], 'value'));
        static::assertSame($groupId, (int) $this->connection->fetchOne('SELECT filtergroupID FROM s_articles WHERE id = ?', [$id]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_values WHERE optionID = ? AND value = ?', [$materialId, $this->marker . ' Wolle']), 'the new value was created');
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_articles WHERE articleID = ?', [$id]));
        static::assertNotSame($properties['changed'], $saved['changed'], 'saving sets the time of the change');

        $stale = $this->request('PUT', '/v1/articles/' . $id . '/properties', $cookies, $writing, ['changed' => '2000-01-01 00:00:00', 'groupId' => null]);
        static::assertSame(409, $stale->getStatusCode());
        static::assertSame('changed', $this->decode($stale)['code']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/properties', $cookies, $writing, ['changed' => $saved['changed'], 'groupId' => null, 'values' => []]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertNull($this->decode($response)['groupId']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_filter_articles WHERE articleID = ?', [$id]));
    }

    public function testCrossSellingLinksAndDownloads(): void
    {
        $id = $this->createArticle('Haupt');
        $accessoryId = $this->createArticle('Zubehoer');
        $similarId = $this->createArticle('Aehnlich');
        $this->connection->insert('s_product_streams', ['name' => $this->marker . ' Stream', 'type' => 2, 'description' => 'Test']);
        $streamId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_media', [
            'albumID' => -6, 'name' => $this->marker . '-anleitung', 'description' => '', 'path' => 'media/pdf/' . $this->marker . '-anleitung.pdf',
            'type' => 'PDF', 'extension' => 'pdf', 'file_size' => 1000, 'userID' => 0, 'created' => date('Y-m-d'),
        ]);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $search = $this->decode($this->request('GET', '/v1/articles/' . $id . '/cross-selling/article-options?q=' . $this->marker, $cookies))['data'];
        static::assertEqualsCanonicalizing([$accessoryId, $similarId], array_column($search, 'id'), 'without the article itself');
        static::assertSame([$streamId], array_column($this->decode($this->request('GET', '/v1/articles/cross-selling/stream-options?q=' . $this->marker, $cookies))['data'], 'id'));
        // The media endpoint of the images (C3c5) with type=any also lists other files than images
        static::assertSame(0, $this->decode($this->request('GET', '/v1/articles/media?q=' . $this->marker, $cookies))['meta']['total']);
        $media = $this->decode($this->request('GET', '/v1/articles/media?type=any&q=' . $this->marker, $cookies));
        static::assertSame(1, $media['meta']['total']);
        static::assertSame('media/pdf/' . $this->marker . '-anleitung.pdf', $media['data'][0]['file']);

        $current = $this->decode($this->request('GET', '/v1/articles/' . $id . '/cross-selling', $cookies));
        static::assertSame([], $current['accessories']);
        static::assertTrue($current['canSave']);

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/cross-selling', $cookies, $writing, [
            'changed' => $current['changed'],
            'accessories' => [['id' => $id]],
            'links' => [['name' => 'Böse', 'link' => 'javascript:alert(1)']],
            'downloads' => [['name' => 'Fremd', 'file' => 'media/pdf/gibt-es-nicht.pdf']],
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'accessories.0.id', 'code' => 'self'], $errors);
        static::assertContains(['field' => 'links.0.link', 'code' => 'web_link'], $errors);
        static::assertContains(['field' => 'downloads.0.file', 'code' => 'not_found'], $errors, 'only files of the media manager');

        $response = $this->request('PUT', '/v1/articles/' . $id . '/cross-selling', $cookies, $writing, [
            'changed' => $current['changed'],
            'accessories' => [['id' => $accessoryId, 'mutual' => true]],
            'similar' => [['id' => $similarId]],
            'streams' => [['id' => $streamId]],
            'links' => [['name' => 'Hersteller', 'link' => 'https://example.org/produkt', 'newWindow' => true]],
            'downloads' => [['name' => '', 'file' => 'media/pdf/' . $this->marker . '-anleitung.pdf']],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame([$accessoryId], array_column($saved['accessories'], 'id'));
        static::assertTrue($saved['accessories'][0]['mutual']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_relationships WHERE articleID = ? AND relatedarticle = ?', [$accessoryId, (string) $id]), 'assigned back');
        static::assertSame([$similarId], array_column($saved['similar'], 'id'));
        static::assertFalse($saved['similar'][0]['mutual']);
        static::assertSame([$streamId], array_column($saved['streams'], 'id'));
        static::assertSame('https://example.org/produkt', $saved['links'][0]['link']);
        static::assertTrue($saved['links'][0]['newWindow']);
        static::assertSame('_blank', $this->connection->fetchOne('SELECT target FROM s_articles_information WHERE articleID = ?', [$id]));
        static::assertCount(1, $saved['downloads'], 'the new download is stored');
        static::assertSame($this->marker . '-anleitung', $saved['downloads'][0]['name'], 'without a name the name of the file');

        // Keep link and download (by id), remove the assignment back and the stream
        $response = $this->request('PUT', '/v1/articles/' . $id . '/cross-selling', $cookies, $writing, [
            'changed' => $saved['changed'],
            'accessories' => [['id' => $accessoryId, 'mutual' => false]],
            'streams' => [],
            'links' => [['id' => $saved['links'][0]['id'], 'name' => 'Hersteller', 'link' => 'https://example.org/neu', 'newWindow' => false]],
            'downloads' => [
                ['id' => $saved['downloads'][0]['id'], 'name' => 'Anleitung', 'file' => $saved['downloads'][0]['file']],
                ['name' => '', 'file' => 'media/pdf/' . $this->marker . '-anleitung.pdf'],
            ],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $changed = $this->decode($response);
        static::assertFalse($changed['accessories'][0]['mutual']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_relationships WHERE articleID = ? AND relatedarticle = ?', [$accessoryId, (string) $id]));
        static::assertSame([], $changed['streams']);
        static::assertSame([$similarId], array_column($changed['similar'], 'id'), 'parts not sent stay');
        static::assertSame($saved['links'][0]['id'], $changed['links'][0]['id']);
        static::assertSame('_parent', $this->connection->fetchOne('SELECT target FROM s_articles_information WHERE articleID = ?', [$id]));
        static::assertSame($saved['downloads'][0]['id'], $changed['downloads'][0]['id'], 'the stored download is kept');
        static::assertSame('Anleitung', $changed['downloads'][0]['name']);
        static::assertCount(2, $changed['downloads'], 'a new download next to a kept one is stored');
        static::assertSame($this->marker . '-anleitung', $changed['downloads'][1]['name']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/cross-selling', $cookies, $writing, ['changed' => $changed['changed'], 'links' => [], 'downloads' => []]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_downloads WHERE articleID = ?', [$id]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_information WHERE articleID = ?', [$id]));
    }

    public function testDownloadsAreUploadedWithTheChecksOfTheMediaManager(): void
    {
        $csrf = $this->login();
        $cookies = $this->sessionCookie();

        $pdf = sys_get_temp_dir() . '/' . $this->marker . '-anleitung.pdf';
        file_put_contents($pdf, "%PDF-1.4\n%%EOF\n");
        $response = $this->upload($pdf, $this->marker . '.pdf', 'download', $cookies, $csrf);
        static::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $media = $this->decode($response);
        $row = $this->connection->fetchAssociative('SELECT albumID, type, path FROM s_media WHERE id = ?', [$media['mediaId']]);
        static::assertIsArray($row);
        $this->files[] = (string) $row['path'];
        static::assertSame(-6, (int) $row['albumID'], 'album "Dateien"');
        static::assertSame($row['path'], $media['file']);

        $pdfAgain = sys_get_temp_dir() . '/' . $this->marker . '-again.pdf';
        file_put_contents($pdfAgain, "%PDF-1.4\n%%EOF\n");
        $response = $this->upload($pdfAgain, $this->marker . '-2.pdf', 'image', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode(), 'article images stay images only');
        static::assertSame([['field' => 'file', 'code' => 'not_image']], $this->decode($response)['errors']);

        $php = sys_get_temp_dir() . '/' . $this->marker . '-x.php';
        file_put_contents($php, '<?php echo 1;');
        $response = $this->upload($php, 'anleitung.php', 'download', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode());
        static::assertSame([['field' => 'file', 'code' => 'extension']], $this->decode($response)['errors']);

        static::assertSame(422, $this->upload($pdfAgain, 'x.pdf', 'other', $cookies, $csrf)->getStatusCode());

        // The content must fit the extension (decided 19.12.2026)
        $fake = sys_get_temp_dir() . '/' . $this->marker . '-fake.pdf';
        file_put_contents($fake, '<html><body>keine PDF</body></html>');
        $response = $this->upload($fake, $this->marker . '-fake.pdf', 'download', $cookies, $csrf);
        static::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame([['field' => 'file', 'code' => 'content_type']], $this->decode($response)['errors']);
    }

    public function testLegalInformation(): void
    {
        $id = $this->createArticle('Recht');
        $this->connection->insert('s_media', [
            'albumID' => -1, 'name' => $this->marker . '-label', 'description' => '', 'path' => 'media/image/' . $this->marker . '-label.png',
            'type' => 'IMAGE', 'extension' => 'png', 'file_size' => 1000, 'userID' => 0, 'created' => date('Y-m-d'),
        ]);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $legal = $this->decode($this->request('GET', '/v1/articles/' . $id . '/legal', $cookies));
        static::assertSame($this->marker . ' Hersteller', $legal['manufacturer']['name']);
        static::assertSame(['address', 'email'], $legal['missing'], 'same check as the GPSR overview');
        static::assertNull($legal['values']['warnings']);

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/legal', $cookies, $writing, [
            'changed' => $legal['changed'],
            'guaranteeYears' => '5 Jahre',
            'guaranteeLabel' => 'media/image/gibt-es-nicht.png',
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'guaranteeYears', 'code' => 'years_format'], $errors);
        static::assertContains(['field' => 'guaranteeLabel', 'code' => 'not_found'], $errors);

        // Decided 19.12.2026: a guarantee of two years or less is saved, with a warning
        $warned = $this->request('PUT', '/v1/articles/' . $id . '/legal', $cookies, $writing, ['changed' => $legal['changed'], 'guaranteeYears' => '2']);
        static::assertSame(200, $warned->getStatusCode(), (string) $warned->getContent());
        $warnedData = $this->decode($warned);
        static::assertSame('2', $warnedData['values']['guaranteeYears']);
        static::assertSame([['field' => 'guaranteeYears', 'code' => 'years_min']], $warnedData['warnings']);
        $legal['changed'] = $warnedData['changed'];

        $response = $this->request('PUT', '/v1/articles/' . $id . '/legal', $cookies, $writing, [
            'changed' => $legal['changed'],
            'identifier' => 'Typ ' . $this->marker,
            'warnings' => "Nicht für Kinder unter 3 Jahren.\nVerschluckbare Kleinteile.",
            'guaranteeYears' => '5',
            'guaranteeLabel' => 'media/image/' . $this->marker . '-label.png',
            'perishableNotice' => 'Reduziert wegen kurzer Haltbarkeit',
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame('Reduziert wegen kurzer Haltbarkeit', $saved['values']['perishableNotice']);
        static::assertIsBool($saved['settings']['lowestPriceActive']);
        static::assertSame('Typ ' . $this->marker, $saved['values']['identifier']);
        static::assertSame('5', $saved['values']['guaranteeYears']);
        static::assertSame([], $saved['hints']);
        static::assertSame([], $saved['warnings']);
        static::assertSame(['address', 'email'], $saved['missing'], 'missing details do not block saving');
        $variantId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);
        static::assertSame(
            "Nicht für Kinder unter 3 Jahren.\nVerschluckbare Kleinteile.",
            $this->connection->fetchOne('SELECT nuevo5_gpsr_warnings FROM s_articles_attributes WHERE articledetailsID = ?', [$variantId]),
            'stored in the attribute the shop reads'
        );
        static::assertSame(
            'Reduziert wegen kurzer Haltbarkeit',
            $this->connection->fetchOne('SELECT nuevo5_perishable_notice FROM s_articles_attributes WHERE articledetailsID = ?', [$variantId])
        );

        $response = $this->request('PUT', '/v1/articles/' . $id . '/legal', $cookies, $writing, ['changed' => $saved['changed'], 'guaranteeYears' => null]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(['label_without_years'], $this->decode($response)['hints']);
    }

    public function testPrivilegesOfTheExtJsModule(): void
    {
        $id = $this->createArticle('Rechte');
        $this->createUser('n5_article_tabs_reader', $this->roleWith(['article' => ['read']]));
        $this->getContainer()->reset('acl');

        $csrf = $this->login('n5_article_tabs_reader', 'secret-password-1');
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];
        static::assertFalse($this->decode($this->request('GET', '/v1/articles/' . $id . '/properties', $cookies))['canSave']);
        $crossSelling = $this->decode($this->request('GET', '/v1/articles/' . $id . '/cross-selling', $cookies));
        static::assertFalse($crossSelling['canSave']);
        static::assertFalse($crossSelling['canSearchMedia']);
        static::assertSame(200, $this->request('GET', '/v1/articles/' . $id . '/legal', $cookies)->getStatusCode());
        static::assertSame(403, $this->request('GET', '/v1/articles/media?type=any', $cookies)->getStatusCode(), 'the media manager needs mediamanager/read');
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/properties', $cookies, $writing, ['changed' => null, 'groupId' => null])->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/cross-selling', $cookies, $writing, ['changed' => null, 'links' => []])->getStatusCode());
        static::assertSame(403, $this->request('PUT', '/v1/articles/' . $id . '/legal', $cookies, $writing, ['changed' => null, 'identifier' => 'x'])->getStatusCode());
        static::assertSame(403, $this->request('POST', '/v1/articles/media', $cookies, $writing, [])->getStatusCode(), 'uploading needs mediamanager/upload');
    }

    /**
     * @param array<string, string> $cookies
     */
    private function upload(string $path, string $clientName, string $purpose, array $cookies, string $csrf): Response
    {
        $request = Request::create(
            '/admin-api/v1/articles/media',
            'POST',
            ['purpose' => $purpose],
            $cookies,
            ['file' => new UploadedFile($path, $clientName, null, null, true)],
            ['HTTP_X_CSRF_TOKEN' => $csrf, 'HTTP_ORIGIN' => 'http://localhost', 'CONTENT_TYPE' => 'multipart/form-data; boundary=x']
        );

        return $this->handler->handle($request);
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
            'name' => 'n5_article_tabs_role_' . bin2hex(random_bytes(4)),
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
