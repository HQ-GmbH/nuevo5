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

use ArrayObject;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\GarbageCollectorFactory;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Models\Media\Media;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Media manager: albums, media, trash and above all the clean-up of unused media, which must not take a medium that is
 * used somewhere.
 */
class MediaApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private Connection $connection;

    /**
     * Files the transaction does not roll back.
     *
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    protected function tearDown(): void
    {
        $service = $this->getContainer()->get(MediaServiceInterface::class);
        foreach ($this->files as $file) {
            $path = pathinfo($file);
            foreach ([$file, ($path['dirname'] ?? '') . '/thumbnail/' . $path['filename'] . '_140x140.' . ($path['extension'] ?? ''), ($path['dirname'] ?? '') . '/thumbnail/' . $path['filename'] . '_140x140.jpg'] as $name) {
                if ($service->has($name)) {
                    $service->delete($name);
                }
            }
        }
        $this->files = [];
        parent::tearDown();
    }

    public function testPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('media');

        // Each privilege opens only its own actions
        $this->signInWithPrivileges(['mediamanager' => ['read', 'update']]);
        $this->requestJson(403, 'POST', '/v1/media/trash', ['mediaIds' => [1]]);
        $this->requestJson(403, 'POST', '/v1/media/cleanup-runs', ['type' => 'cleanup']);
        $this->requestJson(403, 'POST', '/v1/media/albums', ['name' => 'x']);
        // The trash cannot be reached with the privilege for moving
        $this->requestJson(422, 'POST', '/v1/media/move', ['mediaIds' => [1], 'albumId' => -13]);
    }

    public function testAlbums(): void
    {
        $this->signIn();
        $parent = $this->requestJson(201, 'POST', '/v1/media/albums', [
            'name' => ' Lookbook ', 'createThumbnails' => true, 'thumbnailSizes' => [['width' => 200, 'height' => 300]], 'thumbnailQuality' => 80, 'garbageCollectable' => false,
        ]);
        static::assertSame(['Lookbook', false, [['width' => 200, 'height' => 300]], 80, 70], [$parent['name'], $parent['system'], $parent['thumbnailSizes'], $parent['thumbnailQuality'], $parent['thumbnailHighDpiQuality']]);

        // A sub album takes over the settings
        $child = $this->requestJson(201, 'POST', '/v1/media/albums', ['name' => 'Sommer', 'parentId' => $parent['id']]);
        static::assertSame([$parent['id'], true, false, 80], [$child['parentId'], $child['createThumbnails'], $child['garbageCollectable'], $child['thumbnailQuality']]);

        $errors = $this->requestJson(422, 'POST', '/v1/media/albums', ['name' => ' ', 'thumbnailSizes' => [['width' => 0, 'height' => 1]], 'thumbnailQuality' => 101, 'parentId' => -13, 'foo' => 1])['errors'];
        static::assertEqualsCanonicalizing(['parentId' => 'invalid', 'name' => 'required', 'thumbnailSizes' => 'invalid', 'thumbnailQuality' => 'max', 'foo' => 'unknown'], array_column($errors, 'code', 'field'));

        $changed = $this->requestJson(200, 'PUT', '/v1/media/albums/' . $child['id'], ['changed' => $child['changed'], 'name' => 'Winter']);
        static::assertSame(['Winter', [['width' => 200, 'height' => 300]]], [$changed['name'], $changed['thumbnailSizes']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/media/albums/' . $child['id'], ['changed' => $child['changed'], 'name' => 'Herbst'])['code']);

        // Not below itself; to the front of the top level
        static::assertSame('cycle', $this->requestJson(422, 'PUT', '/v1/media/albums/' . $parent['id'] . '/position', ['parentId' => $child['id']])['errors'][0]['code']);
        $this->requestJson(204, 'PUT', '/v1/media/albums/' . $child['id'] . '/position', ['parentId' => null, 'previousId' => null]);
        static::assertSame($child['id'], $this->requestJson(200, 'GET', '/v1/media/albums')['data'][0]['id']);

        static::assertSame('system_album', $this->requestJson(409, 'DELETE', '/v1/media/albums/-1')['code']);
        $mediaId = $this->medium('n5-album-test', (int) $child['id']);
        static::assertSame('has_media', $this->requestJson(409, 'DELETE', '/v1/media/albums/' . $child['id'])['code']);
        $this->requestJson(204, 'DELETE', '/v1/media/albums/' . $child['id'] . '?force=1');
        static::assertSame(-10, $this->albumOf($mediaId));
        $this->requestJson(404, 'GET', '/v1/media/albums/' . $child['id']);
    }

    public function testChangeReplaceAndDownload(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/media/options');
        static::assertGreaterThan(0, $options['maxUploadBytes']);

        $id = (int) $this->upload('/v1/media', 201, 'n5 Mein Bild.png', (string) base64_decode(self::PIXEL, true))['mediaId'];
        $detail = $this->requestJson(200, 'GET', '/v1/media/' . $id);
        $this->files[] = $detail['media']['file'];
        static::assertSame('n5-Mein-Bild', $detail['media']['name']);

        // Name and description; the file is renamed
        $changed = $this->requestJson(200, 'PUT', '/v1/media/' . $id, ['changed' => $detail['changed'], 'name' => 'n5 Strandtuch rot', 'description' => 'Rotes Strandtuch']);
        $this->files[] = $changed['media']['file'];
        static::assertSame(['n5-Strandtuch-rot', 'Rotes Strandtuch', 'media/image/n5-Strandtuch-rot.png'], [$changed['media']['name'], $changed['media']['description'], $changed['media']['file']]);
        $service = $this->getContainer()->get(MediaServiceInterface::class);
        static::assertTrue($service->has('media/image/n5-Strandtuch-rot.png'));
        static::assertFalse($service->has('media/image/n5-Mein-Bild.png'));
        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/media?q=' . urlencode('Rotes Strandtuch'))['meta']['total'], 'the search finds the description');
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/media/' . $id, ['changed' => $detail['changed'], 'description' => 'x'])['code']);

        // Only another case of the letters is no duplicate of itself
        $changed = $this->requestJson(200, 'PUT', '/v1/media/' . $id, ['changed' => $changed['changed'], 'name' => 'n5-strandtuch-rot']);
        $this->files[] = 'media/image/n5-strandtuch-rot.png';
        static::assertTrue($service->has('media/image/n5-strandtuch-rot.png'));
        $changed = $this->requestJson(200, 'PUT', '/v1/media/' . $id, ['changed' => $changed['changed'], 'name' => 'n5-Strandtuch-rot']);

        // In use: a new name has to be confirmed, a new description not
        $this->connection->insert('s_cms_static', ['description' => 'n5', 'html' => '<img src="{media path=\'media/image/n5-Strandtuch-rot.png\'}">', '`grouping`' => '', 'position' => 0, 'link' => '', 'target' => '', 'tpl1variable' => '', 'tpl1path' => '', 'tpl2variable' => '', 'tpl2path' => '', 'tpl3variable' => '', 'tpl3path' => '', 'page_title' => '', 'meta_keywords' => '', 'meta_description' => '']);
        $problem = $this->requestJson(409, 'PUT', '/v1/media/' . $id, ['changed' => $changed['changed'], 'name' => 'n5-anders']);
        static::assertSame(['in_use', ['shop-page']], [$problem['code'], array_column($problem['usages'], 'type')]);
        static::assertTrue($service->has('media/image/n5-Strandtuch-rot.png'));
        // The description is on pages of the shop as alternative text
        $cleared = $this->countClearedCaches();
        $this->requestJson(200, 'PUT', '/v1/media/' . $id, ['changed' => $changed['changed'], 'description' => 'Neu']);
        static::assertCount(1, $cleared);
        $this->requestJson(200, 'POST', '/v1/media/move', ['mediaIds' => [$id], 'albumId' => -1]);
        static::assertCount(2, $cleared, 'the thumbnails of the old album are deleted');
        $this->requestJson(200, 'POST', '/v1/media/move', ['mediaIds' => [$id], 'albumId' => -1]);
        static::assertCount(2, $cleared, 'nothing changed');
        $changed = $this->requestJson(200, 'GET', '/v1/media/' . $id);

        // Same kind of file only; the content has to fit
        $form = ['changed' => $changed['changed']];
        static::assertSame('media_type', $this->upload('/v1/media/' . $id . '/file', 422, 'a.pdf', '%PDF-1.4', $form)['errors'][0]['code']);
        static::assertSame('content_type', $this->upload('/v1/media/' . $id . '/file', 422, 'a.png', '<?php echo 1;', $form)['errors'][0]['code']);
        static::assertSame('extension', $this->upload('/v1/media/' . $id . '/file', 422, 'a.php', 'x', $form)['errors'][0]['code']);
        $jpeg = (string) file_get_contents(__DIR__ . '/../Components/Api/fixtures/test-bild.jpg');
        static::assertSame('in_use', $this->upload('/v1/media/' . $id . '/file', 409, 'a.jpg', $jpeg, $form)['code']);
        $replaced = $this->upload('/v1/media/' . $id . '/file', 200, 'a.jpg', $jpeg, $form + ['acceptUsages' => '1']);
        $this->files[] = $replaced['media']['file'];
        static::assertSame(['media/image/n5-Strandtuch-rot.jpg', \strlen($jpeg)], [$replaced['media']['file'], $replaced['media']['fileSize']]);
        static::assertFalse($service->has('media/image/n5-Strandtuch-rot.png'));

        $response = $this->request('GET', '/v1/media/' . $id . '/download');
        static::assertSame(200, $response->getStatusCode());
        static::assertStringContainsString('attachment; filename=n5-Strandtuch-rot.jpg', (string) $response->headers->get('Content-Disposition'));
        static::assertSame('application/octet-stream', $response->headers->get('Content-Type'));
    }

    public function testSvgWithScriptIsRefused(): void
    {
        $this->signIn();
        static::assertSame('active_content', $this->upload('/v1/media', 422, 'n5.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')['errors'][0]['code']);
        $medium = $this->upload('/v1/media', 201, 'n5-ok.svg', '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0h9v9z"/></svg>');
        $this->files[] = $medium['file'];
        static::assertSame('VECTOR', $medium['type']);
    }

    public function testMoveAndTrash(): void
    {
        $this->signIn();
        $free = $this->medium('n5-frei');
        $used = $this->medium('n5-benutzt');
        $this->connection->executeStatement("UPDATE s_articles SET description_long = CONCAT(COALESCE(description_long, ''), '<img src=\"media/pdf/n5-benutzt.pdf\">') ORDER BY id LIMIT 1");

        // One is used: nothing is moved before the answer
        $answer = $this->requestJson(200, 'POST', '/v1/media/trash', ['mediaIds' => [$free, $used]]);
        static::assertSame([[], [$used]], [$answer['moved'], array_column($answer['used'], 'mediaId')]);
        static::assertSame([-10, -10], [$this->albumOf($free), $this->albumOf($used)]);
        $answer = $this->requestJson(200, 'POST', '/v1/media/trash', ['mediaIds' => [$free, $used], 'used' => 'skip']);
        static::assertSame([$free], $answer['moved']);
        static::assertSame([-13, -10], [$this->albumOf($free), $this->albumOf($used)]);
        static::assertSame([$used], $this->requestJson(200, 'POST', '/v1/media/trash', ['mediaIds' => [$used], 'used' => 'include'])['moved']);

        // Back from the trash
        $answer = $this->requestJson(200, 'POST', '/v1/media/move', ['mediaIds' => [$free, 987654321], 'albumId' => -6]);
        static::assertSame([[$free], [['mediaId' => 987654321, 'code' => 'not_found']]], [$answer['moved'], $answer['failed']]);
        static::assertSame(-6, $this->albumOf($free));
    }

    /**
     * One medium per place, each only used there.
     */
    public function testCleanupFindsEveryUse(): void
    {
        $this->signIn();
        $albumId = $this->collectableAlbum();
        $unused = $this->medium('n5-ungenutzt', $albumId);
        $expected = [];
        foreach ($this->places() as $name => $use) {
            $mediaId = $this->medium('n5-use-' . $name, $albumId);
            $use($mediaId, 'media/pdf/n5-use-' . $name . '.pdf');
            $expected[$mediaId] = $name;
        }
        $odd = $this->medium('n5 mit Leerzeichen', $albumId);
        $recent = $this->medium('n5-neu', $albumId, date('Y-m-d'));

        $run = $this->requestJson(201, 'POST', '/v1/media/cleanup-runs', ['type' => 'cleanup', 'albumIds' => [$albumId]]);
        static::assertSame('searching', $run['status']);
        static::assertSame('run_open', $this->requestJson(409, 'POST', '/v1/media/cleanup-runs', ['type' => 'trash'])['code']);
        $this->work((int) $run['id'], 'checked');

        $items = $this->requestJson(200, 'GET', '/v1/media/cleanup-runs/' . $run['id'] . '/items?limit=200')['data'];
        $states = array_column($items, 'state', 'mediaId');
        foreach ($expected as $mediaId => $name) {
            static::assertSame('used', $states[$mediaId], $name);
        }
        static::assertSame(['unused', 'unsure', 'recent'], [$states[$unused], $states[$odd], $states[$recent]]);
        static::assertSame([$unused], array_keys(array_filter(array_column($items, 'selected', 'mediaId'))));
        static::assertSame($albumId, $this->albumOf($unused), 'nothing is moved before the confirmation');
        static::assertSame('checked', $this->requestJson(200, 'GET', '/v1/background-runs/media/' . $run['id'])['status']);
    }

    public function testCleanupMovesOnlyAfterConfirmationAndCanBeUndone(): void
    {
        $this->signIn();
        $albumId = $this->collectableAlbum();
        [$first, $second, $third] = [$this->medium('n5-a', $albumId), $this->medium('n5-b', $albumId), $this->medium('n5-c', $albumId)];
        $id = (int) $this->requestJson(201, 'POST', '/v1/media/cleanup-runs', ['type' => 'cleanup', 'albumIds' => [$albumId]])['id'];
        $this->work($id, 'checked');

        // One is left out, one is used between the search and the confirmation
        static::assertSame(2, $this->requestJson(200, 'PUT', '/v1/media/cleanup-runs/' . $id . '/selection', ['mediaIds' => [$third], 'selected' => false])['counts']['selected']);
        $this->connection->executeStatement("UPDATE s_core_config_mails SET contentHTML = '<img src=\"media/pdf/n5-b.pdf\">' ORDER BY id LIMIT 1");
        $this->requestJson(200, 'POST', '/v1/media/cleanup-runs/' . $id . '/apply');
        $this->work($id, 'done');
        static::assertSame([-13, $albumId, $albumId], [$this->albumOf($first), $this->albumOf($second), $this->albumOf($third)]);
        $run = $this->requestJson(200, 'GET', '/v1/media/cleanup-runs/' . $id);
        static::assertSame([1, 1, true], [$run['counts']['results']['done'], $run['counts']['results']['used'], $run['undoable']]);

        $this->requestJson(200, 'POST', '/v1/media/cleanup-runs/' . $id . '/undo');
        $this->work($id, 'undone');
        static::assertSame($albumId, $this->albumOf($first));
        static::assertSame('closed', $this->requestJson(409, 'POST', '/v1/media/cleanup-runs/' . $id . '/apply')['code']);
    }

    public function testEmptyTrashKeepsUsedMedia(): void
    {
        $this->signIn();
        $free = $this->medium('n5-weg', -13);
        $used = $this->medium('n5-bleibt', -13);
        $forced = $this->medium('n5-trotzdem', -13);
        $this->connection->executeStatement("UPDATE s_articles SET description_long = '<img src=\"media/pdf/n5-bleibt.pdf\"><img src=\"media/pdf/n5-trotzdem.pdf\">' ORDER BY id LIMIT 1");

        $id = (int) $this->requestJson(201, 'POST', '/v1/media/cleanup-runs', ['type' => 'trash', 'mediaIds' => [$free, $used, $forced]])['id'];
        $this->work($id, 'checked');
        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/media/cleanup-runs/' . $id)['counts']['selected']);
        $this->requestJson(200, 'PUT', '/v1/media/cleanup-runs/' . $id . '/selection', ['mediaIds' => [$forced], 'selected' => true]);
        $this->requestJson(200, 'POST', '/v1/media/cleanup-runs/' . $id . '/apply');
        $this->work($id, 'done');

        static::assertSame([null, -13, null], [$this->albumOf($free), $this->albumOf($used), $this->albumOf($forced)]);
        $items = $this->requestJson(200, 'GET', '/v1/media/cleanup-runs/' . $id . '/items?result=done')['data'];
        static::assertSame([[$forced, null], [$free, null]], array_map(static fn (array $item): array => [$item['mediaId'], $item['media']], $items));
        static::assertSame('not_undoable', $this->requestJson(409, 'POST', '/v1/media/cleanup-runs/' . $id . '/undo')['code']);
    }

    public function testCancelledRunDeletesNothing(): void
    {
        $this->signIn();
        $free = $this->medium('n5-weg', -13);
        $id = (int) $this->requestJson(201, 'POST', '/v1/media/cleanup-runs', ['type' => 'trash', 'mediaIds' => [$free]])['id'];
        $this->work($id, 'checked');
        $this->requestJson(200, 'POST', '/v1/media/cleanup-runs/' . $id . '/apply');
        static::assertSame('cancelled', $this->requestJson(200, 'POST', '/v1/media/cleanup-runs/' . $id . '/cancel')['status']);
        $this->work($id, 'cancelled');
        static::assertSame(-13, $this->albumOf($free));
    }

    public function testThumbnailRun(): void
    {
        $this->signIn();
        $album = $this->requestJson(201, 'POST', '/v1/media/albums', ['name' => 'n5']);
        static::assertSame('no_sizes', $this->requestJson(422, 'POST', '/v1/media/thumbnail-runs', ['albumId' => $album['id']])['errors'][0]['code']);
        $this->requestJson(200, 'PUT', '/v1/media/albums/' . $album['id'], ['changed' => $album['changed'], 'createThumbnails' => true, 'thumbnailSizes' => [['width' => 33, 'height' => 44]]]);
        $medium = $this->upload('/v1/media', 201, 'n5-vorschau.png', (string) base64_decode(self::PIXEL, true), ['albumId' => (string) $album['id']]);
        $this->files[] = $medium['file'];
        array_push($this->files, 'media/image/thumbnail/n5-vorschau_33x44.png', 'media/image/thumbnail/n5-vorschau_33x44.jpg');
        $service = $this->getContainer()->get(MediaServiceInterface::class);
        $service->delete('media/image/thumbnail/n5-vorschau_33x44.png');
        // The file is missing: listed as failed, the run goes on
        $this->connection->insert('s_media', ['albumID' => (int) $album['id'], 'name' => 'n5-fehlt', 'description' => '', 'path' => 'media/image/n5-fehlt.png', 'type' => 'IMAGE', 'extension' => 'png', 'file_size' => 1, 'userID' => 1, 'created' => '2020-01-01']);

        $id = (int) $this->requestJson(201, 'POST', '/v1/media/thumbnail-runs', ['albumId' => $album['id']])['id'];
        $this->work($id, 'done');
        static::assertTrue($service->has('media/image/thumbnail/n5-vorschau_33x44.png'));
        $run = $this->requestJson(200, 'GET', '/v1/media/thumbnail-runs')['data'][0];
        static::assertSame([$id, 2, 2, 1], [$run['id'], $run['done'], $run['total'], $run['counts']['results']['failed']]);
        static::assertStringEndsWith('n5-vorschau_33x44.png', $this->requestJson(200, 'GET', '/v1/media/' . $medium['mediaId'])['thumbnails'][0]['url']);
    }

    /**
     * The console command uses the same search.
     */
    public function testCleanupOfTheCoreUsesTheSearch(): void
    {
        $albumId = $this->collectableAlbum();
        $unused = $this->medium('n5-ungenutzt', $albumId);
        $odd = $this->medium('n5 mit Leerzeichen', $albumId);
        $used = $this->medium('n5-notiz', $albumId);
        // A place no position knows
        $this->connection->insert('s_plugin_widgets_notes', ['userID' => 1, 'notes' => 'siehe media/pdf/n5-notiz.pdf']);
        // JSON can hold an emoji in any column
        $this->connection->insert('s_emotion_element_value', ['emotionID' => 0, 'elementID' => 0, 'componentID' => 0, 'fieldID' => 0, 'value' => json_encode([['path' => 'media/image/n5😀.jpg']], JSON_THROW_ON_ERROR)]);

        $this->getContainer()->get(GarbageCollectorFactory::class)->factory()->run();

        static::assertSame([-13, $albumId, $albumId], [$this->albumOf($unused), $this->albumOf($odd), $this->albumOf($used)]);
    }

    /**
     * Places in which a medium can be used, by a name for the file.
     *
     * @return array<string, callable(int, string): mixed>
     */
    private function places(): array
    {
        $db = $this->connection;
        $first = static fn (string $table): int => (int) $db->fetchOne('SELECT MIN(id) FROM ' . $table);
        $text = static fn (string $table, string $column, string $format = '<a href="{media path=\'%s\'}">x</a>'): callable => static fn (int $id, string $path): int|string => $db->executeStatement(
            'UPDATE ' . $table . ' SET ' . $column . ' = ? WHERE id = ?',
            [sprintf($format, $path), $first($table)]
        );
        $translation = static fn (string $type, callable $data): callable => static fn (int $id, string $path): int|string => $db->insert('s_core_translations', ['objecttype' => $type, 'objectdata' => serialize($data($id, $path)), 'objectkey' => 987654, 'objectlanguage' => '2', 'dirty' => 1]);

        return [
            'product-text' => $text('s_articles', 'description_long'),
            'free-text' => $text('s_articles_attributes', 'attr1', '%s'),
            'category-text' => $text('s_categories', 'cmstext'),
            'category-image' => static fn (int $id): int|string => $db->executeStatement('UPDATE s_categories SET mediaID = ? WHERE id = ?', [$id, $first('s_categories')]),
            'manufacturer' => $text('s_articles_supplier', 'img', '%s'),
            'manufacturer-text' => $text('s_articles_supplier', 'description'),
            'mail' => $text('s_core_config_mails', 'contentHTML', '<img src="https://shop.example/%s">'),
            'snippet' => $text('s_core_snippets', 'value'),
            'option' => static fn (int $id): int|string => $db->executeStatement('UPDATE s_article_configurator_options SET media_id = ? WHERE id = ?', [$id, $first('s_article_configurator_options')]),
            'translation-text' => $translation('article', static fn (int $id, string $path): array => ['txtlangbeschreibung' => '<img src="' . $path . '">']),
            'translation-category' => $translation('category', static fn (int $id): array => ['imagePath' => (string) $id]),
            'emotion' => static fn (int $id, string $path): int|string => $db->insert('s_emotion_element_value', ['emotionID' => 1, 'elementID' => 1, 'componentID' => 1, 'fieldID' => 1, 'value' => (string) json_encode([['settings' => ['deep' => ['mediaId' => $id]]]])]),
            'emotion-field' => function (int $id): int|string {
                $fieldId = $this->mediaField();

                return $this->connection->insert('s_emotion_element_value', ['emotionID' => 1, 'elementID' => 1, 'componentID' => 1, 'fieldID' => $fieldId, 'value' => (string) $id]);
            },
            'translation-emotion-field' => function (int $id): int|string {
                $this->mediaField('n5_picture');

                return $this->connection->insert('s_core_translations', ['objecttype' => 'emotionElement', 'objectdata' => serialize(['n5_picture' => (string) $id]), 'objectkey' => 987655, 'objectlanguage' => '2', 'dirty' => 1]);
            },
            'setting-id' => static function (int $id) use ($db, $first): int|string {
                $db->insert('s_core_config_elements', ['form_id' => $first('s_core_config_forms'), 'name' => 'n5picture', 'type' => 'mediaselection', 'required' => 0, 'position' => 0, 'scope' => 0]);

                return $db->insert('s_core_config_values', ['element_id' => (int) $db->lastInsertId(), 'shop_id' => 1, 'value' => serialize((string) $id)]);
            },
            'free-text-selection' => static function (int $id) use ($db, $first): int|string {
                $db->delete('s_attribute_configuration', ['table_name' => 's_articles_attributes', 'column_name' => 'attr2']);
                $db->insert('s_attribute_configuration', ['table_name' => 's_articles_attributes', 'column_name' => 'attr2', 'column_type' => 'single_selection', 'position' => 0, 'translatable' => 0, 'display_in_backend' => 1, 'custom' => 0, 'entity' => Media::class]);

                return $db->executeStatement('UPDATE s_articles_attributes SET attr2 = ? WHERE id = ?', [(string) $id, $first('s_articles_attributes')]);
            },
            'setting' => static fn (int $id, string $path): int|string => $db->insert('s_core_config_values', ['element_id' => 1, 'shop_id' => 987, 'value' => serialize(['logo' => $path])]),
        ];
    }

    /**
     * Field of a shopping world element of a plugin that stores the id of the medium.
     */
    private function mediaField(string $name = 'picture'): int
    {
        $this->connection->insert('s_library_component_field', [
            'componentID' => 1, 'name' => $name, 'x_type' => 'mediafield', 'value_type' => '', 'field_label' => '', 'support_text' => '', 'help_title' => '', 'help_text' => '',
            'store' => '', 'display_field' => '', 'value_field' => 'id', 'default_value' => '', 'allow_blank' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Counts how often the HTTP cache is cleared from now on.
     *
     * @return ArrayObject<int, true>
     */
    private function countClearedCaches(): ArrayObject
    {
        /** @var ArrayObject<int, true> $cleared */
        $cleared = new ArrayObject();
        $this->getContainer()->get('events')->addListener('Shopware_Plugins_HttpCache_ClearCache', static function () use ($cleared): void {
            $cleared->append(true);
        });

        return $cleared;
    }

    private function collectableAlbum(): int
    {
        $this->connection->insert('s_media_album', ['name' => 'n5', 'position' => 0, 'garbage_collectable' => 1]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Only the database row of a PDF, there is no file.
     */
    private function medium(string $name, int $albumId = -10, string $created = '2020-01-01'): int
    {
        $this->connection->insert('s_media', ['albumID' => $albumId, 'name' => $name, 'description' => '', 'path' => 'media/pdf/' . $name . '.pdf', 'type' => 'PDF', 'extension' => 'pdf', 'file_size' => 10, 'userID' => 1, 'created' => $created]);

        return (int) $this->connection->lastInsertId();
    }

    private function albumOf(int $mediaId): ?int
    {
        $album = $this->connection->fetchOne('SELECT albumID FROM s_media WHERE id = ?', [$mediaId]);

        return $album === false ? null : (int) $album;
    }

    private function work(int $runId, string $until): void
    {
        $result = $this->getContainer()->get(BackgroundRuns::class)->work(60.0, BackgroundRuns::VIA_CONSOLE);
        static::assertFalse($result['busy']);
        $run = $this->connection->fetchAssociative('SELECT status, background_error FROM s_nuevo5_media_runs WHERE id = ?', [$runId]);
        static::assertSame(['status' => $until, 'background_error' => null], $run);
    }

    /**
     * @param array<string, string> $form
     *
     * @return array<string, mixed>
     */
    private function upload(string $path, int $status, string $name, string $content, array $form = []): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($file, $content);
        try {
            $request = $this->createRequest('POST', $path, server: ['CONTENT_TYPE' => 'multipart/form-data']);
            $request->request->replace($form);
            $request->files->set('file', new UploadedFile($file, $name, null, null, true));
            $response = $this->send($request);
            static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
            $data = json_decode((string) $response->getContent(), true);
            static::assertIsArray($data);

            return $data;
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}
