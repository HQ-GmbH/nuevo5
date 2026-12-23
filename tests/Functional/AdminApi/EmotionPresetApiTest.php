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

use Nuevo5\Components\Emotion\AutofillConfig;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Presets of shopping worlds in the Admin API (docs/admin-api/emotion-transfer.md).
 */
class EmotionPresetApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;
    use EmotionMediaTrait;

    private const PATH = '/v1/emotion-presets';
    private const BANNER = 'emotion-components-banner';
    private const TEXT = 'emotion-components-html-element';

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get('dbal_connection');
    }

    public function testRoutesNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('emotion-transfer');
    }

    public function testCreateReadUpdateDelete(): void
    {
        $this->signIn();
        $picture = $this->picture('n5preset');
        $id = $this->world($picture);
        $before = $this->rows($id);
        $created = $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Größe', 'description' => 'Text', 'thumbnail' => $picture, 'source' => ['emotionId' => $id]]);
        static::assertSame(['n5-groesse', 'N5 Größe', 'Text', $picture, true, true, true], [strtolower($created['name']), $created['label'], $created['description'], $created['thumbnailPath'], $created['custom'], $created['usable'], $created['assetsImported']]);
        static::assertNotNull($created['thumbnail']);
        static::assertSame($before, $this->rows($id));
        static::assertSame([['field' => 'label', 'code' => 'exists']], $this->requestJson(422, 'POST', self::PATH, ['label' => 'n5 größe', 'source' => ['emotionId' => $id]])['errors']);

        $path = self::PATH . '/' . $created['id'];
        $found = $this->requestJson(200, 'GET', self::PATH . '?q=n5%20gr%C3%B6&usable=1')['data'];
        static::assertSame([$created['id']], array_column($found, 'id'));
        static::assertSame([], $this->requestJson(200, 'GET', self::PATH . '?q=n5%20gr%C3%B6&usable=0')['data']);

        $body = ['changed' => $created['changed'], 'label' => 'N5 New', 'translations' => [['locale' => 'en_GB', 'label' => 'English', 'description' => '']]];
        $updated = $this->requestJson(200, 'PUT', $path, $body);
        static::assertSame([$created['name'], 'N5 New', 'Text', $picture], [$updated['name'], $updated['label'], $updated['description'], $updated['thumbnailPath']]);
        static::assertSame(['de_DE', 'en_GB'], array_column($updated['translations'], 'locale'));
        $this->requestJson(409, 'PUT', $path, $body);
        // The content is replaced, name and texts stay
        $this->element($id, self::TEXT, [3, 1, 3, 4], ['text' => 'Third']);
        $overwritten = $this->requestJson(200, 'PUT', $path, ['changed' => $updated['changed'], 'source' => ['emotionId' => $id]]);
        static::assertSame([$updated['label'], $updated['translations']], [$overwritten['label'], $overwritten['translations']]);
        static::assertCount(3, $this->requestJson(200, 'GET', $path . '/draft')['elements']);

        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_preset_translations WHERE presetID = ?', [$created['id']]));
    }

    public function testCheckedInput(): void
    {
        $this->signIn();
        $id = $this->emotion([]);
        $errors = $this->requestJson(422, 'POST', self::PATH, ['label' => '', 'thumbnail' => 'media/image/n5-gone.png', 'preview' => 5, 'hidden' => false, 'translations' => [['locale' => 'xx_XX', 'label' => 'A']], 'source' => ['emotionId' => $id]])['errors'];
        static::assertEqualsCanonicalizing(['hidden', 'label', 'translations.0.locale', 'thumbnail', 'preview'], array_column($errors, 'field'));
        foreach ([null, ['emotionId' => 987654321], ['emotionId' => 'x'], ['id' => $id]] as $source) {
            $this->requestJson(422, 'POST', self::PATH, ['label' => 'N5 X', 'source' => $source]);
        }
    }

    public function testPresetsOfPluginsAreProtected(): void
    {
        $this->signIn();
        $id = $this->preset(['custom' => 0, 'name' => 'n5_plugin']);
        static::assertFalse($this->requestJson(200, 'GET', self::PATH . '/' . $id)['editable']);
        static::assertSame('protected', $this->requestJson(409, 'PUT', self::PATH . '/' . $id, ['label' => 'X', 'force' => true])['code']);
        static::assertSame('protected', $this->requestJson(409, 'DELETE', self::PATH . '/' . $id)['code']);
        $hidden = $this->preset(['hidden' => 1, 'name' => 'n5_hidden']);
        $this->requestJson(404, 'GET', self::PATH . '/' . $hidden);
        static::assertNotContains($hidden, array_column($this->requestJson(200, 'GET', self::PATH)['data'], 'id'));
    }

    /**
     * An unchanged draft of the designer gives the same preset as the saved shopping world.
     */
    public function testDraftOfTheDesigner(): void
    {
        $this->signIn();
        $picture = $this->picture('n5draft');
        $id = $this->world($picture);
        $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Saved', 'source' => ['emotionId' => $id]]);
        $world = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $draft = array_intersect_key($world, array_flip(['settings', 'autofill', 'elements']));
        $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Draft', 'source' => ['emotionId' => $id, 'draft' => $draft]]);
        static::assertEquals($this->presetData('n5-saved'), $this->presetData('n5-draft'));

        $before = $this->rows($id);
        $draft['settings']['cols'] = 6;
        $draft['elements'] = \array_slice($world['elements'], 0, 1);
        $changed = $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Changed', 'source' => ['emotionId' => $id, 'draft' => $draft]]);
        static::assertSame($before, $this->rows($id));
        $content = $this->requestJson(200, 'GET', self::PATH . '/' . $changed['id'] . '/draft');
        static::assertSame([6, 1], [$content['settings']['cols'], \count($content['elements'])]);
        $draft['settings']['cols'] = 'many';
        $error = $this->requestJson(422, 'POST', self::PATH, ['label' => 'N5 Wrong', 'source' => ['emotionId' => $id, 'draft' => $draft]])['errors'][0];
        static::assertStringEndsWith('settings.cols', $error['field']);
    }

    public function testUsingAPresetDoesNotChangeIt(): void
    {
        $this->signIn();
        $picture = $this->picture('n5use');
        $source = $this->world($picture, ['customer_stream_ids' => '|1|', 'template_id' => 1]);
        $preset = $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Use', 'source' => ['emotionId' => $source]]);
        $before = $this->connection->fetchAssociative('SELECT * FROM s_emotion_presets WHERE id = ?', [$preset['id']]);
        $draft = $this->requestJson(200, 'GET', self::PATH . '/' . $preset['id'] . '/draft');
        static::assertContains('reference_removed', array_column($draft['warnings'], 'code'));
        static::assertSame([$picture], array_keys($draft['media']));
        $categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent > 1 ORDER BY id LIMIT 1');
        $created = $this->requestJson(201, 'POST', '/v1/emotions', [
            'settings' => ['name' => 'N5 From preset', 'categoryIds' => [$categoryId], 'active' => false] + $draft['settings'],
            'autofill' => $draft['autofill'],
            'elements' => $draft['elements'],
        ]);
        static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM s_emotion_presets WHERE id = ?', [$preset['id']]));
        $values = static fn (array $world): array => array_map(static fn (array $element): array => [$element['position'], $element['cssClass'], array_filter(array_column($element['values'], 'value', 'name'), static fn (mixed $value): bool => $value !== null && $value !== '')], $world['elements']);
        $expected = $values($this->requestJson(200, 'GET', '/v1/emotions/' . $source));
        $actual = $values($this->requestJson(200, 'GET', '/v1/emotions/' . $created['id']));
        static::assertCount(\count($expected), $actual);
        foreach ($expected as $index => $element) {
            // Fields the source has no value for get the default of a new element
            $actual[$index][2] = array_intersect_key($actual[$index][2], $element[2]);
            static::assertEquals($element, $actual[$index]);
        }
    }

    public function testMissingPluginsAndElements(): void
    {
        $this->signIn();
        $id = $this->preset(['name' => 'n5_needs', 'required_plugins' => json_encode([['name' => 'N5NotThere', 'label' => 'Not there', 'version' => '1.0.0']])]);
        static::assertFalse($this->requestJson(200, 'GET', self::PATH . '/' . $id)['usable']);
        $problem = $this->requestJson(409, 'GET', self::PATH . '/' . $id . '/draft');
        static::assertSame(['plugins_missing', [['name' => 'N5NotThere', 'label' => 'Not there', 'version' => '1.0.0', 'status' => 'missing']]], [$problem['code'], $problem['plugins']]);

        $element = ['componentId' => 'n5-unknown', 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 1, 'data' => [], 'viewports' => []];
        $id = $this->preset(['name' => 'n5_element', 'preset_data' => json_encode(['elements' => [$element]])]);
        static::assertSame(['n5-unknown'], $this->requestJson(409, 'GET', self::PATH . '/' . $id . '/draft')['components']);
        $id = $this->preset(['name' => 'n5_broken', 'preset_data' => '{']);
        static::assertSame('preset_invalid', $this->requestJson(409, 'GET', self::PATH . '/' . $id . '/draft')['code']);
    }

    public function testFilesOfAPresetAreCopiedOnce(): void
    {
        $this->signIn();
        $file = tempnam(sys_get_temp_dir(), 'n5preset') . '.png';
        file_put_contents($file, $this->png());
        try {
            $elements = [];
            foreach (['a', 'b'] as $index => $key) {
                $elements[] = ['syncKey' => 'preset-element-' . $key, 'componentId' => self::BANNER, 'startRow' => $index + 1, 'startCol' => 1, 'endRow' => $index + 1, 'endCol' => 4, 'data' => [['key' => 'file', 'value' => 'asset-1', 'valueType' => '']], 'viewports' => []];
            }
            $id = $this->preset(['name' => 'n5_assets', 'custom' => 0, 'assets_imported' => 0, 'preset_data' => json_encode(['elements' => $elements, 'syncData' => ['assets' => ['asset-1' => 'file://' . $file]]])]);
            $path = self::PATH . '/' . $id;
            static::assertSame('assets_open', $this->requestJson(409, 'GET', $path . '/draft')['code']);
            $count = fn (): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media');
            $before = $count();
            // once more after the end changes nothing
            $steps = array_map(fn (): array => $this->requestJson(200, 'POST', $path . '/assets'), range(1, 3));
            static::assertSame([1, 2, 2], array_column($steps, 'done'));
            static::assertSame([false, true, true], array_column($steps, 'finished'));
            static::assertSame($before + 1, $count());
            $draft = $this->requestJson(200, 'GET', $path . '/draft');
            static::assertSame([1, []], [\count($draft['media']), $draft['warnings']]);
        } finally {
            @unlink($file);
        }
    }

    public function testPresetOfAPluginWithoutFilesNeedsNoKeys(): void
    {
        $this->signIn();
        $element = ['componentId' => self::TEXT, 'startRow' => 1, 'startCol' => 1, 'endRow' => 1, 'endCol' => 4, 'data' => [], 'viewports' => []];
        $path = self::PATH . '/' . $this->preset(['name' => 'n5_plain', 'custom' => 0, 'assets_imported' => 0, 'preset_data' => json_encode(['elements' => [$element]])]);
        static::assertSame(['done' => 1, 'total' => 1, 'finished' => true], $this->requestJson(200, 'POST', $path . '/assets'));
        static::assertTrue($this->requestJson(200, 'GET', $path)['assetsImported']);
        static::assertCount(1, $this->requestJson(200, 'GET', $path . '/draft')['elements']);
    }

    public function testFreeAreasFindTheirSourcesByName(): void
    {
        $this->signIn();
        $categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent > 1 ORDER BY id LIMIT 1');
        $this->connection->insert('s_product_streams', ['name' => 'N5 Stream', 'type' => 2]);
        $streamId = (int) $this->connection->lastInsertId();
        $sources = [['type' => 'stream', 'streamId' => $streamId], ['type' => 'category', 'categoryId' => $categoryId, 'sortingId' => null]];
        $config = AutofillConfig::fromArray(['active' => true, 'rows' => 4, 'sources' => $sources]);
        $id = $this->emotion(['autofill' => $config->toJson()]);
        $preset = self::PATH . '/' . $this->requestJson(201, 'POST', self::PATH, ['label' => 'N5 Autofill', 'source' => ['emotionId' => $id]])['id'] . '/draft';
        static::assertSame($sources, $this->requestJson(200, 'GET', $preset)['autofill']['sources']);

        // The id belongs to another stream now, and the right one has another id
        $this->connection->update('s_product_streams', ['name' => 'N5 Other'], ['id' => $streamId]);
        $this->connection->insert('s_product_streams', ['name' => 'N5 Stream', 'type' => 2]);
        $renewed = (int) $this->connection->lastInsertId();
        static::assertSame($renewed, $this->requestJson(200, 'GET', $preset)['autofill']['sources'][0]['streamId']);

        $this->connection->delete('s_product_streams', ['id' => $renewed]);
        $draft = $this->requestJson(200, 'GET', $preset);
        static::assertSame([false, 1], [$draft['autofill']['active'], \count($draft['autofill']['sources'])]);
        static::assertContains(['code' => 'autofill_sources_missing', 'names' => ['N5 Stream']], $draft['warnings']);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function world(string $picture, array $values = []): int
    {
        $id = $this->emotion($values + ['device' => '0,1,2,3,4', 'rows' => 4]);
        $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => '<p>First</p>', 'cms_title' => 'Title'], ['xl' => 1, 'xs' => 0]);
        $this->element($id, self::BANNER, [2, 1, 2, 4], ['file' => $picture, 'link' => 'https://example.org/']);

        return $id;
    }

    /**
     * @param array<string, int|string|false> $values
     */
    private function preset(array $values): int
    {
        $this->connection->insert('s_emotion_presets', [
            'name' => 'n5', 'premium' => 0, 'custom' => 1, 'thumbnail' => null, 'preview' => null, 'preset_data' => '{"elements":[]}',
            'required_plugins' => '[]', 'assets_imported' => 1, 'hidden' => 0, 'emotion_translations' => '[]',
        ]);
        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->executeStatement('UPDATE s_emotion_presets SET `' . $column . '` = ? WHERE id = ?', [$value, $id]);
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function presetData(string $name): array
    {
        $data = json_decode((string) $this->connection->fetchOne('SELECT preset_data FROM s_emotion_presets WHERE name = ?', [$name]), true);
        static::assertIsArray($data);
        // Random keys
        foreach (array_keys($data['elements']) as $index) {
            unset($data['elements'][$index]['syncKey']);
        }

        return $data;
    }

    /**
     * @return list<mixed>
     */
    private function rows(int $id): array
    {
        return [
            $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$id]),
            $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element WHERE emotionID = ? ORDER BY id', [$id]),
            $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element_value WHERE emotionID = ? ORDER BY id', [$id]),
        ];
    }
}
