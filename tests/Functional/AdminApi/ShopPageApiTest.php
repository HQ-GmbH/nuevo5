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
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Cache\SeoUrls;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\ShopPage\PageGroups;
use Nuevo5\AdminApi\ShopPage\PageReader;
use Nuevo5\AdminApi\ShopPage\PageWriter;
use Nuevo5\AdminApi\Usage\UsageCheck;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\CacheManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Components\SitePageMenu;
use Shopware\Components\Thumbnail\Manager;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Site\Site;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Shop pages and their groups in the Admin API (docs/backend/shop-pages.md).
 */
class ShopPageApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * Saving writes the SEO URLs of all shops and leaves the last one registered; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $this->getContainer()->get('models')->clear();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('shop-pages');
    }

    public function testCreatesReadsAndChangesAPage(): void
    {
        $this->signIn();
        [$left, $bottom] = $this->groupIds('left', 'bottom');
        $html = " <h2>N5</h2>\r\n{if \$x}<p>a</p>{/if}<img src=\"{media path='media/image/a.png'}\"><script>var a = {b: 1};</script> ";
        $created = $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Testseite', 'groupIds' => [$bottom], 'html' => $html, 'pageTitle' => 'Titel']);
        $id = (int) $created['id'];
        static::assertSame($html, $created['html']);
        static::assertSame($html, $this->connection->fetchOne('SELECT html FROM s_cms_static WHERE id = ?', [$id]));
        static::assertNull($created['parentId']);
        static::assertTrue($created['active']);
        static::assertSame([], $created['shopIds']);
        static::assertSame([$bottom], $created['groupIds']);
        static::assertSame((int) $this->connection->fetchOne('SELECT MAX(position) FROM s_cms_static WHERE parentID = 0'), $created['position']);
        // The SEO URL exists without the cron job, and the menu shows the page
        static::assertTrue($created['addresses'][0]['seo']);
        static::assertStringContainsStringIgnoringCase('n5-testseite', $created['addresses'][0]['url']);
        static::assertContains($id, array_map(intval(...), array_column($this->menu('bottom'), 'id')));

        $child = $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Unterseite', 'groupIds' => [$bottom], 'parentId' => $id, 'link' => 'https://example.org/', 'target' => '_blank']);
        static::assertSame($id, $child['parentId']);
        static::assertSame((string) $id, (string) $this->connection->fetchOne('SELECT parentID FROM s_cms_static WHERE id = ?', [$child['id']]));
        static::assertSame([['id' => $child['id'], 'name' => 'N5 Unterseite']], $this->requestJson(200, 'GET', '/v1/shop-pages/' . $id)['children']);

        $list = $this->requestJson(200, 'GET', '/v1/shop-pages?q=N5+Unterseite&filter[groupId]=' . $bottom . '&filter[shopId]=1');
        static::assertSame([$child['id']], array_column($list['data'], 'id'));
        static::assertSame('N5 Testseite', $list['data'][0]['parent']);
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/shop-pages?q=N5+Unterseite&filter[groupId]=' . $left)['data']);

        $this->startNewRequest();
        $this->connection->update('s_cms_static', ['changed' => '2020-01-01 10:00:00'], ['id' => $id]);
        $changed = $this->requestJson(200, 'PUT', '/v1/shop-pages/' . $id, ['changed' => '2020-01-01 10:00:00', 'name' => 'N5 Umbenannt', 'groupIds' => [$bottom, $left], 'shopIds' => [1], 'active' => false]);
        static::assertSame($html, $changed['html']);
        static::assertSame([1], $changed['shopIds']);
        static::assertSame([], $changed['addresses']);
        static::assertSame('bottom|left', $this->connection->fetchOne('SELECT `grouping` FROM s_cms_static WHERE id = ?', [$id]));
        static::assertSame('|1|', $this->connection->fetchOne('SELECT shop_ids FROM s_cms_static WHERE id = ?', [$id]));
        $conflict = $this->requestJson(409, 'PUT', '/v1/shop-pages/' . $id, ['changed' => '2020-01-01 10:00:00', 'name' => 'Other']);
        static::assertSame('changed', $conflict['code']);

        // To the main pages and back
        foreach ([null, $id] as $parentId) {
            $this->startNewRequest();
            $moved = $this->requestJson(200, 'PUT', '/v1/shop-pages/' . $child['id'], ['changed' => null, 'force' => true, 'parentId' => $parentId]);
            static::assertSame($parentId, $moved['parentId']);
        }
        $problem = $this->requestJson(422, 'PUT', '/v1/shop-pages/' . $id, ['changed' => null, 'force' => true, 'parentId' => $child['id'], 'link' => 'javascript:x']);
        static::assertSame([['field' => 'link', 'code' => 'invalid'], ['field' => 'parentId', 'code' => 'own_branch']], $problem['errors']);
        $this->requestJson(404, 'GET', '/v1/shop-pages/987654321');
        $this->requestJson(404, 'PUT', '/v1/shop-pages/987654321', ['changed' => null]);
    }

    /**
     * The column parentID is mapped twice, as value and as association. Metadata from the cache lists values first and
     * associations last (ClassMetadata::wakeupReflection()); the value has to win in both orders.
     */
    public function testModelStoresTheParent(): void
    {
        $models = $this->getContainer()->get('models');
        $metadata = $models->getClassMetadata(Site::class);
        $metadata->propertyAccessors = array_intersect_key($metadata->propertyAccessors, $metadata->fieldMappings) + $metadata->propertyAccessors;
        foreach ([0, 3] as $parentId) {
            $site = new Site();
            $site->fromArray(['description' => 'N5', 'html' => '', 'grouping' => 'left', 'position' => 1, 'link' => '', 'target' => '', 'pageTitle' => '', 'metaKeywords' => '', 'metaDescription' => '',
                'tpl1Variable' => '', 'tpl1Path' => '', 'tpl2Variable' => '', 'tpl2Path' => '', 'tpl3Variable' => '', 'tpl3Path' => '', 'parentId' => $parentId]);
            $models->persist($site);
            $models->flush();
            static::assertSame($parentId, (int) $this->connection->fetchOne('SELECT parentID FROM s_cms_static WHERE id = ?', [$site->getId()]));
        }
    }

    public function testMovesPages(): void
    {
        $this->signIn();
        [$bottom] = $this->groupIds('bottom');
        $ids = [];
        foreach (['N5 A', 'N5 B', 'N5 C'] as $name) {
            $ids[] = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => $name, 'groupIds' => [$bottom]])['id'];
        }
        [$a, $b, $c] = $ids;
        $before = $this->order(array_diff($this->order(), $ids));
        $this->startNewRequest();
        $this->requestJson(204, 'PUT', '/v1/shop-pages/' . $c . '/position', ['parentId' => null, 'previousId' => $a]);
        static::assertSame([$a, $c, $b], $this->order($ids));
        $this->startNewRequest();
        $this->requestJson(204, 'PUT', '/v1/shop-pages/' . $b . '/position', ['parentId' => null, 'previousId' => null]);
        static::assertSame($b, $this->order()[0]);
        static::assertSame($before, $this->order(array_diff($this->order(), $ids)), 'the others keep their order');

        $this->startNewRequest();
        $this->requestJson(204, 'PUT', '/v1/shop-pages/' . $b . '/position', ['parentId' => $a, 'previousId' => null]);
        $tree = $this->requestJson(200, 'GET', '/v1/shop-pages/tree');
        static::assertSame($a, array_column($tree['pages'], 'parentId', 'id')[$b]);
        $menu = array_column($this->menu('bottom'), null, 'id');
        static::assertSame([$b], array_map(intval(...), array_column($menu[$a]['subPages'], 'id')));

        $this->startNewRequest();
        $problem = $this->requestJson(422, 'PUT', '/v1/shop-pages/' . $a . '/position', ['parentId' => $b, 'previousId' => null]);
        static::assertSame([['field' => 'parentId', 'code' => 'own_branch']], $problem['errors']);
        $problem = $this->requestJson(422, 'PUT', '/v1/shop-pages/' . $a . '/position', ['parentId' => null, 'previousId' => $b]);
        static::assertSame([['field' => 'previousId', 'code' => 'not_found']], $problem['errors']);
        $this->requestJson(400, 'PUT', '/v1/shop-pages/' . $a . '/position', ['parentId' => null]);
    }

    /**
     * The checkout links to the terms by the id of the page.
     */
    public function testDeletingWarnsAboutLinksAndKeepsSubpages(): void
    {
        $this->signIn();
        [$left] = $this->groupIds('left');
        $id = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Parent', 'groupIds' => [$left]])['id'];
        $child = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Child', 'groupIds' => [$left], 'parentId' => $id])['id'];
        $this->getContainer()->get('translation')->write(2, 'page', $id, ['description' => 'Parent']);
        foreach ([$id, $id . '1'] as $target) {
            $this->connection->insert('s_core_snippets', ['namespace' => 'n5/test', 'shopID' => 1, 'localeID' => 1, 'name' => 'n5' . $target, 'value' => '<a href="{url controller=custom sCustom=' . $target . '}">x</a>', 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }
        $this->connection->update('s_core_paymentmeans', ['additionaldescription' => '<a href="{url controller=\'custom\' sCustom=\'' . $id . '\'}">x</a>'], ['name' => 'invoice']);
        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'data_privacy_statement_link'");
        $this->connection->executeStatement('DELETE FROM s_core_config_values WHERE element_id = ?', [$element]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize('https://example.org/n5-parent')]);

        $usages = $this->requestJson(200, 'GET', '/v1/usages/shop-page?ids[]=' . $id)['data'][0];
        static::assertTrue($usages['forceable']);
        static::assertSame([['snippet', 1, 'breaks'], ['payment-method', 1, 'breaks'], ['setting', 1, 'breaks']], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['effect']], $usages['usages']));

        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/shop-pages/' . $id)['code']);
        $renewed = $this->renewedBy(fn () => $this->requestJson(204, 'DELETE', '/v1/shop-pages/' . $id . '?force=1'));
        static::assertContains('s' . $id, $renewed);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT parentID FROM s_cms_static WHERE id = ?', [$child]));
        static::assertFalse($this->connection->fetchOne("SELECT id FROM s_core_translations WHERE objecttype = 'page' AND objectkey = ?", [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_cms_static_attributes WHERE cmsStaticID = ?', [$id]));
        $this->requestJson(404, 'DELETE', '/v1/shop-pages/' . $id);
        $this->startNewRequest();
        $this->requestJson(204, 'DELETE', '/v1/shop-pages/' . $child);
    }

    /**
     * Subpages show the title of their parent in the breadcrumb, menus the name on every page.
     */
    public function testClearsTheWholeCacheForWhatOtherPagesShow(): void
    {
        $this->signIn();
        [$bottom] = $this->groupIds('bottom');
        $id = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Cache', 'groupIds' => [$bottom]])['id'];
        /** @var ArrayObject<int, string> $cleared */
        $cleared = new ArrayObject();
        $cache = static::createStub(CacheManager::class);
        $cache->method('clearHttpCache')->willReturnCallback(static function () use ($cleared): void {
            $cleared->append('cache');
        });
        $container = $this->getContainer();
        $models = $container->get('models');
        $refresh = new ContentRefresh($container->get('events'), $cache, $container->get(SeoUrls::class), new NullLogger());
        $media = new MediaLibrary($this->connection, $models, static fn () => $container->get(MediaServiceInterface::class), static fn () => $container->get(Manager::class), new NullLogger());
        $attributes = new AttributeForm(
            $container->get('shopware_attribute.table_mapping'),
            $container->get('shopware_attribute.crud_service'),
            $container->get('snippets'),
            $container->get('shopware_attribute.data_loader'),
            $container->get('shopware_attribute.data_persister'),
            $container->get(EntityTypeRegistry::class),
            new RecordFieldChecker($container->get(EntityTypeRegistry::class), $media)
        );
        $groups = new PageGroups($this->connection, $models, $refresh);
        $reader = new PageReader($this->connection, $models, $attributes, $groups);
        $writer = new PageWriter($this->connection, $models, $reader, $groups, $attributes, $container->get(UsageCheck::class), $container->get('translation'), $refresh);
        $context = new AdminApiContext(null, null, $container->get('acl'));
        $expected = [
            [['html' => '<p>x</p>', 'metaDescription' => 'x'], 0],
            [['pageTitle' => 'N5 Titel'], 1],
            [['name' => 'N5 Cache 2'], 1],
            [['name' => 'N5 Cache 2'], 0],
        ];
        foreach ($expected as [$body, $times]) {
            $this->startNewRequest();
            $before = $cleared->count();
            $renewed = $this->renewedBy(static fn () => $writer->update($id, $body + ['changed' => null, 'force' => true], $context));
            static::assertContains('s' . $id, $renewed);
            static::assertSame($times, $cleared->count() - $before, implode(', ', array_keys($body)));
        }
        $writer->move($id, null, null);
        static::assertCount(3, $cleared);
        $writer->delete($id, true, $context);
        static::assertCount(4, $cleared);
    }

    public function testGroups(): void
    {
        $this->signIn();
        $group = $this->requestJson(201, 'POST', '/v1/page-groups', ['name' => 'N5 Menu', 'key' => 'n5menu', 'shopIds' => [1]]);
        static::assertSame([true, null, [1], false, 0], [$group['active'], $group['mappingId'], $group['shopIds'], $group['protected'], $group['pages']]);
        $longer = $this->requestJson(201, 'POST', '/v1/page-groups', ['name' => 'N5 Menu 2', 'key' => 'n5menu2']);
        $problem = $this->requestJson(422, 'POST', '/v1/page-groups', ['name' => 'N5 Menu', 'key' => 'n5menu']);
        static::assertSame([['field' => 'name', 'code' => 'taken'], ['field' => 'key', 'code' => 'taken']], $problem['errors']);
        $both = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 Both', 'groupIds' => [$group['id'], $longer['id']]])['id'];
        $one = (int) $this->requestJson(201, 'POST', '/v1/shop-pages', ['name' => 'N5 One', 'groupIds' => [$group['id']]])['id'];

        $this->startNewRequest();
        $changed = $this->requestJson(200, 'PUT', '/v1/page-groups/' . $group['id'], ['changed' => $group['changed'], 'key' => 'n5other', 'shopIds' => [], 'active' => false]);
        static::assertSame(['n5other', [], false, 2], [$changed['key'], $changed['shopIds'], $changed['active'], $changed['pages']]);
        static::assertSame('n5other|n5menu2', $this->grouping($both));
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/page-groups/' . $group['id'], ['changed' => $group['changed']])['code']);

        [$bottom] = $this->groupIds('bottom');
        $this->startNewRequest();
        $mapped = $this->requestJson(200, 'PUT', '/v1/page-groups/' . $longer['id'], ['changed' => null, 'force' => true, 'mappingId' => $bottom, 'shopIds' => [1]]);
        static::assertSame($bottom, $mapped['mappingId']);
        static::assertSame([$both], array_map(intval(...), array_column($this->menu('bottom'), 'id')), 'the shop shows the replacement');

        $this->startNewRequest();
        $this->requestJson(204, 'DELETE', '/v1/page-groups/' . $group['id']);
        static::assertSame(['n5menu2', 'disabled'], [$this->grouping($both), $this->grouping($one)]);
        $this->startNewRequest();
        $this->requestJson(204, 'DELETE', '/v1/page-groups/' . $longer['id']);
        static::assertFalse($this->connection->fetchOne('SELECT shop_id FROM s_core_shop_pages WHERE group_id = ?', [$longer['id']]));
        $this->requestJson(404, 'GET', '/v1/page-groups/' . $group['id']);
        [$disabled] = $this->groupIds('disabled');
        static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/page-groups/' . $disabled)['code']);
    }

    public function testAnotherKeyNeedsTheRightForTheSettings(): void
    {
        $this->signInWithPrivileges(['site' => ['read', 'updateSite']]);
        [$left] = $this->groupIds('left');
        $this->requestJson(403, 'PUT', '/v1/page-groups/' . $left, ['changed' => null, 'force' => true, 'key' => 'n5left']);
        $answer = $this->requestJson(200, 'PUT', '/v1/page-groups/' . $left, ['changed' => null, 'force' => true, 'key' => 'left', 'name' => 'N5 Links']);
        static::assertSame('N5 Links', $answer['name']);
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> cache ids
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
     * Every request of a browser starts without loaded models.
     */
    private function startNewRequest(): void
    {
        $this->getContainer()->get('models')->clear();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function menu(string $key): array
    {
        return $this->getContainer()->get(SitePageMenu::class)->getTree(1, null)[$key] ?? [];
    }

    /**
     * @return list<int>
     */
    private function groupIds(string ...$keys): array
    {
        return array_values(array_map(fn (string $key): int => (int) $this->connection->fetchOne('SELECT id FROM s_cms_static_groups WHERE `key` = ?', [$key]), $keys));
    }

    private function grouping(int $id): string
    {
        return (string) $this->connection->fetchOne('SELECT `grouping` FROM s_cms_static WHERE id = ?', [$id]);
    }

    /**
     * Main pages in the order of the menus.
     *
     * @param array<int>|null $only
     *
     * @return list<int>
     */
    private function order(?array $only = null): array
    {
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_cms_static WHERE parentID = 0 ORDER BY position, description, id'));

        return $only === null ? $ids : array_values(array_intersect($ids, $only));
    }
}
