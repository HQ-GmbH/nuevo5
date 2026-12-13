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

namespace Nuevo5\DemoData;

use RuntimeException;

/**
 * Read access to the catalogue of the nuevo5 demo data (catalog.php) and its images.
 *
 * @phpstan-type Texts array{de: string, en: string}
 * @phpstan-type Manufacturer array{name: string, description: Texts}
 * @phpstan-type Category array{name: Texts}
 * @phpstan-type ConfiguratorGroup array{name: Texts, options: list<Texts>}
 * @phpstan-type Variant array{number: string, options: list<string>, price: float, stock: int}
 * @phpstan-type Configurator array{groups: list<ConfiguratorGroup>, variants: list<Variant>, imageOptions: array<string, string>}
 * @phpstan-type Article array{
 *     number: string,
 *     category: string,
 *     manufacturer: string,
 *     name: Texts,
 *     description: Texts,
 *     descriptionLong: Texts,
 *     price: float,
 *     pseudoPrice?: float,
 *     taxRate: float,
 *     stock: int,
 *     weight: float,
 *     material: Texts,
 *     images: list<string>,
 *     similar: list<string>,
 *     related: list<string>,
 *     highlight?: bool,
 *     configurator?: Configurator
 * }
 * @phpstan-type Premium array{
 *     number: string,
 *     manufacturer: string,
 *     name: Texts,
 *     description: Texts,
 *     descriptionLong: Texts,
 *     price: float,
 *     taxRate: float,
 *     stock: int,
 *     weight: float,
 *     material: Texts,
 *     images: list<string>,
 *     startprice: float
 * }
 * @phpstan-type Emotion array{name: string, banner: string, sliderTitle: Texts, sliderArticles: list<string>}
 * @phpstan-type Blog array{category: Texts, title: Texts, shortDescription: Texts, description: Texts, image: string, articles: list<string>}
 * @phpstan-type Catalog array{
 *     manufacturers: array<string, Manufacturer>,
 *     categories: array<string, Category>,
 *     propertyGroup: array{name: Texts, option: Texts},
 *     articles: list<Article>,
 *     premiums: list<Premium>,
 *     emotion: Emotion,
 *     blog: Blog
 * }
 */
class DemoDataCatalog
{
    /**
     * Prefix of all order numbers of the demo data. The old demo data use "SW", so both can live side by side.
     */
    public const NUMBER_PREFIX = 'N5-';

    /**
     * Prefix of all image files and therefore of the media names created by the demo data.
     */
    public const MEDIA_PREFIX = 'nuevo5-demo-';

    /**
     * Value of the category attribute "attribute1" that marks the categories created by the demo data.
     */
    public const CATEGORY_MARKER = 'nuevo5-demodata';

    /**
     * @var Catalog|null
     */
    private ?array $catalog = null;

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? __DIR__;
    }

    /**
     * @return Catalog
     */
    public function getCatalog(): array
    {
        if ($this->catalog === null) {
            $file = $this->directory . '/catalog.php';
            if (!is_file($file)) {
                throw new RuntimeException(sprintf('Demo data catalogue "%s" not found', $file));
            }
            /** @var Catalog $catalog */
            $catalog = require $file;
            $this->catalog = $catalog;
        }

        return $this->catalog;
    }

    /**
     * @return array<string, Manufacturer>
     */
    public function getManufacturers(): array
    {
        return $this->getCatalog()['manufacturers'];
    }

    /**
     * @return array<string, Category>
     */
    public function getCategories(): array
    {
        return $this->getCatalog()['categories'];
    }

    /**
     * @return array{name: Texts, option: Texts}
     */
    public function getPropertyGroup(): array
    {
        return $this->getCatalog()['propertyGroup'];
    }

    /**
     * @return list<Article>
     */
    public function getArticles(): array
    {
        return $this->getCatalog()['articles'];
    }

    /**
     * Premium articles (free gifts from a basket value, s_addon_premiums).
     *
     * @return list<Premium>
     */
    public function getPremiums(): array
    {
        return $this->getCatalog()['premiums'];
    }

    /**
     * @return Emotion
     */
    public function getEmotion(): array
    {
        return $this->getCatalog()['emotion'];
    }

    /**
     * @return Blog
     */
    public function getBlog(): array
    {
        return $this->getCatalog()['blog'];
    }

    /**
     * All order numbers of the catalogue (main and variant numbers, premium articles).
     *
     * @return list<string>
     */
    public function getAllNumbers(): array
    {
        $numbers = [];
        foreach ($this->getArticles() as $article) {
            $numbers[] = $article['number'];
            foreach ($article['configurator']['variants'] ?? [] as $variant) {
                if ($variant['number'] !== $article['number']) {
                    $numbers[] = $variant['number'];
                }
            }
        }
        foreach ($this->getPremiums() as $premium) {
            $numbers[] = $premium['number'];
        }

        return $numbers;
    }

    /**
     * All image file names referenced by the catalogue.
     *
     * @return list<string>
     */
    public function getAllImages(): array
    {
        $images = [];
        foreach (array_merge($this->getArticles(), $this->getPremiums()) as $article) {
            foreach ($article['images'] as $image) {
                $images[] = $image;
            }
        }
        $images[] = $this->getEmotion()['banner'];
        $images[] = $this->getBlog()['image'];

        return array_values(array_unique($images));
    }

    public function getImagePath(string $fileName): string
    {
        if (basename($fileName) !== $fileName) {
            throw new RuntimeException(sprintf('Invalid image file name "%s"', $fileName));
        }

        return $this->directory . '/images/' . $fileName;
    }
}
