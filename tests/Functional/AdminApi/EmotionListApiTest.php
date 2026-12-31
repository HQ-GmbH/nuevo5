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

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Emotion\EmotionRefresh;
use Nuevo5\AdminApi\Emotion\EmotionRemoval;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Components\Model\Configuration;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Emotion;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * List of the shopping worlds, changes of the state there, deleting and usages in the Admin API (docs/backend/emotions.md).
 */
class EmotionListApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private int $categoryId;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $parent = $this->connection->fetchAssociative('SELECT id, path FROM s_categories WHERE parent = 1 ORDER BY id LIMIT 1');
        static::assertIsArray($parent);
        $this->connection->insert('s_categories', ['parent' => (int) $parent['id'], 'path' => '|' . $parent['id'] . '|', 'description' => 'N5 Category', 'position' => 0, '`left`' => 0, '`right`' => 0, 'level' => 2, 'added' => '2026-12-01', 'changed' => '2026-12-01', 'active' => 1, 'blog' => 0, 'hidefilter' => 0, 'hidetop' => 0]);
        $this->categoryId = (int) $this->connection->lastInsertId();
    }

    public function testListsFiltersAndSorts(): void
    {
        $this->signIn();
        [$shopId, $otherShopId] = $this->shops();
        $plain = $this->emotion(['name' => 'N5L Plain', 'device' => '0,1', 'position' => 7, 'modified' => '2026-12-03 09:00:00', 'customer_stream_ids' => '|3|']);
        $this->assign($plain, [$this->categoryId], [$shopId]);
        $everywhere = $this->emotion(['name' => 'N5L Everywhere', 'active' => 0, 'device' => '4', 'mode' => 'masonry']);
        $master = $this->emotion(['name' => 'N5L Master', 'is_landingpage' => 1, 'valid_to' => '2020-01-01 00:00:00']);
        $this->assign($master, [], [$shopId]);
        $child = $this->emotion(['name' => 'N5L Child', 'is_landingpage' => 1, 'parent_id' => $master, 'valid_from' => '2099-01-01 00:00:00']);
        $nowhere = $this->emotion(['name' => 'N5L Nowhere', 'is_landingpage' => 1, 'modified' => null]);
        $preview = $this->emotion(['name' => 'N5L Preview', 'preview_id' => $plain]);

        $answer = $this->requestJson(200, 'GET', '/v1/emotions?q=N5L&sort=name');
        static::assertSame([$child, $everywhere, $master, $nowhere, $plain], array_column($answer['data'], 'id'));
        static::assertSame(5, $answer['meta']['total']);
        $rows = array_column($answer['data'], null, 'id');
        static::assertSame(['inactive', 'expired', 'scheduled', 'active', 'active'], array_map(static fn (int $id): string => $rows[$id]['state'], [$everywhere, $master, $child, $nowhere, $plain]));
        static::assertSame([$master, 'N5L Master', [$shopId], null], [$rows[$child]['parentId'], $rows[$child]['parentName'], array_column($rows[$child]['shops'], 'id'), $rows[$child]['listingVisibility']]);
        static::assertSame([1, true, false], [$rows[$master]['childCount'], $rows[$master]['editable'], $rows[$everywhere]['editable']]);
        static::assertSame([[['id' => $this->categoryId, 'name' => 'N5 Category']], 1, true, [0, 1], 7], [$rows[$plain]['categories'], $rows[$plain]['categoryCount'], $rows[$plain]['streams'], $rows[$plain]['devices'], $rows[$plain]['position']]);
        static::assertNull($rows[$nowhere]['modifiedAt']);
        // The last change comes first
        static::assertSame($plain, $this->ids('q=N5L')[0]);

        $parent = (int) $this->connection->fetchOne('SELECT parent FROM s_categories WHERE id = ?', [$this->categoryId]);
        foreach ([
            'filter[landingPage]=false' => [$everywhere, $plain],
            'filter[master]=true' => [$master, $nowhere],
            'filter[parentId]=' . $master => [$child],
            'filter[active]=false' => [$everywhere],
            'filter[state][in]=expired,scheduled' => [$child, $master],
            'filter[device]=1' => [$child, $master, $nowhere, $plain],
            'filter[categoryId]=' . $this->categoryId => [$plain],
            'filter[categoryId]=' . $parent => [$plain],
            // Without an assignment: every shop, but a landing page none
            'filter[shopId]=' . $shopId => [$child, $everywhere, $master, $plain],
            'filter[shopId]=' . $otherShopId => [$everywhere],
            'filter[mode]=masonry' => [$everywhere],
            'filter[templateId]=1' => [$child, $everywhere, $master, $nowhere, $plain],
            'filter[position][gt]=6' => [$plain],
            'filter[listingVisibility]=only_start' => [$everywhere, $plain],
        ] as $filter => $expected) {
            static::assertSame($expected, $this->ids('q=N5L&sort=name&' . $filter), $filter);
        }
        static::assertSame([$plain], $this->ids('q=N5+Category'));
        static::assertNotContains($preview, $this->ids('limit=500'));
        foreach (array_filter($this->requestJson(200, 'GET', '/v1/emotions/schema')['columns'], static fn (array $column): bool => $column['sortable']) as $column) {
            static::assertCount(5, $this->ids('q=N5L&sort=-' . $column['name']), $column['name']);
        }
        $this->requestJson(400, 'GET', '/v1/emotions?filter[unknown]=1');
        static::assertSame([$master, $nowhere], array_column($this->requestJson(200, 'GET', '/v1/entities/emotion?q=N5L&filter[master][eq]=1')['data'], 'id'));
        static::assertCount(3, $this->requestJson(200, 'GET', '/v1/entities/emotion?q=N5L&filter[master][eq]=0')['data']);
    }

    public function testChangesStateAndPosition(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 World', 'position' => 3]);
        $other = $this->emotion(['name' => 'N5 Neighbour']);
        $this->assign($other, [$this->categoryId], []);
        $this->assign($id, [$this->categoryId], []);
        $path = '/v1/emotions/' . $id . '/status';
        $before = $this->stored($id);
        $changed = $this->requestJson(200, 'GET', '/v1/emotions?filter[id]=' . $id)['data'][0]['statusChanged'];

        // Nothing changes: no column, not even the date, and no page is renewed
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PATCH', $path, ['changed' => $changed, 'active' => true, 'position' => 3]));
        static::assertSame([[], $before], [$renewed, $this->stored($id)]);

        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PATCH', $path, ['changed' => $changed, 'active' => false]));
        $row = $this->requestJson(200, 'GET', '/v1/emotions?filter[id]=' . $id)['data'][0];
        static::assertSame([false, 3, 'inactive'], [$row['active'], $row['position'], $row['state']]);
        static::assertEqualsCanonicalizing(['e' . $id, 'c' . $this->categoryId], array_values(array_unique($renewed)));
        $after = $this->stored($id);
        static::assertNotSame($before['modified'], $after['modified']);
        // Who changed it is named in the conflict of the others
        static::assertSame(1, (int) $after['userID']);
        static::assertSame(['active' => 0, 'modified' => null, 'userID' => null] + $before, ['active' => (int) $after['active'], 'modified' => null, 'userID' => null] + $after);

        static::assertSame('changed', $this->requestJson(409, 'PATCH', $path, ['changed' => $changed, 'position' => 5])['code']);
        static::assertSame(5, $this->requestJson(200, 'PATCH', $path, ['changed' => $changed, 'force' => true, 'position' => 5])['position']);
        // A change of the elements or the name is no conflict here
        $this->connection->update('s_emotion', ['name' => 'N5 Other'], ['id' => $id]);
        $changed = $this->requestJson(200, 'GET', '/v1/emotions?filter[id]=' . $id)['data'][0]['statusChanged'];
        $answer = $this->requestJson(200, 'PATCH', $path, ['changed' => $changed, 'active' => true]);
        static::assertSame(['N5 Other', true], [$answer['name'], $answer['active']]);
        // The warnings of saving
        static::assertSame([['code' => 'same_category_device', 'emotions' => [['id' => $other, 'name' => 'N5 Neighbour']]]], $answer['warnings']);

        $problem = $this->requestJson(422, 'PATCH', $path, ['changed' => null, 'force' => true, 'active' => 1, 'position' => 0, 'name' => 'x']);
        static::assertEqualsCanonicalizing([['field' => 'name', 'code' => 'unknown'], ['field' => 'active', 'code' => 'type'], ['field' => 'position', 'code' => 'min']], $problem['errors']);
        $this->requestJson(400, 'PATCH', $path, ['changed' => null, 'force' => true]);
        $this->requestJson(404, 'PATCH', '/v1/emotions/' . $this->emotion(['preview_id' => $id]) . '/status', ['changed' => null, 'force' => true, 'active' => true]);
    }

    public function testALandingPageNeedsAShopToBeActive(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 Landing', 'is_landingpage' => 1, 'active' => 0]);
        $child = $this->emotion(['name' => 'N5 Phone', 'is_landingpage' => 1, 'active' => 0, 'parent_id' => $id]);
        $body = ['changed' => null, 'force' => true, 'active' => true];
        static::assertSame([['field' => 'shopIds', 'code' => 'required']], $this->requestJson(422, 'PATCH', '/v1/emotions/' . $id . '/status', $body)['errors']);
        // Shops belong to the master
        $answer = [];
        $renewed = $this->renewedBy(function () use ($child, $body, &$answer): void {
            $answer = $this->requestJson(200, 'PATCH', '/v1/emotions/' . $child . '/status', $body);
        });
        static::assertSame([['code' => 'parent_inactive']], $answer['warnings']);
        static::assertEqualsCanonicalizing(['e' . $id, 'e' . $child], array_values(array_unique($renewed)));

        $this->assign($id, [], [$this->shops()[0]]);
        $this->requestJson(200, 'PATCH', '/v1/emotions/' . $id . '/status', $body);
        static::assertNotFalse($this->connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ?', ['sViewport=campaign&emotionId=' . $id]));
    }

    public function testDeletesEverythingOfAShoppingWorld(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 World']);
        $this->assign($id, [$this->categoryId], [$this->shops()[0]]);
        $element = $this->element($id, 'x');
        $copy = $this->emotion(['name' => 'N5 World', 'preview_id' => $id]);
        $copied = $this->element($copy, 'x');
        // The Ext JS module stores the views of the copy with the number of the original
        $this->connection->update('s_emotion_element_viewports', ['emotionID' => $id], ['elementID' => $copied]);
        $this->connection->insert('s_emotion_attributes', ['emotionID' => $id]);
        $translation = $this->getContainer()->get('translation');
        $translation->write(2, 'emotion', $id, ['name' => 'World']);
        $translation->write(2, 'emotionElement', $element, ['text' => 'y']);
        $translation->write(2, 'emotionElement', $copied, ['text' => 'y']);
        $stays = $this->emotion(['name' => 'N5 Stays']);
        $kept = $this->element($stays, 'z');

        $deleted = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$deleted): void {
            $deleted[] = $args->get('emotionId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default(EmotionRemoval::EVENT_DELETED, $listener);
        $events->registerListener($handler);
        try {
            $renewed = $this->renewedBy(fn () => $this->requestJson(204, 'DELETE', '/v1/emotions/' . $id));
        } finally {
            $events->removeListener($handler);
        }
        static::assertSame([$id], $deleted);
        static::assertEqualsCanonicalizing(['e' . $id, 'c' . $this->categoryId], array_values(array_unique($renewed)));
        foreach ([
            's_emotion WHERE id IN (?)', 's_emotion_element WHERE emotionID IN (?)', 's_emotion_element_value WHERE emotionID IN (?)', 's_emotion_element_viewports WHERE emotionID IN (?)',
            's_emotion_categories WHERE emotion_id IN (?)', 's_emotion_shops WHERE emotion_id IN (?)', 's_emotion_attributes WHERE emotionID IN (?)', "s_core_translations WHERE objecttype = 'emotion' AND objectkey IN (?)",
        ] as $from) {
            foreach ([$id, $copy] as $emotionId) {
                static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $from, [$emotionId]), $from);
            }
        }
        foreach (['s_emotion_element_value WHERE elementID = ?', 's_emotion_element_viewports WHERE elementID = ?', "s_core_translations WHERE objecttype = 'emotionElement' AND objectkey = ?"] as $from) {
            static::assertSame([0, 0], array_map(fn (int $elementId): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $from, [$elementId]), [$element, $copied]), $from);
        }
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_element_value WHERE elementID = ?', [$kept]));
        $this->requestJson(404, 'DELETE', '/v1/emotions/' . $id);
    }

    public function testDependentLandingPagesAndSettingsPreventDeleting(): void
    {
        $this->signIn();
        $master = $this->emotion(['name' => 'N5 Master', 'is_landingpage' => 1]);
        $child = $this->emotion(['name' => 'N5 Phone', 'is_landingpage' => 1, 'parent_id' => $master]);
        // Neither the copy for the preview nor a former landing page counts
        $this->emotion(['name' => 'N5 Preview', 'is_landingpage' => 1, 'parent_id' => $master, 'preview_id' => $child]);
        $former = $this->emotion(['name' => 'N5 Former', 'parent_id' => $master]);
        $problem = $this->requestJson(409, 'DELETE', '/v1/emotions/' . $master . '?force=1');
        static::assertSame(['in_use', false, 'reassign', [['emotion', 1, 'blocks']]], [$problem['code'], $problem['forceable'], $problem['suggestion'], self::usages($problem)]);
        static::assertSame($child, $problem['usages'][0]['examples'][0]['id']);

        $notFound = $this->emotion(['name' => 'N5 Not found', 'is_landingpage' => 1]);
        $elementId = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'PageNotFoundDestination'");
        $this->connection->delete('s_core_config_values', ['element_id' => $elementId]);
        $this->connection->insert('s_core_config_values', ['element_id' => $elementId, 'shop_id' => 1, 'value' => serialize($notFound)]);
        $problem = $this->requestJson(409, 'DELETE', '/v1/emotions/' . $notFound . '?force=1');
        static::assertSame([false, [['setting', 1, 'blocks']]], [$problem['forceable'], self::usages($problem)]);
        static::assertSame([['setting', 1, 'blocks']], self::usages($this->requestJson(200, 'GET', '/v1/usages/emotion?ids[]=' . $notFound)['data'][0]));

        // The master goes together with the page that belongs to it, whatever the order
        $results = $this->requestJson(200, 'POST', '/v1/emotions/batch-delete', ['ids' => [$notFound, $master, $child, 987654321]])['results'];
        static::assertSame([$notFound => 'blocked', $master => 'deleted', $child => 'deleted', 987654321 => 'not_found'], array_column($results, 'status', 'id'));
        static::assertSame([false, [['setting', 1, 'blocks']]], [$results[0]['forceable'], self::usages($results[0])]);
        static::assertNull($this->stored($former)['parent_id']);
        $this->requestJson(400, 'POST', '/v1/emotions/batch-delete', ['ids' => []]);
        $this->requestJson(400, 'POST', '/v1/emotions/batch-delete', ['ids' => range(1, 101)]);
        $this->requestJson(400, 'POST', '/v1/emotions/batch-delete', ['ids' => [1], 'force' => 1]);
    }

    /**
     * An error while writing closes the entity manager. A second one keeps that of the container usable.
     */
    public function testAnErrorDoesNotStopTheOtherDeletions(): void
    {
        $container = $this->getContainer();
        $models = $container->get('models');
        $events = $models->getEventManager();
        $configuration = $models->getConfiguration();
        static::assertInstanceOf(EventManager::class, $events);
        static::assertInstanceOf(Configuration::class, $configuration);
        $own = ModelManager::createInstance($this->connection, $configuration, $events);
        $removal = new EmotionRemoval(
            $this->connection,
            $own,
            $container->get(UsageCheck::class),
            $container->get('translation'),
            new EmotionRefresh($this->connection, $container->get(ContentRefresh::class)),
            $container->get('events'),
            new NullLogger()
        );
        [$first, $broken, $last] = [$this->emotion([]), $this->emotion(['name' => 'N5 Broken']), $this->emotion([])];
        $element = $this->element($broken, 'x');
        $listener = new class() {
            public function postRemove(PostRemoveEventArgs $args): void
            {
                // The number is gone already
                if ($args->getObject() instanceof Emotion && $args->getObject()->getName() === 'N5 Broken') {
                    throw new RuntimeException('N5');
                }
            }
        };
        $events->addEventListener(['postRemove'], $listener);
        try {
            $results = $removal->deleteMany([$first, $broken, $last], false, new AdminApiContext(null, null, $container->get('acl')));
        } finally {
            $events->removeEventListener(['postRemove'], $listener);
        }
        static::assertFalse($own->isOpen(), 'The error must close the entity manager, otherwise this test shows nothing.');
        static::assertSame(['deleted', 'failed', 'deleted'], array_column($results, 'status'));
        static::assertSame([(string) $broken], array_map(strval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE id IN (?, ?, ?)', [$first, $broken, $last])));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emotion_element_value WHERE elementID = ?', [$element]));
    }

    public function testLinksAndReplacementsNeedForce(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 Landing', 'is_landingpage' => 1]);
        $only = $this->emotion(['name' => 'N5 Only', 'replacement' => '|' . $id . '|']);
        $two = $this->emotion(['name' => 'N5 Two', 'replacement' => '|' . $id . '|' . $only . '|']);
        $similar = $this->emotion(['name' => 'N5 Similar', 'replacement' => '|' . $id . '0|']);
        $this->element($two, '<a href="shopware.php?sViewport=campaign&emotionId=' . $id . '">N5</a>');
        // Also a link that only the translation of an element contains, and one of a banner
        $translated = $this->emotion(['name' => 'N5 Translated']);
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $this->element($translated, 'x'), ['text' => '{url controller=campaign emotionId=' . $id . '}']);
        $this->connection->insert('s_emarketing_banners', ['description' => 'N5', 'img' => '', 'link' => 'shopware.php?sViewport=campaign&emotionId=' . $id, 'link_target' => '', 'extension' => '']);
        // Links of a copy for the preview do not count
        $copied = $this->element($this->emotion(['preview_id' => $similar]), 'emotionId=' . $id);
        $this->getContainer()->get('translation')->write(2, 'emotionElement', $copied, ['text' => 'emotionId=' . $id]);

        $problem = $this->requestJson(409, 'DELETE', '/v1/emotions/' . $id);
        static::assertTrue($problem['forceable']);
        static::assertEqualsCanonicalizing([['emotion', 2, 'resets'], ['emotion', 2, 'breaks'], ['banner', 1, 'breaks']], self::usages($problem));
        static::assertSame('blocked', $this->requestJson(200, 'POST', '/v1/emotions/batch-delete', ['ids' => [$id]])['results'][0]['status']);
        static::assertSame('deleted', $this->requestJson(200, 'POST', '/v1/emotions/batch-delete', ['ids' => [$id], 'force' => true])['results'][0]['status']);
        static::assertSame([null, '|' . $only . '|', '|' . $id . '0|'], array_map(fn (int $other): mixed => $this->stored($other)['replacement'], [$only, $two, $similar]));
    }

    public function testCopiesForThePreviewDoNotCountAsUsages(): void
    {
        $this->signIn();
        $id = $this->emotion(['name' => 'N5 World']);
        $copy = $this->emotion(['name' => 'N5 World', 'preview_id' => $id, 'is_landingpage' => 0]);
        $shop = '/v1/usages/shop?ids[]=' . $this->shops()[1];
        $shopUsages = $this->requestJson(200, 'GET', $shop)['data'][0]['usages'];
        $this->assign($copy, [$this->categoryId], [$this->shops()[1]]);
        static::assertSame($shopUsages, $this->requestJson(200, 'GET', $shop)['data'][0]['usages']);
        $this->connection->insert('s_product_streams', ['name' => 'N5 Stream', 'type' => 2, 'conditions' => '{}', 'sorting' => '{}']);
        $streamId = (int) $this->connection->lastInsertId();
        $field = $this->connection->fetchAssociative("SELECT id, componentID FROM s_library_component_field WHERE name = 'article_slider_stream'");
        static::assertIsArray($field);
        $this->element($copy, (string) $streamId, $field);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/usages/product-stream?ids[]=' . $streamId)['data'][0]['usages']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/usages/category?ids[]=' . $this->categoryId)['data'][0]['usages']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/categories/' . $this->categoryId)['emotions']);

        // A medium counts, as the copy still shows it, but for the original
        $path = 'media/image/n5-' . bin2hex(random_bytes(6)) . '.jpg';
        $this->connection->insert('s_media', ['albumID' => -10, 'name' => 'n5', 'description' => '', 'path' => $path, 'type' => 'IMAGE', 'extension' => 'jpg', 'file_size' => 1, 'userID' => 1, 'created' => '2026-12-01']);
        $mediaId = (int) $this->connection->lastInsertId();
        $file = $this->connection->fetchAssociative("SELECT f.id, f.componentID FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = 'emotion-components-banner' AND f.name = 'file'");
        static::assertIsArray($file);
        $this->element($copy, $path, $file);
        $usages = $this->requestJson(200, 'GET', '/v1/usages/media?ids[]=' . $mediaId)['data'][0]['usages'];
        static::assertSame([['emotion', 1, $id]], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['examples'][0]['id']], $usages));

        $element = $this->element($id, (string) $streamId, $field);
        // The number at the value can be outdated, the element decides
        $this->connection->update('s_emotion_element_value', ['emotionID' => 987654], ['elementID' => $element]);
        $usages = $this->requestJson(200, 'GET', '/v1/usages/product-stream?ids[]=' . $streamId)['data'][0]['usages'];
        static::assertSame([['emotion', 1, $id]], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['examples'][0]['id']], $usages));
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return list<array{mixed, mixed, mixed}>
     */
    private static function usages(array $answer): array
    {
        return array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['effect']], array_values($answer['usages']));
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/emotions?' . $query)['data'], 'id');
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @return array{int, int}
     */
    private function shops(): array
    {
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY id LIMIT 2'));
        static::assertCount(2, $ids);

        return [$ids[0], $ids[1]];
    }

    /**
     * @param list<int> $categoryIds
     * @param list<int> $shopIds
     */
    private function assign(int $id, array $categoryIds, array $shopIds): void
    {
        foreach ($categoryIds as $categoryId) {
            $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $categoryId]);
        }
        foreach ($shopIds as $shopId) {
            $this->connection->insert('s_emotion_shops', ['emotion_id' => $id, 'shop_id' => $shopId]);
        }
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> ids of the renewed pages in the HTTP cache
     */
    private function renewedBy(callable $change): array
    {
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $change();
        } finally {
            $events->removeListener($handler);
        }

        return $renewed;
    }

    /**
     * @param array<string, int|string|null> $values
     */
    private function emotion(array $values): int
    {
        $this->connection->insert('s_emotion', [
            'name' => 'N5', 'active' => 1, 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 20, 'show_listing' => 0, 'is_landingpage' => 0, 'position' => 1,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'create_date' => '2026-12-01 09:00:00', 'modified' => '2026-12-01 09:00:00', 'template_id' => 1, 'mode' => 'fluid', 'device' => '0,1,2,3,4',
        ]);
        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->executeStatement('UPDATE s_emotion SET `' . $column . '` = ? WHERE id = ?', [$value, $id]);
        }

        return $id;
    }

    /**
     * @param array<string, mixed>|null $field columns "id" and "componentID", without it the text of a text element
     */
    private function element(int $emotionId, string $value, ?array $field = null): int
    {
        $field ??= $this->connection->fetchAssociative("SELECT f.id, f.componentID FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = 'emotion-components-html-element' AND f.name = 'text'");
        static::assertIsArray($field);
        $position = ['start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1];
        $this->connection->insert('s_emotion_element', ['emotionID' => $emotionId, 'componentID' => (int) $field['componentID']] + $position);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emotion_element_viewports', ['elementID' => $id, 'emotionID' => $emotionId, 'alias' => 'xl', 'visible' => 1] + $position);
        $this->connection->insert('s_emotion_element_value', ['emotionID' => $emotionId, 'elementID' => $id, 'componentID' => (int) $field['componentID'], 'fieldID' => (int) $field['id'], 'value' => $value]);

        return $id;
    }
}
