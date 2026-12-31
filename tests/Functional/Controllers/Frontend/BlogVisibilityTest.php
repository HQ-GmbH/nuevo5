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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Exception;
use Nuevo5\Components\Blog\BlogVisibility;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\EmotionBundle\ComponentHandler\BlogComponentHandler;
use Shopware\Bundle\EmotionBundle\ComponentHandler\CategoryTeaserComponentHandler;
use Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementConfig;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\SitemapBundle\Provider\BlogUrlProvider;
use Shopware\Bundle\StoreFrontBundle\Service\BlogServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CategoryServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\HttpCache\InvalidationDate\BlogListingDate;
use Shopware\Components\HttpCache\UrlProvider\BlogProvider;
use Shopware\Components\Routing\Context;
use Shopware\Components\Routing\RouterInterface;
use Shopware\Components\SitemapXMLRepository;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Translation;

/**
 * Listing, detail page, comments, emotions and sitemap show a blog article under the same conditions.
 */
class BlogVisibilityTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ARTICLE = 3;

    private const CATEGORY = 17;

    private const SHOP = 1;

    /**
     * @return iterable<string, array{0: list<string>, 1?: bool}> statements, listing itself not available
     */
    public static function hiddenArticles(): iterable
    {
        yield 'display date in the future' => [['UPDATE s_blog SET display_date = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE id = 3']];
        yield 'article inactive' => [['UPDATE s_blog SET active = 0 WHERE id = 3']];
        yield 'article of another shop' => [['UPDATE s_blog SET shop_ids = "|2|" WHERE id = 3']];
        yield 'switched off by the translation' => [['INSERT INTO s_core_translations (objecttype, objectkey, objectlanguage, objectdata) VALUES ("blog", 3, "1", \'a:2:{s:5:"title";s:2:"n5";s:6:"active";b:0;}\')']];
        yield 'category inactive' => [['UPDATE s_categories SET active = 0 WHERE id = 17'], true];
        yield 'category without blog' => [['UPDATE s_categories SET blog = 0 WHERE id = 17'], true];
        yield 'category of another shop' => [['UPDATE s_categories SET shops = "|2|" WHERE id = 17'], true];
        yield 'category of another main category' => [['UPDATE s_categories SET parent = 39, path = "|39|" WHERE id = 17'], true];
        yield 'category blocked for the customer group' => [['INSERT INTO s_categories_avoid_customergroups (categoryID, customergroupID) VALUES (17, 1)'], true];
    }

    public function testVisibleArticleIsShownEverywhere(): void
    {
        $this->dispatch('/blog/detail/?blogArticle=' . self::ARTICLE);
        static::assertSame(200, $this->Response()->getHttpResponseCode());
        static::assertSame(self::ARTICLE, (int) $this->View()->getAssign('sArticle')['id']);

        static::assertContains(self::ARTICLE, $this->listedArticles('sPerPage=100'));
        static::assertSame(array_fill_keys(['emotion', 'teaser', 'sitemap', 'mobile sitemap', 'warm-up'], true), $this->shownIn());
    }

    /**
     * @param list<string> $statements
     */
    #[DataProvider('hiddenArticles')]
    public function testHiddenArticleIsNotFoundAnywhere(array $statements, bool $listingMissing = false): void
    {
        foreach ($statements as $statement) {
            $this->connection()->executeStatement($statement);
        }

        static::assertSame(404, $this->failureCode('/blog/detail/?blogArticle=' . self::ARTICLE));
        static::assertSame(404, $this->failureCode('/blog/rating/?blogArticle=' . self::ARTICLE));
        if ($listingMissing) {
            static::assertSame(404, $this->failureCode('/blog/?sCategory=' . self::CATEGORY));
        } else {
            static::assertNotContains(self::ARTICLE, $this->listedArticles());
        }
        static::assertNotContains(self::ARTICLE, $this->listedArticles('sRss=1', !$listingMissing));
        static::assertSame(array_fill_keys(['emotion', 'teaser', 'sitemap', 'mobile sitemap', 'warm-up'], false), $this->shownIn());
    }

    public function testNoCommentForScheduledArticle(): void
    {
        $this->connection()->executeStatement('UPDATE s_blog SET display_date = DATE_ADD(NOW(), INTERVAL 2 DAY) WHERE id = 3');
        $comments = $this->connection()->fetchOne('SELECT COUNT(*) FROM s_blog_comments');
        $waiting = $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_optin');

        $this->reset();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost([
            'name' => 'Test', 'eMail' => 'test@example.org', 'headline' => 'Test', 'comment' => 'Test', 'points' => 10,
        ]);
        static::assertSame(404, $this->failureCode('/blog/rating/?blogArticle=' . self::ARTICLE, false));

        static::assertSame($comments, $this->connection()->fetchOne('SELECT COUNT(*) FROM s_blog_comments'));
        static::assertSame($waiting, $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_optin'));
    }

    public function testListingLeavesOutHiddenSubcategories(): void
    {
        $id = $this->addSubcategory();
        $this->connection()->update('s_blog', ['category_id' => $id], ['id' => self::ARTICLE]);

        static::assertContains(self::ARTICLE, $this->listedArticles());

        $this->connection()->insert('s_categories_avoid_customergroups', ['categoryID' => $id, 'customergroupID' => 1]);
        static::assertNotContains(self::ARTICLE, $this->listedArticles());
    }

    public function testTranslatedArticleStaysInSitemap(): void
    {
        $translation = $this->getContainer()->get(Shopware_Components_Translation::class);

        $translation->write(self::SHOP, 'blog', self::ARTICLE, ['title' => 'n5']);
        static::assertTrue($this->shownIn()['sitemap']);

        $translation->write(self::SHOP, 'blog', self::ARTICLE, ['title' => 'n5', 'active' => 0]);
        static::assertFalse($this->shownIn()['sitemap']);
        foreach (['detail', 'rating'] as $action) {
            static::assertSame(404, $this->failureCode('/blog/' . $action . '/?blogArticle=' . self::ARTICLE), $action);
            static::assertTrue($this->Response()->headers->hasCacheControlDirective('no-store'), $action);
        }
    }

    public function testTranslationOfTheShopComesBeforeTheOneItFallsBackTo(): void
    {
        $connection = $this->connection();
        $translation = $this->getContainer()->get(Shopware_Components_Translation::class);
        $connection->update('s_core_shops', ['fallback_id' => 1], ['id' => 2]);
        $off = static fn (int $shop): bool => \in_array(self::ARTICLE, BlogVisibility::switchedOffIds($connection, $shop), true);
        static::assertFalse($off(2));

        $translation->write(1, 'blog', self::ARTICLE, ['active' => false]);
        static::assertTrue($off(1));
        static::assertTrue($off(2), 'falls back');
        $translation->write(2, 'blog', self::ARTICLE, ['title' => 'n5']);
        static::assertTrue($off(2), 'says nothing about it');
        $translation->write(2, 'blog', self::ARTICLE, ['title' => 'n5', 'active' => true]);
        static::assertFalse($off(2));

        $translation->write(1, 'blog', self::ARTICLE, ['active' => true]);
        foreach ([false, 0, '0'] as $value) {
            $translation->write(2, 'blog', self::ARTICLE, ['active' => $value]);
            static::assertTrue($off(2), var_export($value, true));
        }
        static::assertFalse($off(1));
    }

    public function testFiltersAndNumberOfPagesLeaveOutSwitchedOffArticles(): void
    {
        $count = function (): array {
            $this->reset();
            $this->dispatch('/blog/?sCategory=' . self::CATEGORY);
            $dates = array_filter($this->View()->getAssign('sFilterDate'), static fn (array $entry): bool => isset($entry['dateCount']));

            return [(int) $this->View()->getAssign('sNumberArticles'), (int) array_sum(array_column($dates, 'dateCount'))];
        };
        [$articles, $dates] = $count();
        $this->getContainer()->get(Shopware_Components_Translation::class)->write(self::SHOP, 'blog', self::ARTICLE, ['active' => false]);

        static::assertSame([$articles - 1, $dates - 1], $count());
    }

    public function testListingIsCachedUntilTheNextDisplayDate(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('UPDATE s_blog SET display_date = "2020-01-01 00:00:00"');
        static::assertSame('', $this->listingExpires());

        $ids = array_map(intval(...), $connection->fetchFirstColumn('SELECT id FROM s_blog WHERE category_id = ? AND id <> ? ORDER BY id LIMIT 1', [self::CATEGORY, self::ARTICLE]));
        static::assertCount(1, $ids);
        $connection->update('s_blog', ['active' => 1, 'display_date' => '2098-01-01 00:00:00'], ['id' => $ids[0]]);
        static::assertSame('2098-01-01', $this->listingExpires());

        // The next article counts, also one of a category below
        $connection->update('s_blog', ['category_id' => $this->addSubcategory(), 'display_date' => '2097-01-01 00:00:00'], ['id' => self::ARTICLE]);
        static::assertSame('2097-01-01', $this->listingExpires());
    }

    private function listingExpires(): string
    {
        $request = $this->Request();
        $request->setParam('sCategory', self::CATEGORY);
        $date = (new BlogListingDate($this->connection()))->getInvalidationDate($request);

        return $date === null ? '' : $date->format('Y-m-d');
    }

    private function addSubcategory(): int
    {
        $this->connection()->insert('s_categories', [
            'parent' => self::CATEGORY, 'path' => '|17|3|', 'description' => 'n5 blog', 'active' => 1, 'blog' => 1,
            '`left`' => 0, '`right`' => 0, 'level' => 0, 'added' => '2026-01-01', 'changed' => '2026-01-01', 'hidefilter' => 0, 'hidetop' => 0,
        ]);

        return (int) $this->connection()->lastInsertId();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    private function failureCode(string $url, bool $reset = true): int
    {
        if ($reset) {
            $this->reset();
        }

        try {
            $this->dispatch($url);
        } catch (Enlight_Controller_Exception $exception) {
            return (int) $exception->getCode();
        }

        return 0;
    }

    /**
     * @return list<int>
     */
    private function listedArticles(string $parameters = '', bool $available = true): array
    {
        $this->reset();
        $url = '/blog/?sCategory=' . self::CATEGORY . '&' . $parameters;
        if (!$available) {
            static::assertSame(404, $this->failureCode($url));

            return [];
        }
        $this->dispatch($url);

        return array_map(intval(...), array_values(array_column($this->View()->getAssign('sBlogArticles'), 'id')));
    }

    /**
     * Shows only this article to every place that picks from a category
     *
     * @return array<string, bool>
     */
    private function shownIn(): array
    {
        $container = $this->getContainer();
        $connection = $this->connection();
        $context = $container->get(ContextServiceInterface::class)->createShopContext(self::SHOP);
        $blogs = $container->get(BlogServiceInterface::class);
        $collection = new ResolvedDataCollection();

        $emotion = $this->element(['entry_amount' => 100, 'blog_entry_selection' => self::CATEGORY]);
        (new BlogComponentHandler($blogs, $connection))->handle($collection, $emotion, $context);

        // The teaser picks an article at random: leave only the one of the test
        $connection->executeStatement('UPDATE s_blog SET active = 0 WHERE category_id = ? AND id <> ?', [self::CATEGORY, self::ARTICLE]);
        $teaser = $this->element(['image_type' => CategoryTeaserComponentHandler::TYPE_ARTICLE_OR_BLOG, 'blog_category' => true, 'category_selection' => self::CATEGORY]);
        (new CategoryTeaserComponentHandler(
            $container->get(StoreFrontCriteriaFactoryInterface::class),
            $container->get(CategoryServiceInterface::class),
            $connection,
            $blogs
        ))->handle($collection, $teaser, $context);

        $shop = $container->get('models')->getRepository(Shop::class)->getActiveById(self::SHOP);
        static::assertInstanceOf(Shop::class, $shop);
        $routing = Context::createFromShop($shop, $container->get('config'));

        return [
            'emotion' => \array_key_exists(self::ARTICLE, $emotion->getData()->get('entries')),
            'teaser' => $teaser->getData()->get('blog') !== null,
            'sitemap' => $this->isInSitemap($routing, $context),
            'mobile sitemap' => \in_array(self::ARTICLE, array_map(intval(...), array_column($container->get(SitemapXMLRepository::class)->getSitemapContent()['blogs'], 'id')), true),
            'warm-up' => $this->isWarmedUp($routing),
        ];
    }

    private function isInSitemap(Context $routing, ShopContextInterface $context): bool
    {
        $container = $this->getContainer();
        $provider = new BlogUrlProvider($container->get('models'), $container->get(RouterInterface::class), $container->get(Shopware_Components_Translation::class));
        foreach ($provider->getUrls($routing, $context) as $url) {
            if ((int) $url->getIdentifier() === self::ARTICLE) {
                return true;
            }
        }

        return false;
    }

    private function isWarmedUp(Context $routing): bool
    {
        $provider = new BlogProvider($this->connection(), $this->getContainer()->get(RouterInterface::class));
        $urls = $provider->getUrls($routing);
        static::assertCount($provider->getCount($routing), $urls);

        // Only the article of the test is left in its category, the shop has no other blog
        return $urls !== [];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function element(array $values): Element
    {
        $config = new ElementConfig();
        foreach ($values as $name => $value) {
            $config->set($name, $value);
        }
        $element = new Element();
        $element->setId(1);
        $element->setConfig($config);

        return $element;
    }
}
