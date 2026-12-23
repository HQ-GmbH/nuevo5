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

namespace Shopware\Tests\Functional\Bundle\EmotionBundle\ComponentHandler;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\EmotionBundle\ComponentHandler\BannerComponentHandler;
use Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementConfig;
use Shopware\Bundle\SearchBundle\BatchProductSearchResult;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

class BannerComponentHandlerTest extends TestCase
{
    public function testLinkedAreaHasTheNameOfTheProduct(): void
    {
        $area = ['x' => 1, 'y' => 2, 'width' => 30, 'height' => 40, 'link' => 'SW10170'];
        $category = ['x' => 5, 'y' => 6, 'width' => 30, 'height' => 40, 'link' => 'https://example.org/angebote'];
        $element = new Element();
        $element->setId(7);
        $element->setConfig(new ElementConfig());
        $element->getConfig()->set('bannerMapping', [$area, $category]);
        $product = new ListProduct(170, 407, 'SW10170');
        $product->setName('Sonnenbrille "Red"');
        $collection = new ResolvedDataCollection();
        $collection->setBatchResult(new BatchProductSearchResult(['emotion-banner--7-' . md5('123040SW10170') => [$product]]));

        (new BannerComponentHandler())->handle($collection, $element, static::createStub(ShopContextInterface::class));

        $mappings = $element->getConfig()->get('bannerMapping');
        static::assertSame('Sonnenbrille "Red"', $mappings[0]['productName']);
        static::assertStringContainsString('sArticle=170', $mappings[0]['link']);
        static::assertSame($category, $mappings[1]);
    }
}
