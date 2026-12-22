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

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Banner\Banner;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Banners in the Admin API (docs/backend/banners-partners.md).
 */
class BannerApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const IMAGE = 'media/image/n5-banner.jpg';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->insertMedium('n5-banner', 'IMAGE', 'jpg', -2);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('banners-partners');
    }

    public function testCreatesReadsAndChangesABanner(): void
    {
        $this->signIn();
        [$category, $other] = $this->categories();
        $pages = $this->purged();
        $created = $this->create(['link' => '/n5-sale/', 'linkTarget' => '_blank', 'validFrom' => '2026-01-01 08:30:00', 'validTo' => '2099-12-31 20:00:00']);
        $id = (int) $created['id'];

        static::assertSame(['N5 Testbanner', $category, self::IMAGE, '/n5-sale/', '_blank', 'active'], [$created['description'], $created['categoryId'], $created['image'], $created['link'], $created['linkTarget'], $created['status']]);
        static::assertSame(['n5-banner', null], [$created['imageMedium']['name'], $created['imageProblem']]);
        static::assertContains('c' . $category, $pages());
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emarketing_banners WHERE id = ?', [$id]);
        static::assertIsArray($row);
        static::assertSame([self::IMAGE, 'jpg', '2026-01-01 08:30:00', $category], [$row['img'], $row['extension'], $row['valid_from'], (int) $row['categoryID']]);
        // The shop finds it
        $this->getContainer()->get('models')->clear();
        static::assertContains($id, $this->getContainer()->get('models')->getRepository(Banner::class)->getBannerIds($category));

        $pages = $this->purged();
        $changed = $this->requestJson(200, 'PUT', '/v1/banners/' . $id, ['changed' => $created['changed'], 'categoryId' => $other, 'link' => null, 'validFrom' => null, 'validTo' => null]);
        static::assertSame([$other, null, null, null, 'N5 Testbanner'], [$changed['categoryId'], $changed['link'], $changed['validFrom'], $changed['validTo'], $changed['description']]);
        static::assertNotSame($created['changed'], $changed['changed']);
        static::assertContains('c' . $category, $pages());
        static::assertContains('c' . $other, $pages());
        $row = $this->connection->fetchAssociative('SELECT link, valid_from, valid_to FROM s_emarketing_banners WHERE id = ?', [$id]);
        static::assertSame(['link' => '', 'valid_from' => null, 'valid_to' => null], $row);

        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/banners/' . $id, ['changed' => $created['changed'], 'description' => 'Other'])['code']);
        $this->requestJson(200, 'PUT', '/v1/banners/' . $id, ['changed' => null, 'force' => true, 'description' => 'N5 Umbenannt']);
        $this->requestJson(404, 'PUT', '/v1/banners/987654321', ['changed' => null]);
        $this->requestJson(404, 'GET', '/v1/banners/987654321');
        $this->requestJson(404, 'GET', '/v1/banners/987654321/statistic');
    }

    public function testInvalidFieldsAreNamed(): void
    {
        $this->signIn();
        $this->insertMedium('n5-text', 'PDF', 'pdf', -6);
        $banner = $this->create(['validFrom' => '2026-06-01 00:00:00']);
        $id = (int) $banner['id'];
        foreach ([
            [['categoryId' => 1], ['categoryId' => 'not_found']],
            [['categoryId' => 987654], ['categoryId' => 'not_found']],
            [['image' => 'media/image/n5-unknown.jpg'], ['image' => 'not_found']],
            [['image' => 'media/pdf/n5-text.pdf'], ['image' => 'not_image']],
            [['validTo' => '2026-05-31 23:59:59'], ['validTo' => 'before_start']],
            [['link' => 'https:'], ['link' => 'invalid']],
            [['attributes' => ['n5_unknown' => 1]], ['attributes.n5_unknown' => 'unknown']],
        ] as [$body, $errors]) {
            $problem = $this->requestJson(422, 'PUT', '/v1/banners/' . $id, $body + ['changed' => null, 'force' => true]);
            static::assertSame($errors, array_column($problem['errors'], 'code', 'field'));
        }
        static::assertSame($banner['changed'], $this->requestJson(200, 'GET', '/v1/banners/' . $id)['changed']);

        // Old values stay valid until they are changed
        $this->connection->update('s_emarketing_banners', ['img' => 'media/image/n5-gone.jpg', 'link_target' => '', 'categoryID' => 987654], ['id' => $id]);
        $answer = $this->requestJson(200, 'PUT', '/v1/banners/' . $id, ['changed' => null, 'force' => true, 'description' => 'N5 Alt', 'image' => 'media/image/n5-gone.jpg', 'categoryId' => 987654, 'linkTarget' => '']);
        static::assertSame(['N5 Alt', 'missing', null], [$answer['description'], $answer['imageProblem'], $answer['imageMedium']]);
        // The classic module accepts vector graphics, but they never have thumbnails
        $this->insertMedium('n5-vector', 'VECTOR', 'svg', -2);
        $this->connection->update('s_emarketing_banners', ['img' => 'media/vector/n5-vector.svg'], ['id' => $id]);
        static::assertSame('no_thumbnails', $this->requestJson(200, 'GET', '/v1/banners/' . $id)['imageProblem']);
        // An album without thumbnails
        $this->connection->update('s_media', ['albumID' => -10], ['path' => self::IMAGE]);
        $this->connection->update('s_media_album_settings', ['create_thumbnails' => 0], ['albumID' => -10]);
        static::assertSame('no_thumbnails', $this->requestJson(200, 'PUT', '/v1/banners/' . $id, ['changed' => null, 'force' => true, 'image' => self::IMAGE])['imageProblem']);
    }

    public function testListKnowsStatusAndClicks(): void
    {
        $this->signIn();
        [$category] = $this->categories();
        $active = (int) $this->create()['id'];
        $planned = (int) $this->create(['validFrom' => '2099-01-01 00:00:00'])['id'];
        $expired = (int) $this->create(['validTo' => '2020-01-01 00:00:00'])['id'];
        $today = new DateTimeImmutable('today');
        $this->views($active, $today, 10, 2);
        $this->views($active, $today->modify('-3 days'), 5, 1);
        $this->views($active, $today->modify('-60 days'), 100, 7);

        $list = $this->requestJson(200, 'GET', '/v1/banners?q=' . urlencode('N5 Testbanner') . '&filter[categoryId]=' . $category . '&limit=100');
        static::assertEquals([$active => 'active', $planned => 'planned', $expired => 'expired'], array_column($list['data'], 'status', 'id'));
        $row = array_column($list['data'], null, 'id')[$active];
        static::assertSame([115, 10], [$row['views'], $row['clicks']]);
        static::assertSame($this->connection->fetchOne('SELECT description FROM s_categories WHERE id = ?', [$category]), $row['category']);
        static::assertSame('IMAGE', $row['image']['type']);
        static::assertSame([$planned], array_column($this->requestJson(200, 'GET', '/v1/banners?filter[status]=planned&q=N5&sort=-clicks,status')['data'], 'id'));
        static::assertSame(2, $this->requestJson(200, 'GET', '/v1/banners/' . $active)['otherBanners']);
        static::assertSame(3, $this->requestJson(201, 'POST', '/v1/list-exports', ['list' => '/banners', 'format' => 'csv', 'columns' => [['name' => 'description', 'title' => 'D']], 'query' => 'q=N5+Testbanner'])['total']);

        $statistic = $this->requestJson(200, 'GET', '/v1/banners/' . $active . '/statistic');
        static::assertSame([15, 3, 30], [$statistic['views'], $statistic['clicks'], \count($statistic['days'])]);
        static::assertSame(['day' => $today->format('Y-m-d'), 'views' => 10, 'clicks' => 2], $statistic['days'][29]);
        $this->requestJson(400, 'GET', '/v1/banners/' . $active . '/statistic?from=2020-01-01&to=2026-01-01');
    }

    public function testDeletesWithViewsAndClicks(): void
    {
        $this->signIn();
        [$category] = $this->categories();
        $ids = [(int) $this->create()['id'], (int) $this->create()['id'], (int) $this->create()['id']];
        foreach ($ids as $id) {
            $this->views($id, new DateTimeImmutable('today'), 1, 1);
        }
        $pages = $this->purged();
        $this->requestJson(204, 'DELETE', '/v1/banners/' . $ids[0]);
        static::assertContains('c' . $category, $pages());
        $this->requestJson(404, 'DELETE', '/v1/banners/' . $ids[0]);
        $pages = $this->purged();
        static::assertSame(['deleted' => [$ids[1], $ids[2]], 'notFound' => [$ids[0]]], $this->requestJson(200, 'POST', '/v1/banners/delete', ['ids' => [$ids[0], $ids[1], $ids[2]]]));
        static::assertContains('c' . $category, $pages());
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_banners_statistics WHERE bannerID IN (?, ?, ?)', $ids));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function create(array $fields = []): array
    {
        return $this->requestJson(201, 'POST', '/v1/banners', $fields + ['description' => 'N5 Testbanner', 'categoryId' => $this->categories()[0], 'image' => self::IMAGE]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function categories(): array
    {
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE id > 1 AND parent IS NOT NULL ORDER BY id LIMIT 2'));
        static::assertCount(2, $ids);

        return [$ids[0], $ids[1]];
    }

    private function views(int $bannerId, DateTimeImmutable $day, int $views, int $clicks): void
    {
        $this->connection->insert('s_emarketing_banners_statistics', ['bannerID' => $bannerId, 'display_date' => $day->format('Y-m-d'), 'views' => $views, 'clicks' => $clicks]);
    }

    private function insertMedium(string $name, string $type, string $extension, int $albumId): void
    {
        $this->connection->insert('s_media', [
            'albumID' => $albumId, 'name' => $name, 'description' => '', 'path' => 'media/' . strtolower($type) . '/' . $name . '.' . $extension, 'type' => $type, 'extension' => $extension,
            'file_size' => 1, 'userID' => 1, 'created' => '2026-01-01',
        ]);
    }

    /**
     * Collects the pages removed from the HTTP cache from now on.
     *
     * @return callable(): list<string>
     */
    private function purged(): callable
    {
        $pages = [];
        $this->getContainer()->get('events')->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', static function (Enlight_Event_EventArgs $args) use (&$pages): void {
            $pages[] = (string) $args->get('cacheId');
        });

        return static function () use (&$pages): array {
            return $pages;
        };
    }
}
