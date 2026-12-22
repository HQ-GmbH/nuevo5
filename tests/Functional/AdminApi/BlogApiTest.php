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
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\ORMBacklogSubscriber;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Article\Article;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch\PluginAutoloader;

/**
 * Blog articles and comments in the Admin API (docs/backend/blog.md).
 */
class BlogApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const TARGET = 'sViewport=blog&sAction=detail&sCategory=%d&blogArticle=%d';

    private Connection $connection;

    /**
     * Blog category of the main shop, a category below it, another blog category and one for articles
     */
    private int $blog;

    private int $below;

    private int $other;

    private int $shopping;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->blog = $this->category('N5 Magazin', 3, '|3|');
        $this->below = $this->category('N5 Trends', $this->blog, '|' . $this->blog . '|3|');
        $this->other = $this->category('N5 Archiv', 3, '|3|');
        $this->shopping = $this->category('N5 Ware', 3, '|3|', false);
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
        $this->assertRoutesNeedPrivileges('blog');
    }

    public function testCreatesReadsAndChangesAnArticle(): void
    {
        $this->signIn();
        [$first, $second, $third] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 3");
        [$article, $further] = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 2');
        $author = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        $created = $this->create([
            'description' => "<p>\u{1F600}</p>", 'authorId' => $author, 'tags' => ['Küche ', 'Holz', 'holz'], 'mediaIds' => [$second, $first], 'articleIds' => [$article, $further], 'metaDescription' => 'Kurz',
        ]);
        $id = (int) $created['id'];
        static::assertSame([false, false, 0, $this->below, $author], [$created['active'], $created['planned'], $created['views'], $created['categoryId'], $created['authorId']]);
        static::assertSame('Deutsch > N5 Magazin > N5 Trends', $created['category']);
        static::assertSame('<p>&#x1F600;</p>', $created['description']);
        static::assertSame([['Küche', 'Holz'], [$second, $first], $second, [$article, $further]], [$created['tags'], $created['mediaIds'], $created['previewMediaId'], $created['articleIds']]);
        static::assertSame([], $created['addresses']);
        static::assertSame([$this->below, $author], array_map(intval(...), array_values($this->connection->fetchAssociative('SELECT category_id, author_id FROM s_blog WHERE id = ?', [$id]) ?: [])));
        static::assertNull($this->connection->fetchOne('SELECT shop_ids FROM s_blog WHERE id = ?', [$id]));
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_blog_attributes WHERE blog_id = ?', [$id]));

        // The marked picture goes, the next one becomes the preview; pictures in the order sent
        $this->startNewRequest();
        $changed = $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $created['changed'], 'active' => true, 'mediaIds' => [$third, $first], 'tags' => ['Holz', 'Neu'], 'articleIds' => [$further], 'shopIds' => [1], 'authorId' => null]);
        static::assertSame([[$third, $first], $third, ['Holz', 'Neu'], [$further], [1], null], [$changed['mediaIds'], $changed['previewMediaId'], $changed['tags'], $changed['articleIds'], $changed['shopIds'], $changed['authorId']]);
        static::assertSame(['|1|', null], array_values($this->connection->fetchAssociative('SELECT shop_ids, author_id FROM s_blog WHERE id = ?', [$id]) ?: []));
        static::assertEqualsCanonicalizing([$third, $first], array_column($changed['media'], 'mediaId'));
        // The SEO URL exists without the cron job
        static::assertSame([[1, true]], array_map(static fn (array $address): array => [$address['shopId'], $address['seo']], $changed['addresses']));
        static::assertStringContainsStringIgnoringCase('n5-beitrag', $changed['addresses'][0]['url']);

        $this->startNewRequest();
        $changed = $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $changed['changed'], 'previewMediaId' => $first]);
        static::assertSame([[$third, 0], [$first, 1]], array_map(static fn (array $row): array => array_map(intval(...), array_values($row)), $this->connection->fetchAllAssociative('SELECT media_id, preview FROM s_blog_media WHERE blog_id = ? ORDER BY id', [$id])));

        // Calls of the page are no change, tags of someone else are
        $this->connection->executeStatement('UPDATE s_blog SET views = 7 WHERE id = ?', [$id]);
        static::assertSame($changed['changed'], $this->requestJson(200, 'GET', '/v1/blog/articles/' . $id)['changed']);
        $this->connection->insert('s_blog_tags', ['blog_id' => $id, 'name' => 'Fremd']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $changed['changed'], 'title' => 'x'])['code']);
        $this->startNewRequest();
        $forced = $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => null, 'force' => true, 'title' => 'N5 Neu']);
        static::assertSame(['N5 Neu', ['Holz', 'Neu', 'Fremd'], 7], [$forced['title'], $forced['tags'], $forced['views']]);
    }

    public function testRejectsWhatDoesNotExist(): void
    {
        $this->signIn();
        $created = $this->create();
        $path = '/v1/blog/articles/' . $created['id'];
        $document = $this->media('PDF');
        $problem = $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'categoryId' => $this->shopping, 'authorId' => 987654, 'mediaIds' => [987654321], 'articleIds' => [987654321], 'title' => '']);
        static::assertEqualsCanonicalizing([['title', 'required'], ['categoryId', 'no_blog'], ['authorId', 'not_found'], ['mediaIds', 'not_found'], ['articleIds', 'not_found']], self::pairs($problem));
        static::assertSame([['mediaIds', 'not_image']], self::pairs($this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'mediaIds' => [$document]])));
        static::assertSame([['previewMediaId', 'not_found']], self::pairs($this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'previewMediaId' => $document])));
        static::assertSame([['title', 'required'], ['shortDescription', 'required'], ['categoryId', 'required']], self::pairs($this->requestJson(422, 'POST', '/v1/blog/articles', [])));
        $this->requestJson(400, 'PUT', $path, ['title' => 'without changed']);
        $this->requestJson(404, 'GET', '/v1/blog/articles/987654321');
        $this->requestJson(404, 'PUT', '/v1/blog/articles/987654321', ['changed' => null]);
        $this->requestJson(404, 'DELETE', '/v1/blog/articles/987654321');
        $this->requestJson(404, 'POST', '/v1/blog/articles/987654321/duplicate', ['title' => 'x']);
        $this->requestJson(400, 'POST', '/v1/blog/articles/delete', ['ids' => []]);
    }

    public function testListFindsArticlesOfABranch(): void
    {
        $this->signIn();
        $first = $this->create(['title' => 'N5 Eins', 'tags' => ['n5tag'], 'displayDate' => '2020-01-01 10:00', 'active' => true]);
        $second = $this->create(['title' => 'N5 Zwei', 'categoryId' => $this->other, 'displayDate' => '2099-01-01 10:00', 'active' => true, 'shopIds' => [2]]);
        $this->comment((int) $first['id'], false);
        $this->comment((int) $first['id'], true);
        $find = fn (string $query): array => array_column($this->requestJson(200, 'GET', '/v1/blog/articles?' . $query)['data'], 'id');

        static::assertSame([$first['id']], $find('filter[branchId]=' . $this->blog));
        static::assertSame([], $find('filter[categoryId]=' . $this->blog));
        static::assertSame([$second['id'], $first['id']], $find('q=N5&filter[branchId]=3&sort=-displayDate'));
        // The search stays within the category
        static::assertSame([], $find('q=N5+Zwei&filter[branchId]=' . $this->blog));
        static::assertSame([$first['id']], $find('q=n5tag'));
        static::assertSame([$second['id']], $find('q=N5&filter[planned]=1&filter[branchId]=3'));
        static::assertSame([$first['id']], $find('q=N5&filter[shopId]=1&filter[branchId]=3'));
        $row = $this->requestJson(200, 'GET', '/v1/blog/articles?filter[pendingComments][gt]=0&filter[branchId]=' . $this->blog)['data'][0];
        static::assertSame([1, 2, [], 'Deutsch > N5 Magazin > N5 Trends'], [$row['pendingComments'], $row['comments'], $row['shops'], $row['category']]);
        $this->requestJson(200, 'GET', '/v1/blog/articles/schema');
        // Planned: nobody sees it yet, so there is no address
        static::assertSame([true, []], [$second['planned'], $second['addresses']]);
    }

    public function testMovingRenewsBothCategoriesAndRedirectsTheFormerAddress(): void
    {
        $this->signIn();
        $created = $this->create(['active' => true]);
        $id = (int) $created['id'];
        $before = $this->paths(sprintf(self::TARGET, $this->below, $id), 1);
        static::assertCount(1, $before);
        $emotion = $this->emotion($this->blog);

        $this->startNewRequest();
        $moved = [];
        $renewed = $this->renewedBy(function () use ($id, $created, &$moved): void {
            $moved = $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $created['changed'], 'categoryId' => $this->other]);
        });
        static::assertSame([], array_diff(['c' . $this->below, 'c' . $this->blog, 'c' . $this->other, 'e' . $emotion], $renewed));
        static::assertSame([$this->other], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT category_id FROM s_blog WHERE id = ?', [$id])));

        static::assertSame([], $this->paths(sprintf(self::TARGET, $this->below, $id), 1));
        $target = sprintf(self::TARGET, $this->other, $id);
        static::assertCount(1, $this->paths($target, 1));
        // The former address leads to the new one
        static::assertSame($before, $this->paths($target, 0));
        static::assertSame([true], array_map(static fn (string $path): bool => str_ends_with($moved['addresses'][0]['url'], $path), $this->paths($target, 1)));
    }

    public function testTranslatingRenewsTheListsAbove(): void
    {
        $this->signIn();
        $created = $this->create(['active' => true]);
        $emotion = $this->emotion($this->blog);
        $path = '/v1/translations/blog-article/' . $created['id'] . '/2';
        $stored = $this->requestJson(200, 'GET', $path);
        $this->startNewRequest();
        $renewed = $this->renewedBy(function () use ($path, $stored): void {
            $this->requestJson(200, 'PUT', $path, ['changed' => $stored['changed'], 'values' => ['title' => 'N5 English']]);
        });
        static::assertSame([], array_diff(['c' . $this->below, 'c' . $this->blog, 'e' . $emotion], $renewed));
    }

    public function testDuplicatesWithTranslationsAndFreeTextFields(): void
    {
        $this->signIn();
        [$first, $second] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 2");
        $created = $this->create(['active' => true, 'tags' => ['a'], 'mediaIds' => [$first, $second], 'previewMediaId' => $second, 'shopIds' => [1]]);
        $id = (int) $created['id'];
        $this->connection->executeStatement("UPDATE s_blog_attributes SET attribute1 = 'n5' WHERE blog_id = ?", [$id]);
        $this->comment($id, true);
        $this->getContainer()->get('translation')->write(2, 'blog', $id, ['title' => 'English', 'description' => '<p>en</p>', 'plugin_key' => 'x']);
        $this->getContainer()->get('translation')->write(2, 's_blog_attributes', $id, ['__attribute_attribute1' => 'n5 en']);

        static::assertSame([['title', 'required']], self::pairs($this->requestJson(422, 'POST', '/v1/blog/articles/' . $id . '/duplicate', ['title' => ' '])));
        $this->startNewRequest();
        $copy = $this->requestJson(201, 'POST', '/v1/blog/articles/' . $id . '/duplicate', ['title' => 'Kopie']);
        static::assertSame(['Kopie', false, ['a'], [$first, $second], $second, [1], 0, 0], [$copy['title'], $copy['active'], $copy['tags'], $copy['mediaIds'], $copy['previewMediaId'], $copy['shopIds'], $copy['comments'], $copy['views']]);
        static::assertSame('n5', $this->connection->fetchOne('SELECT attribute1 FROM s_blog_attributes WHERE blog_id = ?', [$copy['id']]));
        static::assertEquals(['description' => '<p>en</p>', 'plugin_key' => 'x'], $this->getContainer()->get('translation')->read(2, 'blog', $copy['id']));
        static::assertSame('n5 en', $this->getContainer()->get('translation')->read(2, 's_blog_attributes', $copy['id'])['__attribute_attribute1'] ?? null);
    }

    public function testDeletesAndNamesLinks(): void
    {
        $this->signIn();
        [$medium] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        $linked = $this->create(['active' => true, 'title' => 'N5 Verlinkt', 'tags' => ['a'], 'mediaIds' => [$medium]]);
        $free = $this->create(['title' => 'N5 Frei', 'categoryId' => $this->other]);
        $id = (int) $linked['id'];
        $this->comment($id, true);
        $this->getContainer()->get('translation')->write(2, 'blog', $id, ['title' => 'English']);
        $this->connection->executeStatement('UPDATE s_cms_static SET html = CONCAT(html, ?) ORDER BY id LIMIT 1', ['<a href="{url controller=blog action=detail blogArticle=' . $id . '}">x</a>']);

        $this->startNewRequest();
        $problem = $this->requestJson(409, 'DELETE', '/v1/blog/articles/' . $id);
        static::assertSame(['in_use', 'shop-page', 'breaks', true], [$problem['code'], $problem['usages'][0]['type'], $problem['usages'][0]['effect'], $problem['forceable']]);

        $this->startNewRequest();
        $answer = [];
        $renewed = $this->renewedBy(function () use ($id, $free, &$answer): void {
            $answer = $this->requestJson(200, 'POST', '/v1/blog/articles/delete', ['ids' => [$free['id'], $id, 987654321]]);
        });
        static::assertSame([[$free['id']], [987654321], [['id' => $id, 'name' => 'N5 Verlinkt', 'forceable' => true]]], [$answer['deleted'], $answer['notFound'], $answer['inUse']]);
        static::assertContains('c' . $this->other, $renewed);

        $this->startNewRequest();
        $renewed = $this->renewedBy(function () use ($id): void {
            $this->requestJson(204, 'DELETE', '/v1/blog/articles/' . $id . '?force=1');
        });
        static::assertContains('c' . $this->blog, $renewed);
        foreach (['s_blog_comments', 's_blog_tags', 's_blog_media', 's_blog_attributes'] as $table) {
            static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE blog_id = ?', [$id]), $table);
        }
        static::assertFalse($this->connection->fetchOne("SELECT id FROM s_core_translations WHERE objecttype = 'blog' AND objectkey = ?", [$id]));
    }

    public function testComments(): void
    {
        $this->signInWithPrivileges(['blog' => ['read', 'create', 'comments']]);
        $created = $this->create(['active' => true]);
        $blogId = (int) $created['id'];
        $open = $this->comment($blogId, false);
        $shown = $this->comment($blogId, true);
        $foreign = $this->comment((int) $this->create(['title' => 'N5 Zwei'])['id'], false);

        $list = $this->requestJson(200, 'GET', '/v1/blog/comments?filter[blogId]=' . $blogId . '&q=N5&sort=id');
        static::assertSame([$open, $shown], array_column($list['data'], 'id'));
        // The search does not leave the article
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/blog/comments?filter[blogId]=' . $blogId . '&q=N5+Zwei')['data']);
        static::assertArrayNotHasKey('email', $list['data'][0]);
        // Complete: the export takes its texts from the list
        static::assertSame(str_repeat('Text ', 100), $list['data'][0]['comment']);
        static::assertSame([$open, $foreign], array_column($this->requestJson(200, 'GET', '/v1/blog/comments?filter[active]=0&q=n5-visitor@example.org&sort=id')['data'], 'id'));

        $comment = $this->requestJson(200, 'GET', '/v1/blog/comments/' . $open);
        static::assertSame(['n5-visitor@example.org', 7.0, 1, false], [$comment['email'], (float) $comment['points'], $comment['shopId'], $comment['active']]);
        $this->startNewRequest();
        $renewed = $this->renewedBy(function () use ($open, $comment): void {
            $saved = $this->requestJson(200, 'PUT', '/v1/blog/comments/' . $open, ['changed' => $comment['changed'], 'active' => true, 'shopId' => 2]);
            static::assertSame([true, 2, 'English'], [$saved['active'], $saved['shopId'], $saved['shop']]);
        });
        static::assertSame([], array_diff(['c' . $this->below, 'c' . $this->blog], $renewed));
        $this->startNewRequest();
        $saved = $this->requestJson(200, 'PUT', '/v1/blog/comments/' . $open, ['changed' => null, 'force' => true, 'shopId' => null]);
        static::assertNull($saved['shopId']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/blog/comments/' . $open, ['changed' => $comment['changed'], 'active' => false])['code']);
        static::assertSame([['shopId', 'not_found'], ['email', 'unknown']], self::pairs($this->requestJson(422, 'PUT', '/v1/blog/comments/' . $open, ['changed' => null, 'force' => true, 'shopId' => 987654, 'email' => 'x'])));

        $this->startNewRequest();
        static::assertSame([$shown, $foreign], $this->requestJson(200, 'POST', '/v1/blog/comments/status', ['ids' => [$foreign, $shown, 987654321], 'active' => true])['updated']);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_blog_comments WHERE active = 0 AND id IN (?, ?)', [$shown, $foreign]));
        $this->startNewRequest();
        $renewed = $this->renewedBy(function () use ($open, $shown): void {
            static::assertSame([$open, $shown], $this->requestJson(200, 'POST', '/v1/blog/comments/delete', ['ids' => [$shown, $open]])['deleted']);
        });
        static::assertContains('c' . $this->below, $renewed);
        $this->requestJson(404, 'GET', '/v1/blog/comments/' . $open);
        $this->requestJson(404, 'PUT', '/v1/blog/comments/' . $open, ['changed' => null]);
        static::assertSame(0, $this->requestJson(200, 'GET', '/v1/blog/articles/' . $blogId)['comments']);
    }

    /**
     * An article of the Ext JS module can have several marked pictures or none.
     */
    public function testRepairsThePreviewPicture(): void
    {
        $this->signIn();
        [$first, $second] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 2");
        $created = $this->create(['mediaIds' => [$first, $second]]);
        $id = (int) $created['id'];
        foreach ([1 => 'UPDATE s_blog_media SET preview = 1 WHERE blog_id = ?', 0 => 'UPDATE s_blog_media SET preview = 0 WHERE blog_id = ?'] as $query) {
            $this->connection->executeStatement($query, [$id]);
            $this->startNewRequest();
            static::assertSame($first, $this->requestJson(200, 'GET', '/v1/blog/articles/' . $id)['previewMediaId']);
            $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => null, 'force' => true, 'active' => false]);
            static::assertSame([$first], $this->ids('SELECT media_id FROM s_blog_media WHERE preview = 1 AND blog_id = ' . $id));
        }
        $options = $this->requestJson(200, 'GET', '/v1/blog/form-options');
        static::assertSame('', $options['templates'][0]['id']);
        static::assertSame(['id', 'name'], array_keys($options['authors'][0]));
        $categories = array_column($options['categories'], null, 'id');
        static::assertSame([$this->blog, 'Deutsch > N5 Magazin > N5 Trends', true], [$categories[$this->below]['parentId'], $categories[$this->below]['path'], $categories[$this->below]['blog']]);
        // Only on the way to a blog category
        static::assertFalse($categories[3]['blog']);
        static::assertArrayNotHasKey($this->shopping, $categories);
    }

    /**
     * The row of a picture stays if its medium was deleted without the model.
     */
    public function testAPictureWithoutItsMediumIsNoPreview(): void
    {
        $this->signIn();
        [$first, $second] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 2");
        $id = (int) $this->create(['mediaIds' => [$first, $second]])['id'];
        $this->connection->executeStatement('UPDATE s_blog_media SET media_id = 987654321 WHERE preview = 1 AND blog_id = ?', [$id]);
        $this->startNewRequest();
        $article = $this->requestJson(200, 'GET', '/v1/blog/articles/' . $id);
        static::assertSame([[987654321, $second], $second], [$article['mediaIds'], $article['previewMediaId']]);
        $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $article['changed'], 'title' => 'N5 Neu']);
        static::assertSame([$second], $this->ids('SELECT media_id FROM s_blog_media WHERE preview = 1 AND blog_id = ' . $id));

        // The form offers the missing picture as the next preview if it is the first one left
        $this->startNewRequest();
        $changed = $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => null, 'force' => true, 'mediaIds' => [987654321, $first], 'previewMediaId' => 987654321]);
        static::assertSame([[$first], $first], [$changed['mediaIds'], $changed['previewMediaId']]);
    }

    /**
     * Plugins listen to the events of the model. The Ext JS module triggers them with every save.
     */
    public function testEverySaveTriggersTheEventsOfTheModel(): void
    {
        $this->signIn();
        [$medium] = $this->ids("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        $id = (int) $this->create()['id'];
        $date = $this->connection->fetchOne('SELECT display_date FROM s_blog WHERE id = ?', [$id]);
        $this->connection->delete('s_attribute_configuration', ['table_name' => 's_blog_attributes', 'column_name' => 'attribute1']);
        $this->connection->insert('s_attribute_configuration', ['table_name' => 's_blog_attributes', 'column_name' => 'attribute1', 'column_type' => 'string', 'position' => 0, 'translatable' => 0, 'display_in_backend' => 1, 'custom' => 0]);
        $updated = 0;
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware\Models\Blog\Blog::postUpdate', static function () use (&$updated): void {
            ++$updated;
        });
        $events->registerListener($handler);
        try {
            foreach ([['tags' => ['Neu']], ['mediaIds' => [$medium]], ['attributes' => ['attribute1' => 'n5']]] as $index => $change) {
                $this->startNewRequest();
                $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, $change + ['changed' => null, 'force' => true]);
                static::assertSame($index + 1, $updated, (string) array_key_first($change));
            }
        } finally {
            $events->removeListener($handler);
        }
        static::assertSame($date, $this->connection->fetchOne('SELECT display_date FROM s_blog WHERE id = ?', [$id]));
        static::assertSame('n5', $this->connection->fetchOne('SELECT attribute1 FROM s_blog_attributes WHERE blog_id = ?', [$id]));
    }

    /**
     * The enclosed search plugin notes changed articles for its index.
     */
    public function testChangesReachTheSearchIndex(): void
    {
        PluginAutoloader::register();
        $this->signIn();
        // A request of the Admin API has no shop, and the search index must not need one
        $this->getContainer()->reset('shop');
        $this->getContainer()->reset('shopware_elastic_search.backlog_processor');
        $manager = $this->getContainer()->get('models')->getEventManager();
        $subscriber = new ORMBacklogSubscriber($this->getContainer());
        $this->connection->executeStatement('DELETE FROM s_es_backlog');
        $manager->addEventSubscriber($subscriber);
        try {
            $id = (int) $this->create()['id'];
            $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => null, 'force' => true, 'tags' => ['Neu']]);
            $this->startNewRequest();
            $this->requestJson(204, 'DELETE', '/v1/blog/articles/' . $id);
        } finally {
            $manager->removeEventSubscriber($subscriber);
        }
        $entries = $this->connection->fetchAllAssociative("SELECT event, payload FROM s_es_backlog WHERE event LIKE 'blog%' ORDER BY id");
        static::assertSame(['blog_inserted', 'blog_updated', 'blog_deleted'], array_values(array_unique(array_column($entries, 'event'))));
        static::assertSame(['{"id":' . $id . '}'], array_values(array_unique(array_column($entries, 'payload'))));
    }

    public function testAssignsBlogArticlesToAProduct(): void
    {
        $this->signIn();
        [$product, $further] = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 2');
        $this->connection->delete('s_blog_assigned_articles', ['article_id' => $product]);
        $first = (int) $this->create(['title' => 'N5 Eins', 'active' => true, 'articleIds' => [$further, $product]])['id'];
        $second = (int) $this->create(['title' => 'N5 Zwei', 'active' => true, 'categoryId' => $this->other, 'displayDate' => '2999-01-01 08:00', 'articleIds' => [$further]])['id'];
        $path = '/v1/articles/' . $product . '/blog-articles';

        $read = $this->requestJson(200, 'GET', $path);
        static::assertSame([['id' => $first, 'title' => 'N5 Eins', 'active' => true, 'planned' => false, 'displayDate' => '2020-02-01 08:00:00', 'category' => 'Deutsch > N5 Magazin > N5 Trends']], $read['blogArticles']);
        static::assertSame([[], true], [$read['shops'], $read['canSave']]);
        $this->connection->update('s_core_config_elements', ['value' => 'b:1;'], ['name' => 'nuevo5ProductBlogActive']);
        static::assertNotEmpty($this->requestJson(200, 'GET', $path)['shops']);

        $updated = [];
        $handler = new Enlight_Event_Handler_Default('Shopware\\Models\\Blog\\Blog::postUpdate', static function (Enlight_Event_EventArgs $args) use (&$updated): void {
            $updated[] = (int) $args->get('entity')->getId();
        });
        $this->getContainer()->get('events')->registerListener($handler);
        $this->startNewRequest();
        $saved = [];
        try {
            $renewed = $this->renewedBy(function () use ($path, $read, $second, &$saved): void {
                $saved = $this->requestJson(200, 'PUT', $path, ['changed' => $read['changed'], 'blogArticleIds' => [$second]]);
            });
        } finally {
            $this->getContainer()->get('events')->removeListener($handler);
        }
        static::assertEqualsCanonicalizing([$first, $second], $updated);
        static::assertSame([[$second, true]], array_map(static fn (array $row): array => [$row['id'], $row['planned']], $saved['blogArticles']));
        static::assertSame([], array_diff(['a' . $product, 'c' . $this->below, 'c' . $this->blog, 'c' . $this->other], $renewed));
        // The other products stay
        static::assertSame([$further], $this->requestJson(200, 'GET', '/v1/blog/articles/' . $first)['articleIds']);
        static::assertSame([$further, $product], $this->requestJson(200, 'GET', '/v1/blog/articles/' . $second)['articleIds']);

        // Changed in the blog meanwhile
        $this->connection->insert('s_blog_assigned_articles', ['blog_id' => $first, 'article_id' => $product]);
        $this->startNewRequest();
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $saved['changed'], 'blogArticleIds' => []])['code']);
        $this->startNewRequest();
        static::assertSame([], $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'blogArticleIds' => []])['blogArticles']);
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_blog_assigned_articles WHERE article_id = ?', [$product]));
    }

    public function testRejectsInvalidAssignments(): void
    {
        $this->signIn();
        $product = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 1')[0];
        $this->connection->delete('s_blog_assigned_articles', ['article_id' => $product]);
        $blog = (int) $this->create()['id'];
        $path = '/v1/articles/' . $product . '/blog-articles';
        foreach ([[[987654321], 'not_found'], [['x'], 'type'], [range(1, 201), 'too_many']] as [$ids, $code]) {
            static::assertSame([['blogArticleIds', $code]], self::pairs($this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'blogArticleIds' => $ids])));
        }
        static::assertEqualsCanonicalizing([['blogArticleIds', 'required'], ['title', 'unknown']], self::pairs($this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'title' => 'x'])));
        for ($index = 1; $index <= 200; ++$index) {
            $this->connection->insert('s_blog_assigned_articles', ['blog_id' => $blog, 'article_id' => 900000 + $index]);
        }
        static::assertSame([['blogArticleIds', 'full']], self::pairs($this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'blogArticleIds' => [$blog]])));
        $this->requestJson(400, 'PUT', $path, ['blogArticleIds' => []]);
        $this->requestJson(404, 'GET', '/v1/articles/987654321/blog-articles');
        $this->requestJson(404, 'PUT', '/v1/articles/987654321/blog-articles', ['changed' => null, 'blogArticleIds' => []]);
    }

    public function testAssignmentsNeedBothPrivileges(): void
    {
        $path = '/v1/articles/' . $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 1')[0] . '/blog-articles';
        $this->signInWithPrivileges(['blog' => ['read', 'update']]);
        $this->requestJson(403, 'GET', $path);
        $this->requestJson(403, 'PUT', $path, ['changed' => null, 'force' => true, 'blogArticleIds' => []]);
        $this->signInWithPrivileges(['blog' => ['read'], 'article' => ['read', 'save']]);
        static::assertFalse($this->requestJson(200, 'GET', $path)['canSave']);
        $this->requestJson(403, 'PUT', $path, ['changed' => null, 'force' => true, 'blogArticleIds' => []]);
    }

    /**
     * The Ext JS module and plugins save through the model without this API.
     */
    public function testTheCachePluginRenewsProductsAssignedElsewhere(): void
    {
        $models = $this->getContainer()->get('models');
        [$first, $second] = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 2');
        $this->signIn();
        $id = (int) $this->create(['articleIds' => [$first]])['id'];
        $plugin = Shopware()->Plugins()->Core()->HttpCache();
        $buffer = [];
        $handler = new Enlight_Event_Handler_Default('Shopware\\Models\\Blog\\Blog::postUpdate', static function (Enlight_Event_EventArgs $args) use ($plugin, &$buffer): void {
            $plugin->onPostPersist($args);
            $buffer = (new ReflectionProperty($plugin, 'cacheInvalidationBuffer'))->getValue($plugin);
        });
        $this->getContainer()->get('events')->registerListener($handler);
        try {
            $article = $models->find(Blog::class, $id);
            static::assertNotNull($article);
            $article->setTitle('N5 Klassisch');
            $article->getAssignedArticles()->add($models->find(Article::class, $second));
            $models->flush();
            $assigned = array_keys($buffer);
            // The cached pages carry the former category
            $article->setCategoryId($this->other);
            $models->flush();
            $moved = array_keys($buffer);
            // Without a former category they carry none
            $this->connection->executeStatement('UPDATE s_blog SET category_id = NULL WHERE id = ?', [$id]);
            $models->clear();
            $article = $models->find(Blog::class, $id);
            static::assertNotNull($article);
            $article->setCategoryId($this->below);
            $models->flush();
            $placed = array_keys($buffer);
        } finally {
            $this->getContainer()->get('events')->removeListener($handler);
        }
        static::assertEqualsCanonicalizing(['c' . $this->below, 'a' . $second], $assigned);
        static::assertEqualsCanonicalizing(['c' . $this->below, 'c' . $this->other], $moved);
        static::assertEqualsCanonicalizing(['c' . $this->below, 'a' . $first, 'a' . $second], $placed);
    }

    public function testRenewsProductsWhenAnArticleGetsItsFirstCategory(): void
    {
        $this->signIn();
        $product = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 1')[0];
        $id = (int) $this->create(['articleIds' => [$product]])['id'];
        $this->connection->executeStatement('UPDATE s_blog SET category_id = NULL WHERE id = ?', [$id]);
        $changed = $this->requestJson(200, 'GET', '/v1/blog/articles/' . $id)['changed'];
        $this->startNewRequest();
        static::assertContains('a' . $product, $this->renewedBy(fn (): array => $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $id, ['changed' => $changed, 'categoryId' => $this->below])));
    }

    /**
     * Pages of products carry the id of the blog category only once they are assigned.
     */
    public function testRenewsNewlyAssignedProducts(): void
    {
        $this->signIn();
        [$first, $second] = $this->ids('SELECT id FROM s_articles ORDER BY id LIMIT 2');
        $created = [];
        $renewed = $this->renewedBy(function () use ($first, &$created): void {
            $created = $this->create(['articleIds' => [$first]]);
        });
        static::assertContains('a' . $first, $renewed);
        $renewed = $this->renewedBy(fn (): array => $this->requestJson(200, 'PUT', '/v1/blog/articles/' . $created['id'], ['changed' => $created['changed'], 'articleIds' => [$first, $second]]));
        static::assertContains('a' . $second, $renewed);
        $this->startNewRequest();
        static::assertContains('a' . $first, $this->renewedBy(fn (): array => $this->requestJson(201, 'POST', '/v1/blog/articles/' . $created['id'] . '/duplicate', ['title' => 'N5 Kopie'])));
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function create(array $fields = []): array
    {
        $this->startNewRequest();
        $article = $this->requestJson(201, 'POST', '/v1/blog/articles', $fields + ['title' => 'N5 Beitrag', 'shortDescription' => 'Kurz', 'categoryId' => $this->below, 'displayDate' => '2020-02-01 08:00']);
        $this->startNewRequest();

        return $article;
    }

    private function category(string $name, int $parent, string $path, bool $blog = true): int
    {
        $this->connection->insert('s_categories', ['parent' => $parent, 'path' => $path, 'description' => $name, '`left`' => 0, '`right`' => 0, 'level' => 0, 'added' => '2020-01-01', 'changed' => '2020-01-01', 'active' => 1, 'blog' => (int) $blog, 'hidefilter' => 0, 'hidetop' => 0]);

        return (int) $this->connection->lastInsertId();
    }

    private function comment(int $blogId, bool $active): int
    {
        $this->connection->insert('s_blog_comments', ['blog_id' => $blogId, 'name' => 'N5 Besuch', 'headline' => 'N5', 'comment' => str_repeat('Text ', 100), 'creation_date' => '2026-01-02 03:04:05', 'active' => (int) $active, 'email' => 'n5-visitor@example.org', 'points' => 7, 'shop_id' => 1]);

        return (int) $this->connection->lastInsertId();
    }

    private function media(string $type): int
    {
        $this->connection->insert('s_media', ['albumID' => -10, 'name' => 'n5-blog', 'description' => '', 'path' => 'media/pdf/n5-blog.pdf', 'type' => $type, 'extension' => 'pdf', 'file_size' => 1, 'userID' => 1, 'created' => '2020-01-01']);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * Shopping world with a blog element for the category.
     */
    private function emotion(int $categoryId): int
    {
        $id = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_emotion');
        $field = $this->connection->fetchAssociative("SELECT id, componentID FROM s_library_component_field WHERE name = 'blog_entry_selection'");
        static::assertIsArray($field);
        $this->connection->insert('s_emotion_element_value', ['emotionID' => $id, 'elementID' => 1, 'componentID' => (int) $field['componentID'], 'fieldID' => (int) $field['id'], 'value' => (string) $categoryId]);

        return $id;
    }

    /**
     * @return list<string>
     */
    private function paths(string $target, int $main): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND main = ? AND subshopID = 1 ORDER BY id', [$target, $main]));
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($query));
    }

    /**
     * @param array<string, mixed> $problem
     *
     * @return list<array{string, string}>
     */
    private static function pairs(array $problem): array
    {
        return array_values(array_map(static fn (array $error): array => [(string) $error['field'], (string) $error['code']], $problem['errors']));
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
}
