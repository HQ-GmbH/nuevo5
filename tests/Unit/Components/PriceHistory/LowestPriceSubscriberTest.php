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

namespace Shopware\Tests\Unit\Components\PriceHistory;

use Enlight_Event_EventArgs;
use Nuevo5\Components\PriceHistory\LowestPriceProvider;
use Nuevo5\Components\PriceHistory\LowestPriceSubscriber;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;
use Shopware\Bundle\StoreFrontBundle\Struct\Customer\Group;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Price;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\PriceRule;

#[AllowMockObjectsWithoutExpectations]
class LowestPriceSubscriberTest extends TestCase
{
    /**
     * @var LowestPriceProvider&MockObject
     */
    private LowestPriceProvider $provider;

    private LowestPriceSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = $this->createMock(LowestPriceProvider::class);
        $this->subscriber = new LowestPriceSubscriber($this->provider);
    }

    public function testReferencePriceIsConvertedWithTaxFactorAndPercentIsBasedOnIt(): void
    {
        // Net 10.00 = gross 11.90; lowest net price of the last 30 days 12.00 = gross 14.28.
        $this->provider->method('get')->with(15, 'EK', 1)->willReturn(['current' => 10.0, 'lowest' => 12.0]);

        $data = $this->convert(10.0, 11.9, 20.0, ['pseudopricePercent' => ['int' => 41, 'float' => 40.5]]);

        static::assertSame(14.28, $data['lowestPrice30Days']['price']);
        static::assertSame(12.0, $data['lowestPrice30Days']['net']);
        static::assertSame(16.67, $data['pseudopricePercent']['float']);
        static::assertSame(17, $data['pseudopricePercent']['int']);
    }

    public function testNoPercentIfPriceIsNotBelowReference(): void
    {
        $this->provider->method('get')->willReturn(['current' => 10.0, 'lowest' => 10.0]);

        $data = $this->convert(10.0, 11.9, 20.0, ['pseudopricePercent' => ['int' => 41, 'float' => 40.5]]);

        static::assertSame(11.9, $data['lowestPrice30Days']['price']);
        static::assertNull($data['pseudopricePercent']);
    }

    public function testNothingIsAddedWithoutReferenceValue(): void
    {
        $this->provider->method('get')->willReturn(['current' => 10.0, 'lowest' => null]);

        static::assertArrayNotHasKey('lowestPrice30Days', $this->convert(10.0, 11.9, 20.0));
    }

    public function testNothingIsAddedIfHistoryDoesNotKnowTheCurrentPrice(): void
    {
        $this->provider->method('get')->willReturn(['current' => 9.0, 'lowest' => 12.0]);

        static::assertArrayNotHasKey('lowestPrice30Days', $this->convert(10.0, 11.9, 20.0));
    }

    public function testNothingIsAddedWithoutCrossedOutPrice(): void
    {
        $this->provider->expects(static::never())->method('get');

        $data = $this->convert(10.0, 11.9, 20.0, [], false);

        static::assertArrayNotHasKey('lowestPrice30Days', $data);
    }

    public function testDisplayCanBeSwitchedOff(): void
    {
        $this->provider->expects(static::never())->method('get');
        $this->provider->expects(static::never())->method('preload');
        $subscriber = new LowestPriceSubscriber($this->provider, ['display' => false]);

        $args = new Enlight_Event_EventArgs(['product' => $this->product(10.0, 20.0)]);
        $args->setReturn(['has_pseudoprice' => true, 'price_numeric' => 11.9]);
        static::assertArrayNotHasKey('lowestPrice30Days', $subscriber->onListProduct($args));

        $list = new ListProduct(5, 5, 'A');
        $list->setListingPrice($this->price(10.0, 20.0));
        $subscriber->preloadList(new Enlight_Event_EventArgs(['products' => [$list]]));
    }

    public function testNothingIsLoadedForFromPrices(): void
    {
        $this->provider->expects(static::never())->method('preload');
        $product = $this->product(8.0, 12.0);
        $product->setDisplayFromPrice(true);

        $this->subscriber->preloadList(new Enlight_Event_EventArgs(['products' => [$product]]));
    }

    public function testNothingIsAddedForFromPrices(): void
    {
        $this->provider->expects(static::never())->method('get');

        $product = $this->product(10.0, 20.0);
        $product->setDisplayFromPrice(true);
        $args = new Enlight_Event_EventArgs(['product' => $product]);
        $args->setReturn(['has_pseudoprice' => true, 'price_numeric' => 11.9]);

        static::assertArrayNotHasKey('lowestPrice30Days', $this->subscriber->onListProduct($args));
    }

    public function testPerishableNoticeReplacesLowestPrice(): void
    {
        // § 11 Abs. 4 Nr. 2 PAngV: reduction because of imminent spoilage, made recognisable by the notice
        $this->provider->expects(static::never())->method('get');
        $this->provider->expects(static::never())->method('preload');

        $product = $this->product(10.0, 20.0);
        $product->addAttribute('core', new Attribute([LowestPriceSubscriber::PERISHABLE_ATTRIBUTE => ' Reduziert wegen kurzer Haltbarkeit ']));
        $args = new Enlight_Event_EventArgs(['product' => $product]);
        $args->setReturn(['has_pseudoprice' => true, 'price_numeric' => 11.9, 'pseudopricePercent' => ['int' => 41, 'float' => 40.5]]);

        $data = $this->subscriber->onListProduct($args);

        static::assertArrayNotHasKey('lowestPrice30Days', $data);
        static::assertSame('Reduziert wegen kurzer Haltbarkeit', $data['perishableNotice']);
        static::assertSame(['int' => 41, 'float' => 40.5], $data['pseudopricePercent']);

        $this->subscriber->preloadList(new Enlight_Event_EventArgs(['products' => [$product]]));
    }

    public function testEmptyPerishableNoticeIsIgnored(): void
    {
        $this->provider->method('get')->willReturn(['current' => 10.0, 'lowest' => 12.0]);

        $product = $this->product(10.0, 20.0);
        $product->addAttribute('core', new Attribute([LowestPriceSubscriber::PERISHABLE_ATTRIBUTE => ' ']));
        $args = new Enlight_Event_EventArgs(['product' => $product]);
        $args->setReturn(['has_pseudoprice' => true, 'price_numeric' => 11.9]);

        $data = $this->subscriber->onListProduct($args);

        static::assertArrayNotHasKey('perishableNotice', $data);
        static::assertSame(14.28, $data['lowestPrice30Days']['price']);
    }

    public function testPreloadCollectsAllProductsWithReduction(): void
    {
        $this->provider->expects(static::once())->method('preload')->with([15, 16], ['EK', 'EK']);

        $noReduction = new ListProduct(7, 7, 'C');
        $noReduction->setListingPrice($this->price(10.0, 10.0));
        // Article and variant ids differ: the history is kept per variant.
        $a = new ListProduct(5, 15, 'A');
        $a->setListingPrice($this->price(10.0, 20.0));
        $b = new ListProduct(6, 16, 'B');
        $b->setListingPrice($this->price(10.0, 20.0));

        $this->subscriber->preloadList(new Enlight_Event_EventArgs(['products' => [$a, $noReduction, $b]]));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function convert(float $net, float $gross, float $pseudo, array $data = [], bool $hasPseudo = true): array
    {
        $args = new Enlight_Event_EventArgs(['product' => $this->product($net, $pseudo)]);
        $args->setReturn($data + ['has_pseudoprice' => $hasPseudo, 'price_numeric' => $gross]);

        return $this->subscriber->onListProduct($args);
    }

    private function product(float $net, float $pseudo): ListProduct
    {
        $product = new ListProduct(5, 15, 'A');
        $product->setListingPrice($this->price($net, $pseudo));

        return $product;
    }

    private function price(float $net, float $pseudo): Price
    {
        $group = new Group();
        $group->setKey('EK');
        $rule = new PriceRule();
        $rule->setPrice($net);
        $rule->setPseudoPrice($pseudo);
        $rule->setFrom(1);
        $rule->setCustomerGroup($group);
        $price = new Price($rule);
        $price->setCalculatedPrice($net);
        $price->setCalculatedPseudoPrice($pseudo);

        return $price;
    }
}
