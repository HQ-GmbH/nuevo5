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

namespace Shopware\Tests\Unit\DemoData;

use Nuevo5\DemoData\DemoDataCatalog;
use PHPUnit\Framework\TestCase;
use RecursiveArrayIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Consistency of the catalogue of the nuevo5 demo data (engine/Nuevo5/DemoData/catalog.php) and its images.
 */
class DemoDataCatalogTest extends TestCase
{
    private const MAX_IMAGE_BYTES = 6 * 1024 * 1024;

    private DemoDataCatalog $catalog;

    protected function setUp(): void
    {
        $this->catalog = new DemoDataCatalog();
    }

    public function testCatalogHasTheExpectedScope(): void
    {
        static::assertGreaterThanOrEqual(5, \count($this->catalog->getCategories()));
        static::assertGreaterThanOrEqual(20, \count($this->catalog->getArticles()));
        static::assertGreaterThanOrEqual(2, \count($this->catalog->getManufacturers()));

        $configurators = array_filter($this->catalog->getArticles(), static function (array $article): bool {
            return isset($article['configurator']);
        });
        static::assertNotEmpty($configurators, 'At least one article with variants');
    }

    public function testOrderNumbersAreUniqueAndUseThePrefix(): void
    {
        $numbers = $this->catalog->getAllNumbers();

        static::assertSame($numbers, array_values(array_unique($numbers)), 'Order numbers must be unique');
        foreach ($numbers as $number) {
            static::assertMatchesRegularExpression('/^N5-[0-9]{4}(\.[0-9]+)?$/', $number);
            static::assertStringStartsWith(DemoDataCatalog::NUMBER_PREFIX, $number);
        }
    }

    public function testEveryReferencedImageExists(): void
    {
        $total = 0;
        foreach ($this->catalog->getAllImages() as $image) {
            $path = $this->catalog->getImagePath($image);
            static::assertFileExists($path);
            static::assertStringStartsWith(DemoDataCatalog::MEDIA_PREFIX, $image);

            $size = getimagesize($path);
            static::assertIsArray($size, $image);
            static::assertSame(IMAGETYPE_JPEG, $size[2], $image);
            $total += (int) filesize($path);
        }

        foreach (array_merge($this->catalog->getArticles(), $this->catalog->getPremiums()) as $article) {
            static::assertNotEmpty($article['images'], $article['number']);
            foreach ($article['images'] as $image) {
                $size = getimagesize($this->catalog->getImagePath($image));
                static::assertIsArray($size, $image);
                static::assertSame([1200, 1200], [$size[0], $size[1]], $image);
            }
        }

        static::assertLessThan(self::MAX_IMAGE_BYTES, $total);
    }

    public function testImagesAreGeneratedByTheProject(): void
    {
        $generator = (string) file_get_contents(__DIR__ . '/../../../build/demodata/generate-images.php');

        foreach ($this->catalog->getAllImages() as $image) {
            static::assertStringContainsString("'" . pathinfo($image, PATHINFO_FILENAME) . "'", $generator, $image);
        }
    }

    public function testAllTextsExistInGermanAndEnglish(): void
    {
        $catalog = $this->catalog->getCatalog();
        $iterator = new RecursiveIteratorIterator(new RecursiveArrayIterator($catalog), RecursiveIteratorIterator::SELF_FIRST);
        $texts = 0;
        foreach ($iterator as $value) {
            if (!\is_array($value) || !\array_key_exists('de', $value)) {
                continue;
            }
            static::assertArrayHasKey('en', $value);
            static::assertIsString($value['de']);
            static::assertIsString($value['en']);
            static::assertNotSame('', trim($value['de']));
            static::assertNotSame('', trim($value['en']));
            ++$texts;
        }

        foreach (array_merge($this->catalog->getArticles(), $this->catalog->getPremiums()) as $article) {
            foreach (['name', 'description', 'descriptionLong', 'material'] as $field) {
                static::assertNotSame('', $article[$field]['de'], $article['number'] . ' ' . $field);
                static::assertNotSame('', $article[$field]['en'], $article['number'] . ' ' . $field);
            }
        }
        static::assertGreaterThan(100, $texts);
    }

    public function testTextsAreNeutral(): void
    {
        foreach ($this->getAllStrings($this->catalog->getCatalog()) as $string) {
            static::assertDoesNotMatchRegularExpression('/\bshopware\b/i', $string);
            static::assertStringNotContainsStringIgnoringCase('http', $string);
            static::assertStringNotContainsStringIgnoringCase('www.', $string);
            static::assertStringNotContainsString('<script', $string);
        }
    }

    public function testPricesStockAndWeight(): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            static::assertGreaterThan(0, $article['price'], $article['number']);
            static::assertContains($article['taxRate'], [7.0, 19.0], $article['number']);
            static::assertGreaterThanOrEqual(0, $article['stock'], $article['number']);
            static::assertGreaterThan(0, $article['weight'], $article['number']);
            if (isset($article['pseudoPrice'])) {
                static::assertGreaterThan($article['price'], $article['pseudoPrice'], $article['number']);
            }
            foreach ($article['configurator']['variants'] ?? [] as $variant) {
                static::assertGreaterThan(0, $variant['price'], $variant['number']);
                static::assertGreaterThanOrEqual(0, $variant['stock'], $variant['number']);
            }
        }
    }

    public function testPremiumsAreConsistent(): void
    {
        $premiums = $this->catalog->getPremiums();
        static::assertCount(3, $premiums);

        $articleNumbers = array_column($this->catalog->getArticles(), 'number');
        $startPrices = [];
        foreach ($premiums as $premium) {
            $number = $premium['number'];
            static::assertMatchesRegularExpression('/^N5-9[0-9]{3}$/', $number, 'Premiums use the number range N5-9xxx');
            static::assertNotContains($number, $articleNumbers);
            static::assertContains($number, $this->catalog->getAllNumbers());
            static::assertArrayHasKey($premium['manufacturer'], $this->catalog->getManufacturers(), $number);
            static::assertCount(1, $premium['images'], $number);
            static::assertStringStartsWith(DemoDataCatalog::MEDIA_PREFIX . 'praemie-', $premium['images'][0]);
            static::assertContains($premium['images'][0], $this->catalog->getAllImages());

            // Normal price for buying the article on its own; the basket adds the premium for 0.
            static::assertGreaterThan(0, $premium['price'], $number);
            static::assertLessThan($premium['startprice'], $premium['price'], $number);
            static::assertContains($premium['taxRate'], [7.0, 19.0], $number);
            static::assertGreaterThan(0, $premium['stock'], $number);
            static::assertGreaterThan(0, $premium['weight'], $number);
            $startPrices[] = $premium['startprice'];
        }
        static::assertSame([50.0, 100.0, 250.0], $startPrices, 'Basket values like the premiums of the old demo data');

        foreach (['emotion' => $this->catalog->getEmotion()['sliderArticles'], 'blog' => $this->catalog->getBlog()['articles']] as $area => $numbers) {
            foreach ($premiums as $premium) {
                static::assertNotContains($premium['number'], $numbers, 'Premiums are not shown in the ' . $area);
            }
        }
    }

    public function testReferencesPointToExistingEntries(): void
    {
        $numbers = array_map(static function (array $article): string {
            return $article['number'];
        }, $this->catalog->getArticles());

        foreach ($this->catalog->getArticles() as $article) {
            static::assertArrayHasKey($article['category'], $this->catalog->getCategories(), $article['number']);
            static::assertArrayHasKey($article['manufacturer'], $this->catalog->getManufacturers(), $article['number']);
            foreach (array_merge($article['similar'], $article['related']) as $number) {
                static::assertContains($number, $numbers, $article['number']);
                static::assertNotSame($article['number'], $number);
            }
        }

        foreach ($this->catalog->getEmotion()['sliderArticles'] as $number) {
            static::assertContains($number, $numbers);
        }
        foreach ($this->catalog->getBlog()['articles'] as $number) {
            static::assertContains($number, $numbers);
        }
        static::assertArrayNotHasKey('blog', $this->catalog->getCategories(), 'The key "blog" is used for the blog category');
    }

    public function testConfiguratorIsConsistent(): void
    {
        foreach ($this->catalog->getArticles() as $article) {
            if (!isset($article['configurator'])) {
                continue;
            }
            $configurator = $article['configurator'];
            static::assertSame($article['number'], $configurator['variants'][0]['number'], 'The first variant is the main variant');

            $combinations = [];
            foreach ($configurator['variants'] as $variant) {
                static::assertCount(\count($configurator['groups']), $variant['options'], $variant['number']);
                foreach ($variant['options'] as $index => $option) {
                    $names = array_column($configurator['groups'][$index]['options'], 'de');
                    static::assertContains($option, $names, $variant['number']);
                }
                $combinations[] = implode('|', $variant['options']);
            }
            static::assertSame($combinations, array_values(array_unique($combinations)), 'Each option combination only once');

            $firstGroup = array_column($configurator['groups'][0]['options'], 'de');
            foreach ($configurator['imageOptions'] as $image => $option) {
                static::assertContains($image, $article['images']);
                static::assertContains($option, $firstGroup);
            }
        }
    }

    public function testImagePathRejectsDirectories(): void
    {
        $this->expectException(RuntimeException::class);
        $this->catalog->getImagePath('../catalog.php');
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    private function getAllStrings(array $data): array
    {
        $strings = [];
        array_walk_recursive($data, static function ($value, $key) use (&$strings): void {
            if (\is_string($value)) {
                $strings[] = $value;
            }
            if (\is_string($key)) {
                $strings[] = $key;
            }
        });

        return $strings;
    }
}
