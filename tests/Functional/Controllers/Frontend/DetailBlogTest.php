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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Nuevo5\Components\Blog\ProductBlogArticles;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Blog articles on the product page, from the setting to the HTML (docs/backend/blog.md).
 */
class DetailBlogTest extends ControllerTestCase
{
    use DatabaseTransactionBehaviour;

    private const PRODUCT = 2;

    private const TITLE = 'N5 <b>Holz</b> & Wachs';

    protected function setUp(): void
    {
        parent::setUp();
        $connection = Shopware()->Container()->get(Connection::class);
        $connection->insert('s_categories', ['parent' => 3, 'path' => '|3|', 'description' => 'N5 Blog', '`left`' => 0, '`right`' => 0, 'level' => 0, 'added' => '2020-01-01', 'changed' => '2020-01-01', 'active' => 1, 'blog' => 1, 'hidefilter' => 0, 'hidetop' => 0]);
        $connection->insert('s_blog', ['title' => self::TITLE, 'active' => 1, 'short_description' => 'Kurz erklärt', 'description' => '', 'views' => 0, 'display_date' => '2020-02-01 08:00:00', 'category_id' => (int) $connection->lastInsertId(), 'template' => '']);
        $id = (int) $connection->lastInsertId();
        $connection->insert('s_blog_assigned_articles', ['blog_id' => $id, 'article_id' => self::PRODUCT]);
        $connection->insert('s_blog_media', ['blog_id' => $id, 'media_id' => (int) $connection->fetchOne("SELECT id FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1"), 'preview' => 1]);
    }

    protected function tearDown(): void
    {
        $this->setConfig(ProductBlogArticles::CONFIG_ACTIVE, false);
        parent::tearDown();
    }

    public function testStaysAsItWasWithoutTheSetting(): void
    {
        $html = $this->page();
        static::assertStringContainsString('product--detail-upper', $html);
        static::assertStringNotContainsString('product-blog', $html);
        static::assertSame([], $this->View()->getAssign('nuevo5BlogCategoryIds'));
    }

    public function testShowsTheArticles(): void
    {
        $this->setConfig(ProductBlogArticles::CONFIG_ACTIVE, true);
        $html = $this->page();
        static::assertSame(1, preg_match('#<section class="product-blog" aria-labelledby="product-blog--title">.*?</section>#s', $html, $match));
        static::assertStringContainsString('id="product-blog--title"', $match[0]);
        static::assertStringContainsString('N5 &lt;b&gt;Holz&lt;/b&gt; &amp; Wachs', $match[0]);
        static::assertStringContainsString('<time class="product-blog--date" datetime="2020-02-01">01.02.2020</time>', $match[0]);
        // The title is the name of the link, the picture adds nothing for screen readers
        static::assertMatchesRegularExpression('#<img (srcset="http[^"]+" )?src="http[^"]+" alt="" loading="lazy" />#', $match[0]);
        static::assertStringContainsString('Kurz erklärt', $match[0]);
        static::assertMatchesRegularExpression('#<a class="product-blog--link" href="http[^"]+"#', $match[0]);
        static::assertCount(1, $this->View()->getAssign('nuevo5BlogCategoryIds'));

        // The answer for another variant leaves the articles out: the page keeps them
        $this->reset();
        $html = $this->page('?template=ajax');
        static::assertStringNotContainsString('product-blog', $html);
    }

    private function page(string $query = ''): string
    {
        $html = $this->dispatch('/detail/index/sArticle/' . self::PRODUCT . $query)->getBody();
        static::assertIsString($html);

        return $html;
    }
}
