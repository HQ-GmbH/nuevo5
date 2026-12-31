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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Emotion\EmotionImportRuns;
use Nuevo5\Components\Emotion\AutofillConfig;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Emotion\Preset\EmotionToPresetDataTransformerInterface;
use Shopware\Models\Emotion\Emotion;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Export and import of shopping worlds in the Admin API (docs/admin-api/emotion-transfer.md).
 */
class EmotionTransferApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;
    use EmotionMediaTrait;

    private const PATH = '/v1/emotion-imports';
    private const BANNER = 'emotion-components-banner';
    private const SLIDER = 'emotion-components-banner-slider';
    private const TEXT = 'emotion-components-html-element';
    private const YOUTUBE = 'emotion-components-youtube';

    /**
     * @var list<string>
     */
    private array $files = [];

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get('dbal_connection');
    }

    protected function tearDown(): void
    {
        array_map(static fn (string $file): bool => @unlink($file), $this->files);
        parent::tearDown();
    }

    public function testExportAndImportGiveTheSameWorld(): void
    {
        $this->signIn();
        $config = AutofillConfig::fromArray(['active' => true, 'rows' => 6, 'sources' => [['type' => 'category', 'categoryId' => null, 'sortingId' => null]]]);
        [$id, $elements] = $this->world(['autofill' => $config->toJson(), 'seo_title' => 'SEO', 'cols' => 6]);
        $translation = $this->getContainer()->get('translation');
        $translation->write('2', 'emotion', $id, ['name' => 'World']);
        $translation->write('2', 'emotionElement', $elements[0], ['text' => 'English']);
        $presets = $this->rowCount('s_emotion_presets');

        $response = $this->request('POST', '/v1/emotions/' . $id . '/export', []);
        static::assertSame(200, $response->getStatusCode());
        static::assertSame('application/zip', $response->headers->get('Content-Type'));
        static::assertStringContainsString('N5_Transfer.zip', (string) $response->headers->get('Content-Disposition'));
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $zip = $this->body($response);
        static::assertSame((int) $response->headers->get('Content-Length'), \strlen($zip));
        static::assertSame($presets, $this->rowCount('s_emotion_presets'));
        static::assertSame([], glob($this->getContainer()->getParameter('shopware.app.rootDir') . '/files/downloads/n5-transfer*'));

        $import = $this->upload($this->file($zip));
        static::assertSame(['checked', 'N5 Transfer', 4, 3, true, []], [$import['status'], $import['name'], $import['elementCount'], $import['assetCount'], $import['startable'], $import['components']['missing']]);
        static::assertCount(1, $import['translations']);
        static::assertSame(2, $import['translations'][0]['suggestedShopId']);
        static::assertSame($presets, $this->rowCount('s_emotion_presets'));

        $key = $import['translations'][0]['key'];
        $done = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', ['name' => 'N5 Copy', 'translationShops' => [$key => 2]]);
        static::assertSame(['done', 5, null], [$done['status'], $done['done'], $done['backgroundError']]);
        static::assertSame($presets, $this->rowCount('s_emotion_presets'));
        static::assertNull($this->connection->fetchOne('SELECT directory FROM ' . EmotionImportRuns::TABLE . ' WHERE id = ?', [$import['id']]));

        $before = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $after = $this->requestJson(200, 'GET', '/v1/emotions/' . $done['emotionId']);
        static::assertSame(['N5 Copy', false], [$after['settings']['name'], $after['settings']['active']]);
        $own = array_flip(['name', 'active', 'categoryIds', 'shopIds']);
        static::assertEquals(array_diff_key($before['settings'], $own), array_diff_key($after['settings'], $own));
        static::assertEquals($before['autofill'], $after['autofill']);
        // Values as they are stored; only the paths and ids of the pictures are new ones
        $stored = fn (int $emotionId): array => array_map(
            static fn (array $row): array => ['value' => preg_replace(['~media\\\\?/image\\\\?/(n5[a-z]+)[^"]*~', '~"mediaId":"?[0-9]+"?~'], ['$1', '"mediaId":0'], (string) $row['value'])] + $row,
            $this->connection->fetchAllAssociative(
                'SELECT l.componentID, l.start_row, l.start_col, l.end_row, l.end_col, l.css_class, v.fieldID, v.value FROM s_emotion_element l INNER JOIN s_emotion_element_value v ON v.elementID = l.id WHERE l.emotionID = ? ORDER BY l.id, v.fieldID',
                [$emotionId]
            )
        );
        static::assertEquals($stored($id), $stored($done['emotionId']));
        $views = fn (int $emotionId): array => $this->connection->fetchAllAssociative('SELECT w.alias, w.start_row, w.start_col, w.end_row, w.end_col, w.visible FROM s_emotion_element_viewports w WHERE w.emotionID = ? ORDER BY w.elementID, w.alias', [$emotionId]);
        static::assertEquals($views($id), $views($done['emotionId']));

        static::assertSame(['name' => 'World'], $translation->read(2, 'emotion', $done['emotionId']));
        static::assertSame(['text' => 'English'], $translation->read(2, 'emotionElement', $after['elements'][0]['id']));
        $service = $this->getContainer()->get(MediaServiceInterface::class);
        foreach ($this->connection->fetchFirstColumn("SELECT value FROM s_emotion_element_value WHERE emotionID = ? AND value LIKE 'media/%'", [$done['emotionId']]) as $path) {
            static::assertTrue($service->has((string) $path));
        }
        static::assertSame('closed', $this->requestJson(409, 'POST', self::PATH . '/' . $import['id'] . '/start', ['translationShops' => [$key => null]])['code']);
        $this->requestJson(204, 'DELETE', self::PATH . '/' . $import['id']);
        $this->requestJson(200, 'GET', '/v1/emotions/' . $done['emotionId']);
    }

    public function testClassicModuleReadsTheFile(): void
    {
        $this->signIn();
        [$id] = $this->world([]);
        $file = $this->file($this->body($this->request('POST', '/v1/emotions/' . $id . '/export', [])));
        // it extracts into a directory named after the file without its extension
        rename($file, $file . '.zip');
        $file = $this->files[] = $file . '.zip';
        $importer = $this->getContainer()->get('shopware.emotion.emotion_importer');
        $preset = $importer->import($file);
        try {
            $synchronizer = $this->getContainer()->get('shopware.emotion.preset_data_synchronizer');
            $data = json_decode($preset->getPresetData(), true);
            static::assertCount(4, $data['elements']);
            foreach ($data['elements'] as $element) {
                $synchronizer->importElementAssets($preset, $element['syncKey']);
            }
            $banner = json_decode($preset->getPresetData(), true)['elements'][1]['data'];
            static::assertStringStartsWith('media/', array_column($banner, 'value', 'key')['file']);
        } finally {
            $importer->cleanupImport($file, $preset->getId());
        }
    }

    /**
     * As the Ext JS module wrote it before: no settings for free areas, assets by another key
     */
    public function testFileOfTheClassicModule(): void
    {
        $this->signIn();
        $element = static fn (string $type, int $row, array $data): array => [
            'componentId' => $type, 'startRow' => $row, 'startCol' => 1, 'endRow' => $row, 'endCol' => 4, 'cssClass' => '', 'syncKey' => 'preset-element-' . $row,
            'data' => array_map(static fn (string $key, string $value): array => ['componentId' => $type, 'fieldId' => $key, 'value' => $value, 'key' => $key, 'valueType' => ''], array_keys($data), $data),
            'viewports' => [['alias' => 'xl', 'startRow' => $row, 'startCol' => 1, 'endRow' => $row, 'endCol' => 4, 'visible' => true]],
        ];
        $data = [
            'name' => 'Old', 'showListing' => false, 'templateId' => 77, 'device' => '0,1,2', 'fullscreen' => 0, 'isLandingPage' => false, 'rows' => 3, 'cols' => 4, 'cellSpacing' => 10, 'cellHeight' => 185,
            'articleHeight' => 2, 'mode' => 'masonry', 'listingVisibility' => 'only_start', 'replacement' => null, 'customerStreamIds' => null,
            'elements' => [$element(self::TEXT, 1, ['text' => 'Old']), $element(self::BANNER, 2, ['file' => 'asset-a', 'n5_field' => 'x']), $element(self::BANNER, 3, ['file' => 'asset-b'])],
            'syncData' => ['assets' => ['asset-a' => 'images/a.png', 'asset-b' => 'https://example.org/b.png']],
        ];
        $import = $this->upload($this->package($data, ['images/a.png' => $this->png()]));
        static::assertSame([1, true], [$import['assetCount'], $import['startable']]);
        static::assertEqualsCanonicalizing(['field_missing', 'asset_missing'], array_column($import['warnings'], 'code'));
        $done = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', []);
        static::assertSame(['done', 1], [$done['status'], $done['mediaCount']], (string) $done['backgroundError']);
        $world = $this->requestJson(200, 'GET', '/v1/emotions/' . $done['emotionId']);
        static::assertSame(['Old', 'masonry', 1, [0, 1, 2]], [$world['settings']['name'], $world['settings']['mode'], $world['settings']['templateId'], $world['settings']['devices']]);
        $values = array_column($world['elements'][2]['values'], 'value', 'name');
        static::assertContains($values['file'] ?? null, [null, '']);
    }

    public function testManipulatedFilesLeaveNothing(): void
    {
        $this->signIn();
        $directories = fn (): array => glob($this->getContainer()->getParameter('shopware.plugin_management.directory') . '/emotion-imports/*', \GLOB_ONLYDIR) ?: [];
        $before = [$directories(), $this->rowCount(EmotionImportRuns::TABLE), $this->rowCount('s_media'), $this->rowCount('s_emotion_presets')];
        $world = ['name' => 'N5', 'elements' => []];
        $asset = static fn (string $path): array => $world + ['syncData' => ['assets' => ['a' => $path]]];
        $cases = [
            ['format', $this->zip(['other.json' => '{}'])],
            ['format', $this->zip(['emotion.json' => '{'])],
            ['format', $this->zip(['emotion.json' => '{"presetData":"[]"}'])],
            ['format', $this->zip(['emotion.json' => json_encode(['presetData' => json_encode(['elements' => [['componentId' => self::TEXT]]])])])],
            ['asset_invalid', $this->package($asset('images/a.php'), ['images/a.php' => '<?php echo 1;'])],
            ['asset_invalid', $this->package($asset('images/a.png'), ['images/a.png' => '<?php echo 1;'])],
            ['asset_invalid', $this->package($asset('images/a.svg'), ['images/a.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'])],
        ];
        foreach ($cases as [$code, $file]) {
            static::assertSame([['field' => 'file', 'code' => $code]], $this->upload($file, 422)['errors']);
        }
        foreach ([$this->file('no zip'), $this->zip(['../n5.png' => 'x', 'emotion.json' => '{}'])] as $file) {
            static::assertSame('archive_invalid', $this->upload($file, 422)['code']);
        }
        static::assertSame($before, [$directories(), $this->rowCount(EmotionImportRuns::TABLE), $this->rowCount('s_media'), $this->rowCount('s_emotion_presets')]);
        $this->requestJson(400, 'POST', self::PATH);
    }

    public function testNothingOutsideOfTheFileIsRead(): void
    {
        $this->signIn();
        $element = ['componentId' => self::BANNER, 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'viewports' => [], 'data' => [['key' => 'file', 'value' => 'a', 'valueType' => '']]];
        foreach (['file:///etc/hosts', '/etc/hosts', 'images/../emotion.json', 'images/none.png', 'http://127.0.0.1/a.png'] as $path) {
            $import = $this->upload($this->package(['name' => 'N5', 'elements' => [$element], 'syncData' => ['assets' => ['a' => $path], 'nuevo5Media' => ['b' => $path], 'importedAssets' => ['a' => 1]]]));
            static::assertSame([0, ['asset_missing']], [$import['assetCount'], array_column($import['warnings'], 'code')], $path);
        }
    }

    public function testStartIsChecked(): void
    {
        $this->signIn();
        $element = ['componentId' => self::TEXT, 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'viewports' => [], 'data' => []];
        $translations = [];
        foreach (['Shop A', 'Shop B'] as $shop) {
            $translations[] = ['objecttype' => 'emotion', 'objectdata' => serialize(['name' => $shop]), 'objectkey' => '1', 'locale' => 'en_GB', 'shop' => $shop];
        }
        $import = $this->upload($this->package(['name' => 'N5', 'elements' => [$element]], [], $translations));
        $path = self::PATH . '/' . $import['id'];
        $shopId = $import['shops'][0]['id'];
        $errors = fn (array $body): array => array_column($this->requestJson(422, 'POST', $path . '/start', $body)['errors'], 'code', 'field');
        static::assertSame(['translationShops.t0' => 'required', 'translationShops.t1' => 'required'], $errors([]));
        static::assertSame(['translationShops.t1' => 'duplicate'], $errors(['translationShops' => ['t0' => $shopId, 't1' => $shopId]]));
        static::assertSame(['translationShops.t0' => 'not_found', 'translationShops.t1' => 'type'], $errors(['translationShops' => ['t0' => 987654, 't1' => 'x']]));
        static::assertSame(['active' => 'unknown', 'categoryIds' => 'not_found'], array_diff_key($errors(['active' => true, 'categoryIds' => [987654321], 'translationShops' => ['t0' => null, 't1' => null]]), []));

        $this->connection->executeStatement('UPDATE ' . EmotionImportRuns::TABLE . " SET package = REPLACE(package, '\"requiredPlugins\":[]', '\"requiredPlugins\":[{\"name\":\"N5NotThere\"}]') WHERE id = ?", [$import['id']]);
        static::assertFalse($this->requestJson(200, 'GET', $path)['startable']);
        static::assertSame('plugins_missing', $this->requestJson(409, 'POST', $path . '/start', ['translationShops' => ['t0' => null, 't1' => null]])['code']);
        static::assertSame('checked', $this->requestJson(200, 'GET', $path)['status']);
    }

    public function testOnlyForTheUserWhoUploadedIt(): void
    {
        $this->signIn();
        $path = self::PATH . '/' . $this->upload($this->package(['name' => 'N5', 'elements' => []]))['id'];
        $progress = '/v1/background-runs/' . EmotionImportRuns::TYPE . '/' . basename($path);
        $this->requestJson(200, 'GET', $path);
        static::assertSame((int) basename($path), $this->requestJson(200, 'GET', $progress)['id']);
        $this->signInWithPrivileges(['emotion' => ['read', 'create']]);
        $this->requestJson(404, 'GET', $path);
        $this->requestJson(404, 'GET', $progress);
        $this->requestJson(404, 'POST', $path . '/start', []);
        $this->requestJson(404, 'DELETE', $path);
    }

    public function testListsOwnRunningImports(): void
    {
        $this->signIn();
        static::assertSame([], $this->requestJson(200, 'GET', self::PATH)['data']);
        $id = (int) $this->upload($this->package(['name' => 'N5 running', 'elements' => []]))['id'];
        static::assertSame([], $this->requestJson(200, 'GET', self::PATH)['data'], 'A checked file is not running');
        $this->connection->update(EmotionImportRuns::TABLE, ['status' => EmotionImportRuns::RUNNING], ['id' => $id]);
        $data = $this->requestJson(200, 'GET', self::PATH)['data'];
        static::assertSame([[$id, 'N5 running', 0, 1]], array_map(static fn (array $run): array => [$run['id'], $run['name'], $run['done'], $run['total']], $data));
        $this->signInWithPrivileges(['emotion' => ['read', 'create']]);
        static::assertSame([], $this->requestJson(200, 'GET', self::PATH)['data']);
    }

    public function testFailedImportLeavesNoWorld(): void
    {
        $this->signIn();
        [$id] = $this->world([]);
        $import = $this->upload($this->file($this->body($this->request('POST', '/v1/emotions/' . $id . '/export', []))));
        $worlds = $this->rowCount('s_emotion');
        $presets = $this->rowCount('s_emotion_presets');
        $name = (string) $this->connection->fetchOne('SELECT directory FROM ' . EmotionImportRuns::TABLE . ' WHERE id = ?', [$import['id']]);
        $directory = $this->getContainer()->getParameter('shopware.plugin_management.directory') . '/emotion-imports/' . $name;
        static::assertDirectoryExists($directory);
        // The file of the second element goes missing between check and import
        array_map(unlink(...), glob($directory . '/files/images/n5slide*') ?: []);
        $failed = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', []);
        static::assertSame(['failed', null, 1], [$failed['status'], $failed['emotionId'], $failed['mediaCount']]);
        static::assertNotNull($failed['backgroundError']);
        static::assertSame([$worlds, $presets], [$this->rowCount('s_emotion'), $this->rowCount('s_emotion_presets')]);
        static::assertDirectoryDoesNotExist($directory);
    }

    public function testAShopDeletedInTheMeantimeGetsNothing(): void
    {
        $this->signIn();
        $ids = [];
        foreach (['N5 gone', 'N5 stays'] as $name) {
            $this->connection->executeStatement('INSERT INTO s_core_shops (main_id, name, position, category_id, locale_id, currency_id, customer_group_id, fallback_id, customer_scope, `default`, active) SELECT 1, ?, 9, category_id, locale_id, currency_id, customer_group_id, 2, 0, 0, 1 FROM s_core_shops WHERE id = 2', [$name]);
            $ids[] = (int) $this->connection->lastInsertId();
        }
        [$shopId, $remaining] = $ids;

        [$id] = $this->world(['is_landingpage' => 1]);
        $this->getContainer()->get('translation')->write('2', 'emotion', $id, ['name' => 'World']);
        $import = $this->upload($this->file($this->body($this->request('POST', '/v1/emotions/' . $id . '/export', []))));
        $listener = new class($this->connection, $shopId) {
            public function __construct(private readonly Connection $connection, private readonly int $shopId)
            {
            }

            public function postPersist(): void
            {
                $this->connection->delete('s_core_shops', ['id' => $this->shopId]);
            }
        };
        $events = $this->getContainer()->get('models')->getEventManager();
        $events->addEventListener(['postPersist'], $listener);
        try {
            $body = ['landingPage' => true, 'categoryIds' => [], 'shopIds' => [$shopId, $remaining], 'translationShops' => [$import['translations'][0]['key'] => $shopId]];
            $done = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', $body);
        } finally {
            $events->removeEventListener(['postPersist'], $listener);
        }
        static::assertSame('done', $done['status'], (string) $done['backgroundError']);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ?', [$shopId]));
        static::assertSame([$remaining], $this->requestJson(200, 'GET', '/v1/emotions/' . $done['emotionId'])['settings']['shopIds']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_translations WHERE objectlanguage = ?', [(string) $shopId]));
    }

    /**
     * PHP ended in the same step again and again, e.g. because of the memory: the run may not hold up all others
     */
    public function testStepThatNeverEndsIsGivenUp(): void
    {
        $this->signIn();
        $import = $this->upload($this->package(['name' => 'N5', 'elements' => []]));
        $this->connection->update(EmotionImportRuns::TABLE, ['attempts' => 3], ['id' => (int) $import['id']]);
        $worlds = $this->rowCount('s_emotion');
        $failed = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', []);
        static::assertSame(['failed', 'aborted', false], [$failed['status'], $failed['backgroundError'], $failed['background']]);
        static::assertSame($worlds, $this->rowCount('s_emotion'));
        static::assertSame(0, $this->getContainer()->get(EmotionImportRuns::class)->pendingCount());
    }

    public function testOwnPresetWithTheNameOfAnImport(): void
    {
        $this->signIn();
        $import = $this->upload($this->package(['name' => 'N5', 'elements' => []]));
        $this->connection->insert('s_emotion_presets', ['name' => 'import-' . $import['id'], 'preset_data' => '{}', 'required_plugins' => '[]', 'hidden' => 0]);
        $presets = $this->rowCount('s_emotion_presets');
        static::assertSame('done', $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', [])['status']);
        static::assertSame($presets, $this->rowCount('s_emotion_presets'));
    }

    /**
     * Only slides go with their picture; other lists keep their rows
     */
    public function testRowsOfListsWithoutPicture(): void
    {
        $this->signIn();
        $element = static fn (string $type, string $key, string $value): array => [
            'componentId' => $type, 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'viewports' => [], 'data' => [['key' => $key, 'value' => $value, 'valueType' => 'json']],
        ];
        $rows = '[{"name":"A","path":""},{"name":"B","path":"media\\/image\\/n5-gone.png"}]';
        $import = $this->upload($this->package(['name' => 'N5', 'elements' => [
            $element('emotion-components-manufacturer-slider', 'selected_manufacturers', $rows),
            $element(self::SLIDER, 'banner_slider', $rows),
            $element(self::SLIDER, 'banner_slider', 'null'),
        ]]));
        $done = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', []);
        static::assertSame('done', $done['status'], (string) $done['backgroundError']);
        static::assertSame(
            ['[{"name":"A","path":""},{"name":"B","path":""}]', '[{"name":"A","path":""}]', '[]'],
            $this->connection->fetchFirstColumn('SELECT value FROM s_emotion_element_value WHERE emotionID = ? ORDER BY elementID, id', [$done['emotionId']])
        );
    }

    /**
     * Lists the shop would fail with become empty and lost characters are named, neither ends the import.
     */
    public function testUnreadableListsAndLostCharactersAreNamed(): void
    {
        $this->signIn();
        $element = static fn (string $type, string $key, mixed $value): array => [
            'componentId' => $type, 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'viewports' => [], 'data' => [['key' => $key, 'value' => $value, 'valueType' => '']],
        ];
        $elements = [
            $element(self::SLIDER, 'banner_slider', '{"a":'),
            $element('emotion-components-manufacturer-slider', 'selected_manufacturers', '"text"'),
            $element(self::SLIDER, 'banner_slider', [['path' => '', 'title' => 'Kept']]),
            $element(self::SLIDER, 'banner_slider', '["text"]'),
            $element(self::TEXT, 'text', "Winter \u{1F600}"),
        ];
        $translations = [
            ['objecttype' => 'emotionElement', 'objectkey' => 'elementIndex-4', 'objectdata' => serialize(['text' => "Winter \u{1F600}"]), 'locale' => 'en_GB', 'shop' => 'English'],
        ];
        $import = $this->upload($this->package(['name' => "N5 \u{1F600}", 'seoTitle' => "Title \u{1F600}", 'elements' => $elements], [], $translations));
        $byCode = [];
        foreach ($import['warnings'] as $warning) {
            $byCode[$warning['code']][] = $warning['element'] ?? $warning['names'];
        }
        ksort($byCode);
        static::assertSame('N5', trim((string) $import['name']));
        static::assertSame(['characters_removed' => [['name'], ['seoTitle'], 5, ['English (en_GB)']], 'value_invalid' => [1, 2, 4]], $byCode);

        $done = $this->requestJson(200, 'POST', self::PATH . '/' . $import['id'] . '/start', ['translationShops' => ['t0' => null]]);
        static::assertSame('done', $done['status'], (string) $done['backgroundError']);
        static::assertNotContains(['English (en_GB)'], array_column($done['warnings'], 'names'), 'Only translations that are taken over');
        $values = $this->connection->fetchFirstColumn('SELECT value FROM s_emotion_element_value WHERE emotionID = ? ORDER BY elementID, id', [$done['emotionId']]);
        static::assertSame(['[]', '[]', '[{"path":"","title":"Kept"}]', '[]', 'Winter '], $values);
    }

    public function testCleanup(): void
    {
        $this->signIn();
        $runs = $this->getContainer()->get(EmotionImportRuns::class);
        $id = (int) $this->upload($this->package(['name' => 'N5', 'elements' => []]))['id'];
        $runs->cleanup();
        $this->requestJson(200, 'GET', self::PATH . '/' . $id);
        $this->connection->update(EmotionImportRuns::TABLE, ['created_at' => date('Y-m-d H:i:s', time() - 90000)], ['id' => $id]);
        $runs->cleanup();
        $this->requestJson(404, 'GET', self::PATH . '/' . $id);
    }

    public function testExportNamesMissingPictures(): void
    {
        $this->signIn();
        [$id] = $this->world([]);
        $gone = 'media/image/n5-gone.png';
        $this->element($id, self::BANNER, [9, 1, 9, 4], ['file' => $gone]);
        $path = '/v1/emotions/' . $id . '/export';
        $problem = $this->requestJson(409, 'POST', $path, []);
        static::assertSame(['media_missing', [$gone], 1], [$problem['code'], $problem['media'], $problem['mediaCount']]);
        $zip = $this->body($this->request('POST', $path, ['skipMissing' => true]));
        $import = $this->upload($this->file($zip));
        static::assertSame([5, 3, ['asset_missing']], [$import['elementCount'], $import['assetCount'], array_column($import['warnings'], 'code')]);
        $this->requestJson(400, 'POST', $path, ['skipMissing' => 1]);
        $this->requestJson(404, 'POST', '/v1/emotions/987654321/export', []);
    }

    /**
     * Databases return the rows of a join in any order; elements of the same type still have all fields.
     */
    public function testElementsOfTheSameTypeKeepTheirFields(): void
    {
        [$id] = $this->world([]);
        foreach ([9, 10, 11] as $row) {
            $this->element($id, self::BANNER, [$row, 1, $row, 4], ['link' => 'https://example.org/', 'file' => 'media/image/n5.png'], ['xl' => 1, 'xs' => 0]);
        }
        $names = $this->connection->fetchFirstColumn('SELECT f.name FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = ? ORDER BY f.position, f.id', [self::BANNER]);
        $world = Shopware()->Models()->getRepository(Emotion::class)->getEmotionDetailQuery($id)->getArrayResult()[0];
        $banners = array_values(array_filter($world['elements'], static fn (array $element): bool => $element['component']['xType'] === self::BANNER));
        static::assertCount(4, $banners);
        foreach ($banners as $banner) {
            static::assertSame($names, array_column($banner['component']['fields'], 'name'));
        }

        $preset = json_decode(Shopware()->Container()->get(EmotionToPresetDataTransformerInterface::class)->transform($id)['presetData'], true, 512, \JSON_THROW_ON_ERROR);
        foreach (\array_slice($preset['elements'], -3) as $element) {
            static::assertSame(['link', 'file'], array_column($element['data'], 'key'));
            static::assertSame(['xl', 'xs'], array_column($element['viewports'], 'alias'));
        }
    }

    /**
     * @param array<string, int|string|null> $values
     *
     * @return array{0: int, 1: list<int>}
     */
    private function world(array $values): array
    {
        $id = $this->emotion($values + ['name' => 'N5 Transfer', 'device' => '0,1,2,3,4', 'rows' => 6]);
        $slides = array_map(static fn (string $path, int $position): array => ['position' => $position, 'path' => $path, 'mediaId' => 1, 'link' => '', 'altText' => 'Ä', 'title' => ''], [$this->picture('n5slide')], [0]);

        return [$id, [
            $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => '<p>Äöü "quoted"</p>', 'cms_title' => ''], ['xl' => 1, 'xs' => 0]),
            $this->element($id, self::BANNER, [2, 1, 2, 4], ['file' => $this->picture('n5banner'), 'bannerMapping' => '[]']),
            $this->element($id, self::SLIDER, [3, 1, 3, 4], ['banner_slider' => json_encode($slides, \JSON_THROW_ON_ERROR)]),
            $this->element($id, self::YOUTUBE, [4, 1, 4, 4], ['video_id' => 'abc', 'preview_image' => $this->picture('n5youtube')]),
        ]];
    }

    private function rowCount(string $table): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table);
    }

    private function body(Response $response): string
    {
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    private function file(string $content): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5emotion');
        file_put_contents($file, $content);

        return $this->files[] = $file;
    }

    /**
     * @param array<string, string|false> $entries
     */
    private function zip(array $entries): string
    {
        $file = $this->file('');
        $zip = new ZipArchive();
        static::assertTrue($zip->open($file, ZipArchive::OVERWRITE));
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, (string) $content);
        }
        $zip->close();

        return $file;
    }

    /**
     * @param array<string, mixed>       $data
     * @param array<string, string>      $media
     * @param list<array<string, mixed>> $translations
     */
    private function package(array $data, array $media = [], array $translations = []): string
    {
        return $this->zip(['emotion.json' => json_encode([
            'requiredPlugins' => [],
            'emotionTranslations' => json_encode($translations),
            'presetData' => json_encode($data),
        ])] + $media);
    }

    /**
     * @return array<string, mixed>
     */
    private function upload(string $file, int $status = 201): array
    {
        $request = $this->createRequest('POST', self::PATH, null, true, true, ['CONTENT_TYPE' => 'multipart/form-data']);
        $request->files->set('file', new UploadedFile($file, 'n5.zip', null, null, true));
        $response = $this->send($request);
        static::assertSame($status, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
