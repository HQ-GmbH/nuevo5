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

use Nuevo5\AdminApi\Controller\ArticleMassEditController;
use Nuevo5\Components\Datev\DatevRuns;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Privileges of the user, shops, categories, media and progress of runs, as all modules use them
 * (docs/admin-api/core.md, shops.md, categories.md, media.md, background-runs.md).
 */
class SharedListsApiTest extends TestCase
{
    use AdminApiRequestTrait;

    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            $this->getContainer()->get('shopware_media.media_service')->delete($file);
        }
        parent::tearDown();
    }

    public function testPrivilegesOfTheUser(): void
    {
        $this->loginWith([['article', 'save'], ['article', 'read'], ['mediamanager', 'read']]);
        static::assertSame(['article' => ['read', 'save'], 'mediamanager' => ['read']], $this->call(200, 'GET', '/v1/me')['privileges']);

        $this->loginWith([]);
        static::assertStringContainsString('"privileges":{}', (string) $this->send('GET', '/v1/me')->getContent());

        $this->loginAsAdministrator();
        $all = $this->call(200, 'GET', '/v1/me')['privileges'];
        static::assertCount((int) $this->connection->fetchOne('SELECT COUNT(DISTINCT resourceID) FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources r ON r.id = p.resourceID'), $all);
        static::assertSame(['delete', 'read'], $all['notification']);
    }

    public function testShops(): void
    {
        $this->loginWith([]);
        $shops = $this->call(200, 'GET', '/v1/shops')['data'];
        static::assertSame(['id', 'name', 'default', 'active', 'mainId', 'fallbackId', 'locale', 'localeName', 'currency', 'categoryId', 'position'], array_keys($shops[0]));
        static::assertSame([1, true, null], [$shops[0]['id'], $shops[0]['default'], $shops[0]['mainId']]);
        static::assertCount((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_shops'), $shops);
        static::assertSame(401, $this->send('GET', '/v1/shops', null, [], [], false)->getStatusCode());
        $this->call(400, 'GET', '/v1/shops?active=1');
    }

    public function testCategories(): void
    {
        $this->loginWith([['category', 'read']]);
        $root = $this->call(200, 'GET', '/v1/categories/tree');
        static::assertSame(['parent', 'items', 'total', 'offset', 'limit'], array_keys($root));
        static::assertSame(['id', 'name', 'active', 'blog', 'childCount'], array_keys($root['items'][0]));
        $this->call(404, 'GET', '/v1/categories/tree?parent=987654');

        $leaf = $this->connection->fetchAssociative("SELECT id, description, path FROM s_categories WHERE path LIKE '%|%|%|' ORDER BY id LIMIT 1");
        static::assertIsArray($leaf);
        $found = $this->call(200, 'GET', '/v1/categories/search?q=' . urlencode((string) $leaf['description']))['items'];
        static::assertContains((int) $leaf['id'], array_column($found, 'id'));
        $item = $this->call(200, 'GET', '/v1/categories/search?ids[]=' . $leaf['id'])['items'][0];
        static::assertSame(array_reverse(array_map(intval(...), explode('|', trim((string) $leaf['path'], '|')))), $item['pathIds']);
        static::assertCount(\count($item['pathIds']), $item['path']);
        $this->call(400, 'GET', '/v1/categories/search');
        $this->call(400, 'GET', '/v1/categories/search?q=a&ids[]=1');

        $blog = $this->call(200, 'GET', '/v1/categories/search?q=e&blog=1')['items'];
        static::assertSame([true], array_values(array_unique(array_column($blog, 'blog'))) ?: [true]);

        $this->loginWith([['article', 'read']]);
        $this->call(403, 'GET', '/v1/categories/tree');
        static::assertSame($root, $this->call(200, 'GET', '/v1/articles/category-tree'));
    }

    public function testMediaListAndResolve(): void
    {
        $this->loginWith([['mediamanager', 'read']]);
        $page = $this->call(200, 'GET', '/v1/media?limit=5&filter[type][eq]=IMAGE&sort=name');
        static::assertCount(5, $page['data']);
        $medium = $page['data'][0];
        static::assertEqualsCanonicalizing(['mediaId', 'name', 'description', 'extension', 'type', 'fileSize', 'width', 'height', 'albumId', 'album', 'created', 'url', 'path', 'previewPath', 'file'], array_keys($medium));
        static::assertSame('date', array_column($this->call(200, 'GET', '/v1/media/schema')['columns'], 'type', 'name')['created']);
        $this->call(200, 'GET', '/v1/media?filter[created][gte]=2010-01-01&filter[created][lt]=2030-01-01&q=a');
        $this->call(400, 'GET', '/v1/media?filter[created][gte]=gestern');

        $resolved = $this->call(200, 'GET', '/v1/media/resolve?paths[]=' . urlencode($medium['file']) . '&paths[]=media/image/fehlt.png&paths[]=' . urlencode('https://example.com/a.png'));
        static::assertSame([$medium['file'], $medium['mediaId']], [$resolved['data'][0]['key'], $resolved['data'][0]['media']['mediaId']]);
        static::assertSame(['media/image/fehlt.png', 'https://example.com/a.png'], $resolved['missing']);
        // The same path on another server is another file, the address on this server is the medium
        $foreign = ['https://fremd.example/' . $medium['file'], '//fremd.example/' . $medium['file'], 'https:/fremd.example/' . $medium['file']];
        $answer = $this->call(200, 'GET', '/v1/media/resolve?' . http_build_query(['paths' => [...$foreign, $medium['url']]]));
        static::assertSame($foreign, $answer['missing']);
        static::assertSame([$medium['mediaId']], array_column(array_column($answer['data'], 'media'), 'mediaId'));
        static::assertSame([987654], $this->call(200, 'GET', '/v1/media/resolve?ids[]=' . $medium['mediaId'] . '&ids[]=987654')['missing']);
        $this->call(400, 'GET', '/v1/media/resolve');

        $albums = $this->call(200, 'GET', '/v1/media/albums')['data'];
        static::assertSame(['id', 'name', 'parentId', 'position', 'icon', 'mediaCount', 'trash', 'children'], array_keys($albums[0]));

        // The trash only on request
        $this->connection->update('s_media', ['albumID' => -13], ['id' => (int) $medium['mediaId']]);
        static::assertSame(0, $this->call(200, 'GET', '/v1/media?filter[mediaId][eq]=' . $medium['mediaId'])['meta']['total']);
        static::assertSame(1, $this->call(200, 'GET', '/v1/media?filter[albumId][eq]=-13&filter[mediaId][eq]=' . $medium['mediaId'])['meta']['total']);

        $this->loginWith([['article', 'read']]);
        $this->call(403, 'GET', '/v1/media');
    }

    public function testUpload(): void
    {
        $this->loginWith([['mediamanager', 'read']]);
        static::assertSame(403, $this->upload('a.png', base64_decode(self::PIXEL, true) ?: '')[0]);

        $this->loginWith([['mediamanager', 'upload']]);
        [$status, $medium] = $this->upload('n5_f3_' . bin2hex(random_bytes(3)) . '.png', base64_decode(self::PIXEL, true) ?: '', ['accept' => 'image', 'albumId' => '-1']);
        static::assertSame(201, $status, (string) json_encode($medium));
        $this->files[] = $medium['file'];
        static::assertSame(['IMAGE', -1, 1], [$medium['type'], $medium['albumId'], $medium['width']]);

        static::assertSame([422, 'albumId', 'invalid'], $this->uploadError('b.png', self::PIXEL, ['albumId' => '-13']));
        static::assertSame([422, 'albumId', 'not_found'], $this->uploadError('b.png', self::PIXEL, ['albumId' => '987654']));
        static::assertSame([422, 'accept', 'option'], $this->uploadError('b.png', self::PIXEL, ['accept' => 'pdf']));
        static::assertSame([422, 'file', 'extension'], $this->uploadError('b.php', base64_encode('<?php echo 1;')));
        static::assertSame([422, 'file', 'not_image'], $this->uploadError('b.pdf', base64_encode('%PDF-1.4'), ['accept' => 'image']));
        static::assertSame(400, $this->send('POST', '/v1/media', null, ['accept' => 'any'])->getStatusCode());
    }

    public function testProgressOfRuns(): void
    {
        $runs = [];
        foreach (['mass_edit' => 'restoring', 'import' => 'checking', 'export' => 'done'] as $type => $status) {
            $this->connection->insert(ArticleMassEditController::RUNS, ['type' => $type, 'user_name' => 'Geheim', 'created_at' => '2026-12-21 10:15:00', 'finished_at' => $status === 'done' ? '2026-12-21 10:20:00' : null, 'status' => $status, 'background' => 1, 'source' => '{}', 'operations' => '[]', 'total' => 4]);
            $runs[$type] = (int) $this->connection->lastInsertId();
            foreach ([1, 1, 3, 0] as $position => $state) {
                $this->insertItem($runs[$type], $position, $state);
            }
        }
        $this->loginWith([['articlelist', 'read'], ['articlelist', 'import'], ['articlelist', 'export']]);

        $run = $this->call(200, 'GET', '/v1/background-runs/mass_edit/' . $runs['mass_edit']);
        static::assertSame(['type', 'id', 'status', 'done', 'total', 'background', 'backgroundError', 'finished', 'result', 'startedAt', 'finishedAt'], array_keys($run));
        static::assertSame([1, 3, false, true, '2026-12-21 10:15:00', null], [$run['done'], $run['total'], $run['finished'], $run['background'], $run['startedAt'], $run['finishedAt']]);
        static::assertStringNotContainsString('Geheim', (string) json_encode($run));
        $import = $this->call(200, 'GET', '/v1/background-runs/import/' . $runs['import']);
        static::assertSame([0, 4, false], [$import['done'], $import['total'], $import['finished']]);
        $export = $this->call(200, 'GET', '/v1/background-runs/export/' . $runs['export']);
        static::assertSame([2, 4, true, null], [$export['done'], $export['total'], $export['finished'], $export['result']]);

        $this->call(404, 'GET', '/v1/background-runs/import/' . $runs['export']);
        $this->call(404, 'GET', '/v1/background-runs/nix/1');
        $this->call(403, 'GET', '/v1/background-runs/datev/1');
        $this->call(200, 'GET', '/v1/background-runs/status');
        $this->loginWith([['datev', 'read']]);
        $this->call(403, 'GET', '/v1/background-runs/import/' . $runs['import']);
        $this->call(404, 'GET', '/v1/background-runs/datev/' . ((int) $this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM ' . DatevRuns::RUNS) + 1));
    }

    private function insertItem(int $runId, int $position, int $state): void
    {
        $item = ['run_id' => $runId, 'state' => $state];
        foreach ($this->connection->fetchAllAssociative('SHOW COLUMNS FROM ' . ArticleMassEditController::ITEMS) as $column) {
            if (!isset($item[(string) $column['Field']]) && $column['Null'] === 'NO' && $column['Default'] === null && $column['Extra'] === '') {
                $item[(string) $column['Field']] = str_contains((string) $column['Type'], 'int') ? $position + 1 : '';
            }
        }

        $this->connection->executeStatement(
            sprintf('INSERT INTO %s (`%s`) VALUES (%s)', ArticleMassEditController::ITEMS, implode('`, `', array_keys($item)), implode(', ', array_fill(0, \count($item), '?'))),
            array_values($item)
        );
    }

    /**
     * @param array<string, string> $form
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function upload(string $name, string $content, array $form = []): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($path, $content);
        try {
            $response = $this->send('POST', '/v1/media', null, $form, ['file' => new UploadedFile($path, $name, null, null, true)]);

            return [$response->getStatusCode(), $this->decoded($response)];
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @param array<string, string> $form
     *
     * @return array{0: int, 1: mixed, 2: mixed}
     */
    private function uploadError(string $name, string $content, array $form = []): array
    {
        [$status, $problem] = $this->upload($name, base64_decode($content, true) ?: '', $form);

        return [$status, $problem['errors'][0]['field'] ?? $problem, $problem['errors'][0]['code'] ?? null];
    }
}
