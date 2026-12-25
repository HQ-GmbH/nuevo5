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

namespace Shopware\Tests\Functional\Components\Blog;

use Doctrine\DBAL\Connection;
use Enlight_Controller_Request_RequestTestCase;
use Nuevo5\Components\Blog\ProductBlogArticles;
use Nuevo5\Components\Blog\ProductBlogDate;
use Nuevo5\Components\Dbal\Connection as NuevoConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Service\BlogServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;

/**
 * Which blog articles the product page shows (docs/backend/blog.md).
 *
 * @phpstan-type BlogArticleValues array{title?: string, active?: int, views?: int|null, display_date?: string, category_id?: int, shop_ids?: string|null}
 * @phpstan-type CategoryValues array{active?: int, blog?: int, shops?: string|null}
 */
class ProductBlogArticlesTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PRODUCT = 2;

    private Connection $connection;

    /**
     * Blog category of the main shop and one below it
     */
    private int $blog;

    private int $below;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->delete('s_blog_assigned_articles', ['article_id' => self::PRODUCT]);
        $this->blog = $this->category($this->mainCategory(), '|' . $this->mainCategory() . '|');
        $this->below = $this->category($this->blog, '|' . $this->blog . '|' . $this->mainCategory() . '|');
    }

    public function testIsSwitchedOffByDefault(): void
    {
        static::assertSame(
            [ProductBlogArticles::CONFIG_ACTIVE => 'b:0;', ProductBlogArticles::CONFIG_LIMIT => 'i:3;', ProductBlogArticles::CONFIG_SORTING => 's:6:"newest";'],
            $this->connection->fetchAllKeyValue("SELECT name, value FROM s_core_config_elements WHERE name LIKE 'nuevo5ProductBlog%' ORDER BY position")
        );
        $this->blogArticle();
        static::assertSame(['articles' => [], 'categoryIds' => []], $this->load([ProductBlogArticles::CONFIG_ACTIVE => false]));
    }

    public function testShowsAnArticleWithItsAddress(): void
    {
        $id = $this->blogArticle(['title' => 'N5 Holz pflegen']);
        $result = $this->load();
        static::assertSame([$id], array_column($result['articles'], 'id'));
        static::assertSame('N5 Holz pflegen', $result['articles'][0]['title']);
        static::assertStringContainsString('blogArticle=' . $id, str_replace('/blogArticle/', 'blogArticle=', (string) $result['articles'][0]['link']));
        // Not the main category: that would renew the page with every change of the shop
        static::assertEqualsCanonicalizing([$this->below, $this->blog], $result['categoryIds']);
    }

    /**
     * @param BlogArticleValues $article
     * @param CategoryValues    $category
     * @param CategoryValues    $above
     */
    #[DataProvider('hidden')]
    public function testHidesWhatVisitorsDoNotSee(array $article, array $category = [], array $above = []): void
    {
        $visible = $this->blogArticle();
        $path = '|' . $this->mainCategory() . '|';
        $parent = $this->category($this->mainCategory(), $path, $above);
        $own = $this->category($parent, '|' . $parent . $path, $category);
        $this->blogArticle($article + ['category_id' => $own]);
        $result = $this->load();
        static::assertSame([$visible], array_column($result['articles'], 'id'));
        // The page is renewed as soon as it becomes visible
        static::assertContains($article['category_id'] ?? $own, $result['categoryIds']);
    }

    /**
     * @return iterable<string, array{0: BlogArticleValues, 1?: CategoryValues, 2?: CategoryValues}>
     */
    public static function hidden(): iterable
    {
        yield 'inactive' => [['active' => 0]];
        yield 'planned' => [['display_date' => '2999-01-01 00:00:00']];
        yield 'other shop' => [['shop_ids' => '|2|']];
        yield 'inactive category' => [[], ['active' => 0]];
        yield 'inactive category above' => [[], [], ['active' => 0]];
        yield 'category of another shop' => [[], ['shops' => '|2|']];
        yield 'no blog category' => [[], ['blog' => 0]];
        yield 'main category of another shop' => [['category_id' => 39]];
        yield 'missing category' => [['category_id' => 987654321]];
    }

    public function testHidesCategoriesClosedToTheCustomerGroup(): void
    {
        $this->blogArticle();
        $this->connection->insert('s_categories_avoid_customergroups', ['categoryID' => $this->blog, 'customergroupID' => 1]);
        static::assertSame([], $this->load()['articles']);
        $this->connection->update('s_categories_avoid_customergroups', ['customergroupID' => 2], ['categoryID' => $this->blog]);
        static::assertCount(1, $this->load()['articles']);
        static::assertSame([], $this->load([], 'H')['articles']);
    }

    public function testATranslationCanHideAnArticle(): void
    {
        // Texts of the default shop are not translated, so this needs the English one
        $main = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE id = 2');
        $id = $this->blogArticle(['category_id' => $this->category($main, '|' . $main . '|')]);
        $this->connection->insert('s_core_translations', ['objecttype' => 'blog', 'objectdata' => serialize(['title' => 'N5 translated']), 'objectkey' => $id, 'objectlanguage' => '2', 'dirty' => 1]);
        static::assertSame(['N5 translated'], array_column($this->load([], 'EK', 2)['articles'], 'title'));
        $this->connection->update('s_core_translations', ['objectdata' => serialize(['title' => 'N5 translated', 'active' => '0'])], ['objecttype' => 'blog', 'objectkey' => $id]);
        static::assertSame([], $this->load([], 'EK', 2)['articles']);
    }

    public function testOrderAndLimit(): void
    {
        $old = $this->blogArticle(['display_date' => '2020-01-01 00:00:00', 'views' => 5]);
        $new = $this->blogArticle(['display_date' => '2022-01-01 00:00:00', 'views' => null]);
        $middle = $this->blogArticle(['display_date' => '2021-01-01 00:00:00', 'views' => 9]);
        $ids = fn (array $config): array => array_column($this->load($config)['articles'], 'id');
        static::assertSame([$new, $middle, $old], $ids([]));
        static::assertSame([$old, $middle, $new], $ids([ProductBlogArticles::CONFIG_SORTING => 'oldest']));
        static::assertSame([$middle, $old, $new], $ids([ProductBlogArticles::CONFIG_SORTING => 'popular']));
        static::assertSame([$new, $middle, $old], $ids([ProductBlogArticles::CONFIG_SORTING => 'views; DROP']));
        static::assertSame([$new, $middle], $ids([ProductBlogArticles::CONFIG_LIMIT => 2]));
        // An invalid number gives the default, a large one the maximum
        static::assertSame([$new, $middle, $old], $ids([ProductBlogArticles::CONFIG_LIMIT => 0]));
        for ($index = 0; $index < ProductBlogArticles::MAX_LIMIT; ++$index) {
            $this->blogArticle();
        }
        static::assertCount(ProductBlogArticles::MAX_LIMIT, $ids([ProductBlogArticles::CONFIG_LIMIT => 500]));
    }

    public function testTheNumberOfQueriesDoesNotGrow(): void
    {
        $this->blogArticle();
        $this->load();
        $one = $this->queries();
        for ($index = 0; $index < 9; ++$index) {
            $this->blogArticle(['category_id' => $index % 2 === 0 ? $this->blog : $this->below]);
        }
        static::assertSame($one, $this->queries());
    }

    public function testCacheEndsWithTheNextPlannedArticle(): void
    {
        $this->blogArticle();
        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setParam('sArticle', (string) self::PRODUCT);
        $date = fn (bool $active): ?string => (new ProductBlogDate($this->connection, $this->config([ProductBlogArticles::CONFIG_ACTIVE => $active])))->getInvalidationDate($request)?->format('Y-m-d H:i:s');
        static::assertNull($date(true));
        $this->blogArticle(['display_date' => '2999-01-02 03:04:05']);
        $this->blogArticle(['display_date' => '2999-02-01 00:00:00']);
        $this->blogArticle(['display_date' => '2998-01-01 00:00:00', 'active' => 0]);
        static::assertSame('2999-01-02 03:04:05', $date(true));
        static::assertNull($date(false));
    }

    public function testSnippetsMatchBetweenLanguages(): void
    {
        $root = \dirname(__DIR__, 4);
        $sections = parse_ini_file($root . '/snippets/frontend/detail/blog_articles.ini', true, \INI_SCANNER_RAW);
        static::assertIsArray($sections);
        static::assertSame(array_keys($sections['de_DE']), array_keys($sections['en_GB']));
        preg_match_all('/\{s name="([A-Za-z0-9_]+)"/', (string) file_get_contents($root . '/themes/Frontend/Bare/frontend/detail/blog_articles.tpl'), $matches);
        static::assertSame(array_keys($sections['de_DE']), $matches[1]);
    }

    private function queries(): int
    {
        $count = fn (): int => (int) ($this->connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'") ?: ['Value' => 0])['Value'];
        // Nothing remembered from before, or the first measurement counts fewer queries (addresses of the same articles)
        static::assertInstanceOf(NuevoConnection::class, $this->connection);
        $this->connection->referenceRows()->clear();
        $before = $count();
        $this->load([ProductBlogArticles::CONFIG_LIMIT => ProductBlogArticles::MAX_LIMIT]);

        return $count() - $before;
    }

    /**
     * @param array<string, bool|int|string> $config
     *
     * @return array{articles: list<array<string, mixed>>, categoryIds: list<int>}
     */
    private function load(array $config = [], string $customerGroup = 'EK', int $shopId = 1): array
    {
        $container = $this->getContainer();
        $subject = new ProductBlogArticles(
            $this->connection,
            $container->get(BlogServiceInterface::class),
            $container->get('legacy_struct_converter'),
            $container->get('router'),
            $container->get('translation'),
            $this->config($config + [ProductBlogArticles::CONFIG_ACTIVE => true, ProductBlogArticles::CONFIG_LIMIT => 3, ProductBlogArticles::CONFIG_SORTING => 'newest'])
        );

        return $subject->load(self::PRODUCT, $container->get(ContextServiceInterface::class)->createShopContext($shopId, null, $customerGroup));
    }

    /**
     * @param array<string, bool|int|string> $values
     */
    private function config(array $values): Shopware_Components_Config
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnCallback(static fn (string $name): bool|int|string|null => $values[$name] ?? null);

        return $config;
    }

    /**
     * @param BlogArticleValues $values
     */
    private function blogArticle(array $values = []): int
    {
        $values += ['title' => 'N5 Beitrag', 'active' => 1, 'views' => 0, 'display_date' => '2020-02-01 08:00:00', 'category_id' => $this->below, 'shop_ids' => null];
        $this->connection->insert('s_blog', [
            'title' => $values['title'], 'active' => $values['active'], 'short_description' => 'Kurz', 'description' => '', 'views' => $values['views'],
            'display_date' => $values['display_date'], 'category_id' => $values['category_id'], 'template' => '', 'shop_ids' => $values['shop_ids'],
        ]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_blog_assigned_articles', ['blog_id' => $id, 'article_id' => self::PRODUCT]);

        return $id;
    }

    /**
     * @param CategoryValues $values
     */
    private function category(int $parent, string $path, array $values = []): int
    {
        $values += ['active' => 1, 'blog' => 1, 'shops' => null];
        $this->connection->insert('s_categories', ['parent' => $parent, 'path' => $path, 'description' => 'N5 Blog', '`left`' => 0, '`right`' => 0, 'level' => 0, 'added' => '2020-01-01', 'changed' => '2020-01-01', 'active' => $values['active'], 'blog' => $values['blog'], 'shops' => $values['shops'], 'hidefilter' => 0, 'hidetop' => 0]);

        return (int) $this->connection->lastInsertId();
    }

    private function mainCategory(): int
    {
        return (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE id = 1');
    }
}
