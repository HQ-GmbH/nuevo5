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

/**
 * Images: the main one first, those below the visible area late, and with a size where the text would jump otherwise.
 */
class ImageLoadingTest extends ControllerTestCase
{
    use ContainerTrait;

    public function testMainImageOfAProductComesFirstAndTheOthersLate(): void
    {
        $product = (int) $this->getContainer()->get(Connection::class)->fetchOne(
            'SELECT image.articleID FROM s_articles_img image
             INNER JOIN s_articles product ON product.id = image.articleID AND product.active = 1 AND product.configurator_set_id IS NULL
             INNER JOIN s_articles_categories_ro category ON category.articleID = product.id AND category.categoryID = 3
             WHERE image.article_detail_id IS NULL GROUP BY image.articleID HAVING COUNT(*) > 1 ORDER BY image.articleID LIMIT 1'
        );
        static::assertGreaterThan(0, $product);
        $page = $this->page('/detail/index/sArticle/' . $product);

        $slider = substr($page, (int) strpos($page, 'image-slider--slide'));
        $images = $this->images(substr($slider, 0, (int) strpos($slider, 'product--buybox')));
        static::assertGreaterThan(1, \count($images));
        static::assertStringContainsString('fetchpriority="high"', $images[0]);
        static::assertStringNotContainsString('loading=', $images[0]);
        foreach (\array_slice($images, 1) as $image) {
            static::assertStringContainsString('loading="lazy"', $image);
            static::assertStringNotContainsString('fetchpriority', $image);
        }
        static::assertSame(1, substr_count($page, 'fetchpriority="high"'));
    }

    public function testFirstProductsOfACategoryLoadAtOnce(): void
    {
        $page = $this->page('/cat/index/sCategory/5?n=12');
        preg_match_all('/<span class="image--media">\s*(<img[^>]*>)/', $page, $found);

        static::assertGreaterThan(5, \count($found[1]));
        foreach ($found[1] as $index => $image) {
            static::assertSame($index > 3, str_contains($image, 'loading="lazy"'), 'image ' . $index);
            static::assertStringContainsString(' src="', $image);
        }
    }

    public function testImagesOfTheBlogReserveTheirPlace(): void
    {
        $images = array_values(array_filter($this->images($this->page('/blog/index/?sCategory=17')), static fn (string $image): bool => str_contains($image, 'srcset') && str_contains($image, 'title=')));

        static::assertNotEmpty($images);
        foreach ($images as $image) {
            static::assertMatchesRegularExpression('/ width="\d+" height="\d+"/', $image);
        }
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
