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

namespace Shopware\Tests\Functional\Performance;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase as ControllerTestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Images: the main one first, those below the visible area late, and with a size where the text would jump otherwise.
 */
class ImageLoadingTest extends ControllerTestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testMainImageOfAProductComesFirstAndTheOthersLate(): void
    {
        $products = $this->connection()->fetchFirstColumn(
            'SELECT image.articleID FROM s_articles_img image
             INNER JOIN s_articles product ON product.id = image.articleID AND product.active = 1
             INNER JOIN s_articles_categories_ro category ON category.articleID = product.id AND category.categoryID = 3
             WHERE image.parent_id IS NULL AND image.article_detail_id IS NULL
             GROUP BY image.articleID ORDER BY COUNT(*) DESC, image.articleID LIMIT 5'
        );
        $page = '';
        $images = [];
        foreach ($products as $product) {
            $page = $this->page('/detail/index/sArticle/' . $product);
            $images = array_values(array_filter($this->images($page), static fn (string $image): bool => str_contains($image, 'itemprop="image"')));
            if (\count($images) > 1) {
                break;
            }
            $this->reset();
        }

        static::assertGreaterThan(1, \count($images), implode(', ', $products));
        static::assertStringContainsString('fetchpriority="high"', $images[0]);
        static::assertStringNotContainsString('loading=', $images[0]);
        foreach (\array_slice($images, 1) as $image) {
            static::assertStringContainsString('loading="lazy"', $image);
        }
        static::assertSame(1, substr_count($page, 'fetchpriority="high"'));
    }

    public function testFirstProductsOfACategoryLoadAtOnce(): void
    {
        // A page of a manufacturer has the same boxes as a category, but never a shopping world in front of them
        $manufacturer = $this->connection()->fetchOne('SELECT supplierID FROM s_articles WHERE active = 1 GROUP BY supplierID ORDER BY COUNT(*) DESC, supplierID LIMIT 1');
        foreach (['/listing/manufacturer/sSupplier/' . $manufacturer, '/cat/index/sCategory/5?p=1'] as $address) {
            $images = array_values(array_filter($this->images((string) strstr($this->page($address), 'class="listing"')), static fn (string $image): bool => str_contains($image, 'data-extension')));

            static::assertGreaterThan(5, \count($images), $address);
            foreach ($images as $index => $image) {
                static::assertSame($index > 3, str_contains($image, 'loading="lazy"'), $address . ', image ' . $index);
                static::assertStringContainsString(' src="', $image);
            }
            $this->reset();
        }
    }

    public function testImagesOfTheBlogReserveTheirPlace(): void
    {
        $this->connection()->executeStatement('UPDATE s_media SET width = 1200, height = 800 WHERE id IN (SELECT media_id FROM s_blog_media)');
        $images = array_values(array_filter($this->images($this->page('/blog/index/?sCategory=17')), static fn (string $image): bool => str_contains($image, 'srcset') && str_contains($image, 'title=')));

        static::assertNotEmpty($images);
        foreach ($images as $image) {
            static::assertStringContainsString(' width="200" height="133"', $image);
        }
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    /**
     * @return list<string>
     */
    private function images(string $page): array
    {
        preg_match_all('/<img[^>]*>/', $page, $found);

        return $found[0];
    }

    private function page(string $address): string
    {
        $body = $this->dispatch($address)->getBody();
        static::assertIsString($body);
        static::assertStringContainsString('</html>', $body);

        return $body;
    }
}
