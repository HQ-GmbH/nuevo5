<?php

declare(strict_types=1);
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

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Enlight_Controller_Exception;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config as Config;

/**
 * Pages as search engines see them: pages that do not exist, headings, links to page 1 and details of the structured data
 */
class SearchEnginePagesTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PRODUCT_ADDRESS = '/detail/index/sArticle/6';
    private const BLOG = 17;
    private const CATEGORY = 5;
    private const HEADLINE = 'nuevo5PageHeadline';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testPagesBehindTheLastOneOfTheBlogAreNotFound(): void
    {
        $this->expectException(Enlight_Controller_Exception::class);
        $this->expectExceptionCode(404);
        $this->dispatch('/blog/index/?sCategory=' . self::BLOG . '&sPage=99');
    }

    public function testPagesBehindTheLastOneOfAManufacturerAreNotFound(): void
    {
        $this->expectException(Enlight_Controller_Exception::class);
        $this->expectExceptionCode(Enlight_Controller_Exception::Controller_Dispatcher_Controller_Not_Found);
        $this->dispatch('/listing/manufacturer/sSupplier/2?sPage=99');
    }

    public function testPageNotFoundIsNoPageForSearchEngines(): void
    {
        foreach ([404, 200] as $status) {
            $this->reset();
            $this->setBeforeDispatch(['PageNotFoundCode' => $status, 'hrefLangEnabled' => true]);
            $this->Request()->setParam('error_handler', new ArrayObject());
            $head = $this->head($this->page('/error/pageNotFoundError'));

            static::assertSame($status, $this->Response()->getHttpResponseCode());
            static::assertStringContainsString('<meta name="robots" content="noindex,follow" />', $head);
            static::assertStringNotContainsString('rel="canonical"', $head);
            static::assertStringNotContainsString('hreflang=', $head);
            static::assertStringNotContainsString('og:url', $head);
        }

        $this->reset();
        $head = $this->head($this->page('/'));
        static::assertStringContainsString('<meta name="robots" content="index,follow" />', $head);
        static::assertStringContainsString('rel="canonical"', $head);
    }

    public function testShopPagesAndFormsNameThemselvesInSocialNetworks(): void
    {
        $this->connection->update('s_cms_static', ['description' => 'Tee & "mehr"', 'page_title' => '', 'link' => ''], ['id' => 1]);
        $this->connection->update('s_cms_support', ['name' => 'Fragen & Antworten', 'meta_title' => ''], ['id' => 5]);

        foreach (['/custom/index/sCustom/1' => 'Tee &amp; &quot;mehr&quot;', '/forms/index/sFid/5' => 'Fragen &amp; Antworten'] as $address => $title) {
            $this->reset();
            $head = $this->head($this->page($address));

            static::assertStringContainsString('<meta property="og:title" content="' . $title . '" />', $head);
            static::assertStringContainsString('<meta name="twitter:title" content="' . $title . '" />', $head);
            static::assertSame(1, preg_match('/<link rel="canonical" href="([^"]+)"/', $head, $canonical));
            static::assertStringContainsString('<meta property="og:url" content="' . $canonical[1] . '" />', $head);
        }
    }

    public function testManufacturerIsNoProduct(): void
    {
        $page = $this->page('/listing/manufacturer/sSupplier/2');

        static::assertStringContainsString('<meta property="og:type" content="website" />', $page);
        static::assertSame(1, substr_count($page, '<h1'));
    }

    public function testStructuredDataOfAProduct(): void
    {
        $this->connection->update('s_articles_details', ['weight' => '1.5', 'suppliernumber' => 'AB "7"'], ['articleID' => 6]);
        $this->connection->executeStatement('UPDATE s_articles_supplier SET name = ? WHERE id = (SELECT supplierID FROM s_articles WHERE id = 6)', ['Müller & Söhne']);
        $page = $this->page(self::PRODUCT_ADDRESS);

        static::assertStringContainsString('<meta itemprop="mpn" content="AB &quot;7&quot;"/>', $page);
        static::assertMatchesRegularExpression('#itemprop="weight" itemscope itemtype="https://schema.org/QuantitativeValue">\s*<meta itemprop="value" content="1\.50*"/>\s*<meta itemprop="unitCode" content="KGM"/>#', $page);
        static::assertStringContainsString('<meta itemprop="copyrightYear" content="' . date('Y') . '" />', $page);
        static::assertMatchesRegularExpression('/title="[^"]*Müller &amp; Söhne[^"]*"/', $page);
        static::assertStringNotContainsString('&amp;amp;', $page);

        $this->reset();
        $this->connection->delete('s_articles_img', ['articleID' => 6]);
        $page = $this->page(self::PRODUCT_ADDRESS);
        static::assertStringContainsString('no-picture.jpg', $page);
        static::assertDoesNotMatchRegularExpression('/<img[^>]*no-picture[^>]*itemprop="image"/', $page);
    }

    public function testCommentsBelongToTheBlogArticle(): void
    {
        $this->connection->delete('s_blog_comments', ['blog_id' => 3]);
        static::assertStringNotContainsString('itemref="blog--comments-start"', $this->page('/blog/detail/?blogArticle=3'));

        $this->reset();
        $this->connection->insert('s_blog_comments', [
            'blog_id' => 3, 'name' => 'Erika', 'headline' => 'Gut', 'comment' => 'Sehr gut', 'creation_date' => '2026-01-02 03:04:05', 'active' => 1, 'points' => 5,
        ]);
        $page = $this->page('/blog/detail/?blogArticle=3');

        static::assertStringContainsString('itemtype="https://schema.org/BlogPosting" itemref="blog--comments-start"', $page);
        static::assertStringContainsString('id="blog--comments-start"', $page);
        static::assertStringContainsString('itemprop="comment" itemscope itemtype="https://schema.org/Comment"', $page);
        static::assertStringNotContainsString('schema.org/UserComments', $page);
    }

    public function testLinksToPageOneOfABlogHaveNoParameter(): void
    {
        $this->connection->executeStatement('UPDATE s_blog SET category_id = ?, active = 1', [self::BLOG]);
        $session = $this->getContainer()->get('session');
        $session->set('sPerPage', 1);
        try {
            $page = $this->page('/blog/index/?sCategory=' . self::BLOG . '&sPage=2');
        } finally {
            $session->remove('sPerPage');
        }

        static::assertSame(1, preg_match('/<a href="([^"]+)"[^>]*class="paging--link paging--prev"/', $page, $link));
        // Not even an empty query ("/blog/?" would be another address)
        static::assertStringEndsNotWith('?', $link[1]);
        static::assertStringNotContainsString('sPage', $link[1]);
        static::assertDoesNotMatchRegularExpression('/[?&;]p=1(?!\d)/', $link[1]);
    }

    public function testRemovingTheFilterOfABlogLeadsToItsFirstPage(): void
    {
        $this->connection->executeStatement("UPDATE s_blog SET category_id = ?, active = 1, display_date = '2024-05-06 07:08:09'", [self::BLOG]);
        $session = $this->getContainer()->get('session');
        $session->set('sPerPage', 1);
        try {
            $page = $this->page('/blog/index/?sCategory=' . self::BLOG . '&p=2&sFilterDate=2024-05');
        } finally {
            $session->remove('sPerPage');
        }

        static::assertSame(1, preg_match('/<li class="filter--entry close"><a href="([^"]+)"/', $page, $link));
        static::assertDoesNotMatchRegularExpression('/sPage|[?&;]p=|\?$/', $link[1]);
        // With the filter the link to page 1 keeps the parameter
        static::assertMatchesRegularExpression('/<a href="[^"]*sFilterDate=2024-05&(?:amp;)?(?:p|sPage)=1"[^>]*class="paging--link paging--prev"/', $page);
    }

    public function testLinksToPageOneOfACategoryKeepTheParameterOnlyWithAShoppingWorld(): void
    {
        // Demo data: category 5 has a shopping world, its own address does not show the products
        $page = $this->page('/cat/index/sCategory/' . self::CATEGORY . '?p=2&n=12');
        static::assertMatchesRegularExpression('/<a href="[^"?]*\?p=1" data-action-link="true"[^>]*class="paging--link paging--prev"/', $page);

        $this->reset();
        $this->connection->executeStatement('DELETE FROM s_emotion_categories WHERE category_id = ?', [self::CATEGORY]);
        $page = $this->page('/cat/index/sCategory/' . self::CATEGORY . '?p=2&n=12');
        static::assertMatchesRegularExpression('/<a href="[^"?]*" data-first-page-link="true"[^>]*class="paging--link paging--prev"/', $page);
        static::assertDoesNotMatchRegularExpression('/href="[^"]*\?p=1"/', $page);
    }

    public function testPagesWithoutHeadingGetTheirNameIfTheShopWantsIt(): void
    {
        $this->connection->executeStatement('UPDATE s_categories SET cmsheadline = NULL WHERE id IN (3, 5, 14, 17)');
        $this->connection->update('s_categories', ['description' => 'Tee & Käse'], ['id' => 14]);
        $landingPage = (int) $this->connection->fetchOne('SELECT e.id FROM s_emotion e INNER JOIN s_emotion_shops s ON s.emotion_id = e.id AND s.shop_id = 1 WHERE e.is_landingpage = 1 AND e.active = 1 ORDER BY e.id LIMIT 1');
        static::assertGreaterThan(0, $landingPage);
        $addresses = [
            '/' => null,
            '/cat/index/sCategory/14' => 'Tee &amp; Käse',
            '/cat/index/sCategory/' . self::CATEGORY => null,
            '/blog/index/?sCategory=' . self::BLOG => null,
            '/campaign/index/emotionId/' . $landingPage => null,
        ];

        try {
            foreach ([false, true] as $enabled) {
                $this->getContainer()->get('template')->clearCompiledTemplate();
                foreach ($addresses as $address => $name) {
                    $this->reset();
                    $this->setBeforeDispatch([self::HEADLINE => $enabled]);
                    $page = $this->page($address);

                    static::assertSame($enabled ? 1 : 0, substr_count($page, '<h1'), $address);
                    if ($enabled) {
                        static::assertMatchesRegularExpression('#<h1 class="is--visually-hidden">' . ($name ?? '[^<]+') . '</h1>#', $page, $address);
                    }
                }
            }

            // A headline of the category is the heading, not a second one
            $this->connection->update('s_categories', ['cmsheadline' => 'Eigene Überschrift'], ['id' => 14]);
            $this->reset();
            $this->setBeforeDispatch([self::HEADLINE => true]);
            $page = $this->page('/cat/index/sCategory/14');
            static::assertSame(1, substr_count($page, '<h1'));
            static::assertStringContainsString('Eigene Überschrift</h1>', $page);
        } finally {
            $this->getContainer()->get('template')->clearCompiledTemplate();
        }
    }

    /**
     * Every request reads the settings again as soon as its shop is known; reset() removes the listener.
     *
     * @param array<string, bool|int> $settings
     */
    private function setBeforeDispatch(array $settings): void
    {
        $this->getContainer()->get('events')->addListener(
            'Enlight_Controller_Front_DispatchLoopStartup',
            function () use ($settings): void {
                foreach ($settings as $name => $value) {
                    $this->getContainer()->get(Config::class)->offsetSet($name, $value);
                }
            }
        );
    }

    private function page(string $address): string
    {
        $body = $this->dispatch($address)->getBody();
        static::assertIsString($body);
        static::assertStringContainsString('</html>', $body);

        return $body;
    }

    private function head(string $page): string
    {
        return substr($page, 0, (int) strpos($page, '</head>'));
    }
}
