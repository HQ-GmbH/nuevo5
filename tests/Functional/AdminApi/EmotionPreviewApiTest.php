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
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Enlight_Event_EventArgs;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Emotion\EmotionPreview;
use Nuevo5\AdminApi\Emotion\EmotionPreviewCleanupSubscriber;
use Nuevo5\AdminApi\Emotion\EmotionRefresh;
use Nuevo5\AdminApi\Emotion\EmotionRemoval;
use Nuevo5\AdminApi\Usage\UsageCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Preview of an unsaved shopping world: the stored one stays as it is, and the copy appears nowhere else
 * (docs/admin-api/emotion-preview.md).
 */
class EmotionPreviewApiTest extends TestCase
{
    use AdminApiBehaviour;
    use EmotionRowsTrait;

    private const BANNER = 'emotion-components-banner';
    private const TEXT = 'emotion-components-html-element';

    private int $categoryId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->categoryId = (int) $this->connection->fetchOne('SELECT id FROM s_categories WHERE parent > 1 ORDER BY id LIMIT 1');
    }

    protected function tearDown(): void
    {
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        parent::tearDown();
    }

    public function testRoutesNeedThePrivilegeToChange(): void
    {
        $this->assertRoutesNeedPrivileges('emotion-preview');
    }

    public function testTheDraftGoesIntoOneCopyAndTheStoredStateStays(): void
    {
        $this->signIn();
        [$id, $text, $banner] = $this->world();
        $before = $this->rows($id);
        $emotion = $this->requestJson(200, 'GET', '/v1/emotions/' . $id);
        $body = ['settings' => ['name' => 'Draft', 'active' => true, 'cellHeight' => 222] + $emotion['settings'], 'autofill' => null];
        $draft = $emotion['elements'][0];
        $draft['values'] = array_map(static fn (array $value): array => $value['name'] === 'text' ? ['value' => '<p>Draft</p>'] + $value : $value, $draft['values']);
        $draft['position'] = ['startRow' => 5, 'startCol' => 1, 'endRow' => 5, 'endCol' => 2];
        $new = ['id' => null, 'key' => 'new', 'copyOf' => $text, 'viewports' => ['xl' => ['startRow' => 7, 'startCol' => 1, 'endRow' => 7, 'endCol' => 4, 'visible' => true]]]
            + array_intersect_key($draft, ['componentId' => true, 'values' => true, 'position' => true]);
        $new['position'] = ['startRow' => 7, 'startCol' => 1, 'endRow' => 7, 'endCol' => 4];

        // Without the banner
        $answer = $this->preview($id, $body + ['elements' => [$draft, $new]]);
        static::assertSame($before, $this->rows($id));
        $copy = $this->row($answer['previewId']);
        // Settings of a later version are kept as they are, also when the client sends that it could not read them
        static::assertEquals([0, $id, 'Draft', 222, '{"version":2,"later":1}'], [$copy['active'], $copy['preview_id'], $copy['name'], $copy['cell_height'], $copy['autofill']]);
        static::assertMatchesRegularExpression('/^[a-zA-Z0-9]{32}$/D', (string) $copy['preview_secret']);
        static::assertSame(date(\DATE_ATOM, (int) strtotime((string) $copy['modified']) + EmotionPreview::LIFETIME), $answer['expiresAt']);
        static::assertSame([['alias' => 'xl', 'width' => 1260], ['alias' => 'l', 'width' => 1024], ['alias' => 'm', 'width' => 768], ['alias' => 's', 'width' => 480], ['alias' => 'xs', 'width' => 340]], $answer['devices']);

        $elements = $this->elements($answer['previewId'], 2);
        static::assertCount(2, $elements);
        static::assertSame([], array_intersect([$text, $banner], array_map(static fn (Element $element): int => $element->getId(), $elements)));
        // Translated in the other shop, also the copied element; the default shop shows the draft
        static::assertSame(['Übersetzt', 'Übersetzt'], array_map(static fn (Element $element): mixed => $element->getConfig()->get('text'), $elements));
        static::assertSame(['<p>Draft</p>', '<p>Draft</p>'], array_map(static fn (Element $element): mixed => $element->getConfig()->get('text'), $this->elements($answer['previewId'], 1)));
        static::assertSame(['__attribute_n5' => 'x'], $this->getContainer()->get('translation')->read(2, 's_emotion_attributes', $answer['previewId']));
        static::assertSame([$this->categoryId], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT category_id FROM s_emotion_categories WHERE emotion_id = ?', [$answer['previewId']])));

        // The second one replaces the first: same copy, other secret, nothing left over
        $previousIds = array_map(static fn (Element $element): int => $element->getId(), $elements);
        $second = $this->preview($id);
        static::assertSame($answer['previewId'], $second['previewId']);
        static::assertSame($before, $this->rows($id));
        $copy = $this->row($second['previewId']);
        static::assertStringNotContainsString((string) $copy['preview_secret'], (string) $answer['shops'][0]['url']);
        static::assertStringContainsString('secret=' . $copy['preview_secret'], (string) $second['shops'][0]['url']);
        static::assertEquals(['N5 Preview', '{"version":2,"later":1}', 0], [$copy['name'], $copy['autofill'], $copy['active']]);
        static::assertSame(['<p>Stored</p>', null], array_map(static fn (Element $element): mixed => $element->getConfig()->get('text'), $this->elements($second['previewId'], 1)));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion WHERE preview_id = ?', [$id]));
        $this->assertNothingLeft($previousIds, null);
    }

    public function testRowsOfTheDraftBelongToTheCopy(): void
    {
        $this->signIn();
        [$id] = $this->world();
        $preview = $this->preview($id)['previewId'];
        $own = array_flip(['id', 'elementID', 'emotionID']);
        foreach (['s_emotion_element_viewports', 's_emotion_element_value'] as $table) {
            $of = fn (int $emotionId): array => array_map(
                static fn (array $row): array => array_diff_key($row, $own),
                $this->connection->fetchAllAssociative('SELECT * FROM ' . $table . ' WHERE elementID IN (SELECT id FROM s_emotion_element WHERE emotionID = ?) ORDER BY id', [$emotionId])
            );
            static::assertNotSame([], $of($id));
            static::assertSame($of($id), $of($preview));
            static::assertSame([$preview], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT DISTINCT emotionID FROM ' . $table . ' WHERE elementID IN (SELECT id FROM s_emotion_element WHERE emotionID = ?)', [$preview])));
        }
    }

    public function testRefusesWhatSavingRefuses(): void
    {
        $this->signIn();
        [$id] = $this->world();
        $path = '/v1/emotions/' . $id . '/preview';
        $element = $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['elements'][0];
        static::assertSame([['field' => 'settings.name', 'code' => 'required']], $this->requestJson(422, 'POST', $path, ['settings' => ['name' => '']])['errors']);
        static::assertSame([['field' => 'elements.0.id', 'code' => 'unknown']], $this->requestJson(422, 'POST', $path, ['elements' => [['id' => 987654321] + $element]])['errors']);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_emotion WHERE preview_id = ?', [$id]));

        $preview = $this->preview($id)['previewId'];
        $this->requestJson(404, 'POST', '/v1/emotions/' . $preview . '/preview', []);
        $this->requestJson(404, 'POST', '/v1/emotions/987654321/preview', []);
    }

    public function testShops(): void
    {
        $this->signIn();
        [$id] = $this->world();
        $this->connection->update('s_core_shops', ['active' => 1], ['id' => 2]);
        $active = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, `position`, id'));
        static::assertContains(2, $active);
        $answer = $this->preview($id);
        static::assertSame($active, array_column($answer['shops'], 'shopId'));

        // A shop with a path and a host of its own
        $this->connection->update('s_core_shops', ['main_id' => null, 'host' => 'n5-preview.example.com:8443', 'secure' => 1, 'base_path' => '', 'base_url' => '/en/'], ['id' => 2]);
        $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => 2]);
        $answer = $this->preview($id);
        static::assertSame([2], array_column($answer['shops'], 'shopId'));
        static::assertFalse($answer['shops'][0]['embeddable']);
        static::assertSame(
            'https://n5-preview.example.com:8443/en/widgets/emotion/preview/?emotionId=' . $answer['previewId'] . '&secret=' . $this->row($answer['previewId'])['preview_secret'] . '&__shop=2',
            $answer['shops'][0]['url']
        );

        // The shop of the categories comes first, without a shop of its own
        $this->connection->delete('s_emotion_shops', ['emotion_id' => $id]);
        $this->connection->insert('s_categories', ['parent' => 1, 'path' => null, 'description' => 'N5 subshop', 'active' => 1]);
        $categoryId = (int) $this->connection->lastInsertId();
        $this->connection->update('s_core_shops', ['category_id' => $categoryId], ['id' => 2]);
        $this->connection->delete('s_emotion_categories', ['emotion_id' => $id]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $categoryId]);
        static::assertSame([2, ...array_values(array_diff($active, [2]))], array_column($this->preview($id)['shops'], 'shopId'));
        $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => 2]);

        // The shops of the draft count
        $settings = $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['settings'];
        static::assertSame([1], array_column($this->preview($id, ['settings' => ['shopIds' => [1]] + $settings])['shops'], 'shopId'));
        $this->connection->update('s_core_shops', ['active' => 0], ['id' => 2]);
        static::assertSame([], $this->preview($id)['shops']);
    }

    public function testClosingAndSavingRemoveTheCopy(): void
    {
        $this->signIn();
        [$id] = $this->world();
        $path = '/v1/emotions/' . $id;
        $before = $this->rows($id);
        $logged = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_log');
        foreach ([1, 2] as $try) {
            $preview = $this->preview($id)['previewId'];
            $elements = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion_element WHERE emotionID = ?', [$preview]));
            $renewed = $this->renewedBy(fn () => static::assertSame(204, $this->delete($path . '/preview')));
            static::assertSame(['e' . $preview], $renewed);
            $this->assertNothingLeft($elements, $preview);
            // Without a preview as well
            static::assertSame(204, $this->delete($path . '/preview'), (string) $try);
        }
        static::assertSame($logged, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_log'));

        $preview = $this->preview($id)['previewId'];
        $elements = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion_element WHERE emotionID = ?', [$preview]));
        $changed = $this->requestJson(200, 'GET', $path)['changed'];
        $this->getContainer()->get('models')->clear();
        $this->requestJson(200, 'PUT', $path, ['changed' => $changed]);
        $this->assertNothingLeft($elements, $preview);
        static::assertSame($before, $this->rows($id));

        $preview = $this->preview($id)['previewId'];
        static::assertSame(204, $this->delete($path));
        $this->assertNothingLeft([], $preview);
    }

    public function testTheCronJobDeletesOldCopiesAndThoseWithoutAnOriginal(): void
    {
        $this->connection->executeStatement('DELETE FROM s_emotion WHERE preview_id IS NOT NULL');
        $worlds = [$this->emotion([]), $this->emotion([]), $this->emotion([])];
        $old = $this->emotion(['active' => 0, 'preview_id' => $worlds[0], 'modified' => date('Y-m-d H:i:s', time() - EmotionPreview::LIFETIME - 60)]);
        $element = $this->element($old, self::TEXT, [1, 1, 1, 1], ['text' => 'x'], ['xs' => 1]);
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $element, ['text' => 'y']);
        $recent = $this->emotion(['active' => 0, 'preview_id' => $worlds[1], 'modified' => date('Y-m-d H:i:s', time() - EmotionPreview::LIFETIME + 600)]);
        $orphan = $this->emotion(['active' => 0, 'preview_id' => 987654321, 'modified' => date('Y-m-d H:i:s')]);

        $this->runCronJob();
        $this->assertNothingLeft([$element], $old);
        $this->assertNothingLeft([], $orphan);
        static::assertSame([...$worlds, $recent], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE id >= ? ORDER BY id', [$worlds[0]])));
    }

    public function testACopyRenewedMeanwhileStays(): void
    {
        $removal = $this->removal();
        $id = $this->emotion([]);
        $now = date('Y-m-d H:i:s');
        $copy = $this->emotion(['active' => 0, 'preview_id' => $id, 'modified' => $now]);
        static::assertFalse($removal->deletePreview($copy, $now));
        static::assertFalse($removal->deletePreview($id));
        static::assertSame($copy, (int) $this->row($copy)['id']);
        static::assertTrue($removal->deletePreview($copy));
        $this->assertNothingLeft([], $copy);
        static::assertSame($id, (int) $this->row($id)['id']);
    }

    /**
     * Writing the copy locks the original as well: nobody deletes a copy that someone else renews at the moment.
     */
    public function testDeletingWaitsForThoseWhoWriteTheCopy(): void
    {
        // A record other connections see, unlike those of this test
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
        $copy = $this->emotion(['active' => 0, 'preview_id' => $id]);
        $removal = $this->removal();
        $config = $this->getContainer()->getParameter('shopware.db');
        static::assertIsArray($config);
        $other = DriverManager::getConnection(array_filter([
            'driver' => 'pdo_mysql',
            'host' => (string) $config['host'],
            'port' => (int) ($config['port'] ?? 0),
            'unix_socket' => (string) ($config['unix_socket'] ?? ''),
            'dbname' => (string) $config['dbname'],
            'user' => (string) $config['username'],
            'password' => (string) $config['password'],
        ]));
        $timeout = (int) $this->connection->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
        $hasWaited = false;
        try {
            $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $other->beginTransaction();
            $other->fetchOne('SELECT id FROM s_emotion WHERE id = ? FOR UPDATE', [$id]);
            try {
                $removal->deletePreview($copy);
            } catch (LockWaitTimeoutException) {
                $hasWaited = true;
            }
        } finally {
            $other->close();
            $this->connection->executeStatement('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
        }
        static::assertTrue($hasWaited);
        static::assertTrue($removal->deletePreview($copy));
    }

    public function testTheCopyIsNeitherListedNorCounted(): void
    {
        $this->signIn();
        [$id] = $this->world(['is_landingpage' => 1]);
        $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => 1]);
        $read = fn (): array => [
            array_column($this->requestJson(200, 'GET', '/v1/emotions?limit=100&q=N5%20Preview')['data'], 'id'),
            $this->requestJson(200, 'GET', '/v1/emotions/' . $id)['children'],
            array_column($this->requestJson(200, 'GET', '/v1/emotion-templates')['data'], 'usageCount', 'id'),
            $this->getContainer()->get('models')->getRepository(Emotion::class)->getNameListQuery(true)->getArrayResult(),
            $this->getContainer()->get('models')->getRepository(Emotion::class)->getNameListQuery(false)->getArrayResult(),
            array_column($this->getContainer()->get('models')->getRepository(Emotion::class)->getCampaignsByShopId(1)->getQuery()->getArrayResult(), 'id'),
            (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=campaign%'"),
        ];
        $before = $read();
        static::assertSame([$id], $before[0]);
        $preview = $this->preview($id)['previewId'];
        static::assertSame($before, $read());
        $this->requestJson(404, 'GET', '/v1/emotions/' . $preview);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_core_rewrite_urls WHERE org_path = ?', ['sViewport=campaign&emotionId=' . $preview]));
    }

    /**
     * Every request of a browser starts without loaded records.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function preview(int $id, array $body = []): array
    {
        $this->getContainer()->get('models')->clear();

        return $this->requestJson(200, 'POST', '/v1/emotions/' . $id . '/preview', $body);
    }

    private function removal(): EmotionRemoval
    {
        $container = $this->getContainer();

        return new EmotionRemoval(
            $this->connection,
            $container->get('models'),
            $container->get(UsageCheck::class),
            $container->get('translation'),
            new EmotionRefresh($this->connection, $container->get(ContentRefresh::class)),
            $container->get('events'),
            new NullLogger()
        );
    }

    private function delete(string $path): int
    {
        $this->getContainer()->get('models')->clear();

        return $this->request('DELETE', $path)->getStatusCode();
    }

    private function runCronJob(): void
    {
        $this->getContainer()->get('models')->clear();
        $this->getContainer()->get('events')->notify(EmotionPreviewCleanupSubscriber::CRON, new Enlight_Event_EventArgs());
    }

    /**
     * @param array<string, int> $values
     *
     * @return array{int, int, int} shopping world, text, banner
     */
    private function world(array $values = []): array
    {
        $id = $this->emotion($values + ['name' => 'N5 Preview', 'autofill' => '{"version":2,"later":1}', 'userID' => 987]);
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $this->categoryId]);
        $this->connection->insert('s_emotion_attributes', ['emotionID' => $id]);
        $text = $this->element($id, self::TEXT, [1, 1, 1, 4], ['text' => '<p>Stored</p>', 'cms_title' => null], ['xs' => 1, 'xl' => 1]);
        $banner = $this->element($id, self::BANNER, [2, 1, 2, 4], ['file' => 'media/image/missing-n5.jpg'], ['xl' => 1]);
        $translation = $this->getContainer()->get('translation');
        $translation->write(2, 'emotionElement', $text, ['text' => 'Übersetzt']);
        $translation->write(2, 's_emotion_attributes', $id, ['__attribute_n5' => 'x']);

        return [$id, $text, $banner];
    }

    /**
     * @return list<Element> as the shop reads them
     */
    private function elements(int $id, int $shopId): array
    {
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext($shopId, null, 'EK');

        return array_values($this->getContainer()->get(EmotionServiceInterface::class)->getList([$id], $context)[$id]->getElements());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<list<array<string, mixed>>>
     */
    private function rows(int $id): array
    {
        $rows = [$this->connection->fetchAllAssociative('SELECT *, NULL AS modified FROM s_emotion WHERE id = ?', [$id])];
        foreach (['s_emotion_element WHERE emotionID', 's_emotion_attributes WHERE emotionID', 's_emotion_categories WHERE emotion_id', 's_emotion_shops WHERE emotion_id'] as $source) {
            $rows[] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $source . ' = ? ORDER BY id', [$id]);
        }
        foreach (['s_emotion_element_viewports WHERE elementID', 's_emotion_element_value WHERE elementID', "s_core_translations WHERE objecttype = 'emotionElement' AND objectkey"] as $source) {
            $rows[] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $source . ' IN (SELECT id FROM s_emotion_element WHERE emotionID = ?) ORDER BY id', [$id]);
        }

        return $rows;
    }

    /**
     * @param list<int> $elementIds
     */
    private function assertNothingLeft(array $elementIds, ?int $emotionId): void
    {
        foreach ($elementIds as $elementId) {
            foreach (['s_emotion_element WHERE id', 's_emotion_element_viewports WHERE elementID', 's_emotion_element_value WHERE elementID', "s_core_translations WHERE objecttype = 'emotionElement' AND objectkey"] as $source) {
                static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $source . ' = ?', [$elementId]), $source);
            }
        }
        foreach ($emotionId === null ? [] : ['s_emotion WHERE id', 's_emotion_element WHERE emotionID', 's_emotion_attributes WHERE emotionID', 's_emotion_categories WHERE emotion_id', 's_emotion_shops WHERE emotion_id', "s_core_translations WHERE objecttype IN ('emotion', 's_emotion_attributes') AND objectkey"] as $source) {
            static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $source . ' = ?', [$emotionId]), $source);
        }
    }
}
