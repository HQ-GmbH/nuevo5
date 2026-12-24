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

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * What search engines and social networks read in the head and in the microdata of a page
 */
class PageMetadataTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const PRODUCT = 6;
    private const PRODUCT_ADDRESS = '/detail/index/sArticle/6';

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testDescriptionOfAProductIsReadableText(): void
    {
        $this->connection->update('s_articles', [
            'description' => '',
            'description_long' => '<p>Heiß &amp; „stark“</p><ul><li>Größe 5"</li><li>Zwei</li></ul>',
        ], ['id' => self::PRODUCT]);

        $page = $this->page(self::PRODUCT_ADDRESS);

        static::assertStringContainsString('<meta name="description" content="Heiß &amp; „stark“ Größe 5&quot; Zwei" />', $page);
        static::assertMatchesRegularExpression('/<meta property="og:description" content="Heiß &amp; „stark“ Größe 5&quot; Zwei/', $page);
        static::assertMatchesRegularExpression('/<meta name="twitter:description" content="Heiß &amp; „stark“ Größe 5&quot; Zwei/', $page);
        static::assertStringNotContainsString('&amp;amp;', $this->head($page));
    }

    public function testShortenedDescriptionDoesNotEndInsideAnEntity(): void
    {
        $length = (int) $this->getContainer()->get('config')->get('metaDescriptionLength');
        $length = $length > 0 ? $length : 150;
        foreach (range(0, 6) as $shift) {
            $this->reset();
            $this->connection->update('s_articles', ['description' => str_repeat('a', $length - 7 + $shift) . '&&&&&&&&&&&&'], ['id' => self::PRODUCT]);

            static::assertSame(1, preg_match('/<meta name="description" content="([^"]*)"/', $this->page(self::PRODUCT_ADDRESS), $found));
            static::assertDoesNotMatchRegularExpression('/&(?!amp;)/', $found[1]);
            static::assertLessThanOrEqual($length, mb_strlen(html_entity_decode($found[1])));
        }
    }

    public function testPriceForSocialNetworksHasAPointAndACurrency(): void
    {
        $head = $this->head($this->page(self::PRODUCT_ADDRESS));

        static::assertMatchesRegularExpression('/<meta property="product:price" content="\d+\.\d\d" \/>/', $head);
        static::assertMatchesRegularExpression('/<meta property="product:price:amount" content="\d+\.\d\d" \/>/', $head);
        static::assertStringContainsString('<meta property="product:price:currency" content="EUR" />', $head);
    }

    public function testProductWithoutImageNamesNone(): void
    {
        static::assertStringContainsString('<meta property="og:image" content="http', $this->page(self::PRODUCT_ADDRESS));

        $this->reset();
        $this->connection->delete('s_articles_img', ['articleID' => self::PRODUCT]);
        $head = $this->head($this->page(self::PRODUCT_ADDRESS));

        static::assertStringNotContainsString('og:image', $head);
        static::assertStringNotContainsString('twitter:image', $head);
    }

    public function testSoldOutProductIsNotAnnouncedAsAvailable(): void
    {
        $this->connection->update('s_articles', ['laststock' => 1], ['id' => self::PRODUCT]);
        $this->connection->update('s_articles_details', ['laststock' => 1, 'instock' => 0], ['articleID' => self::PRODUCT]);
        static::assertSame(['OutOfStock'], $this->availability());

        // A product that can still be ordered keeps the value of Shopware 5
        $this->reset();
        $this->connection->update('s_articles', ['laststock' => 0], ['id' => self::PRODUCT]);
        $this->connection->update('s_articles_details', ['laststock' => 0], ['articleID' => self::PRODUCT]);
        static::assertSame(['LimitedAvailability'], $this->availability());

        $this->reset();
        $this->connection->update('s_articles_details', ['instock' => 50], ['articleID' => self::PRODUCT]);
        static::assertSame(['InStock'], $this->availability());
    }

    public function testGraduatedPricesHaveTheAvailabilityOfTheProduct(): void
    {
        $detail = (int) $this->connection->fetchOne('SELECT id FROM s_articles_details WHERE articleID = ? AND kind = 1', [self::PRODUCT]);
        $this->connection->delete('s_articles_prices', ['articledetailsID' => $detail]);
        foreach ([[1, '5', 10], [6, 'beliebig', 9]] as [$from, $to, $price]) {
            $this->connection->insert('s_articles_prices', [
                'pricegroup' => 'EK', '`from`' => $from, '`to`' => $to, 'articleID' => self::PRODUCT, 'articledetailsID' => $detail, 'price' => $price,
            ]);
        }
        $this->connection->update('s_articles', ['laststock' => 1], ['id' => self::PRODUCT]);
        $this->connection->update('s_articles_details', ['laststock' => 1, 'instock' => 0], ['articleID' => self::PRODUCT]);

        static::assertSame(['OutOfStock'], $this->availability());
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        static::assertGreaterThan(1, substr_count($body, 'https://schema.org/OutOfStock'));
    }

    public function testBreadcrumbStartsAtOneAndImagesHaveAnAddress(): void
    {
        $page = $this->page(self::PRODUCT_ADDRESS);

        static::assertGreaterThan(0, preg_match_all('/<meta itemprop="position" content="(\d+)" \/>/', $page, $positions));
        static::assertSame(array_map('\strval', range(1, \count($positions[1]))), $positions[1]);

        preg_match_all('/<img\b[^>]*\bsrcset=[^>]*>/', $page, $images);
        static::assertNotSame([], $images[0]);
        foreach ($images[0] as $image) {
            static::assertMatchesRegularExpression('/\ssrc="[^"]+"/', $image);
        }
    }

    public function testNamesWithSpecialCharactersAreShownAsText(): void
    {
        $this->connection->update('s_categories', ['description' => 'Tee <i>mild</i> & Käse', 'cmsheadline' => null], ['id' => 17]);
        $this->connection->update('s_blog', ['title' => 'Tee <i>mild</i> &amp; Käse'], ['id' => 3]);

        $page = $this->page('/blog/detail/?blogArticle=3');
        $text = 'Tee &lt;i&gt;mild&lt;/i&gt; &amp; Käse';

        static::assertStringContainsString('itemprop="name">' . $text . '</h1>', $page);
        static::assertStringContainsString('<span class="breadcrumb--title" itemprop="name">' . $text . '</span>', $page);
        static::assertMatchesRegularExpression('#<title itemprop="name">' . $text . ' \\| #', $page);
    }

    public function testSearchTermIsEncodedOnceInTheTitle(): void
    {
        $page = $this->page('/search?sSearch=' . rawurlencode('käse & "tee"'));

        static::assertSame(1, preg_match('#<title itemprop="name">(.*?)</title>#s', $page, $title));
        static::assertStringNotContainsString('&amp;amp;', $title[1]);
        static::assertStringNotContainsString('&amp;quot;', $title[1]);
    }

    public function testBlogArticleWithQuotesAndWithoutEmptyFeeds(): void
    {
        $this->connection->update('s_blog', [
            'title' => 'Tee "Spezial" & mehr',
            'short_description' => 'Kurz: "gut" & <b>fertig</b>',
        ], ['id' => 3]);

        $page = $this->page('/blog/detail/?blogArticle=3');

        static::assertStringContainsString('<meta itemprop="headline" content="Tee &quot;Spezial&quot; &amp; mehr">', $page);
        static::assertMatchesRegularExpression('/<meta itemprop="description" content="Kurz: &quot;gut&quot; &amp; +fertig">/', $page);
        static::assertStringNotContainsString('href=""', $this->head($page));

        $this->reset();
        static::assertStringContainsString('type="application/rss+xml"', $this->head($this->page('/blog/index/?sCategory=17')));
    }

    public function testDescriptionsOfCategoryAndManufacturerAreEncodedOnce(): void
    {
        $text = '<p>Gr&uuml;n &amp; "gut"</p><p>Zwei</p>';
        $this->connection->update('s_categories', ['cmstext' => $text], ['id' => 5]);
        $this->connection->update('s_articles_supplier', ['description' => $text], ['id' => 2]);

        foreach (['/cat/index/sCategory/5', '/listing/manufacturer/sSupplier/2'] as $address) {
            $this->reset();
            $head = $this->head($this->page($address));
            foreach (['property="og:description"', 'name="twitter:description"'] as $name) {
                static::assertStringContainsString('<meta ' . $name . ' content="Grün &amp; &quot;gut&quot; Zwei" />', $head, $address);
            }
        }
    }

    public function testFeedOfABlogCategoryWithAnAmpersandIsValid(): void
    {
        $this->connection->update('s_categories', ['description' => 'Trends & News'], ['id' => 17]);

        $this->Request()->setQuery('sRss', '1');
        $feed = $this->dispatch('/blog/index/?sCategory=17&sRss=1')->getBody();
        static::assertIsString($feed);
        static::assertStringStartsWith('<?xml', $feed);
        $xml = simplexml_load_string($feed);
        static::assertNotFalse($xml);
        static::assertStringContainsString('Trends & News', (string) $xml->channel->description);
    }

    /**
     * @return list<string>
     */
    private function availability(): array
    {
        preg_match_all('/<link itemprop="availability" href="https:\/\/schema\.org\/(\w+)"/', $this->page(self::PRODUCT_ADDRESS), $found);

        return array_values(array_unique($found[1]));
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
