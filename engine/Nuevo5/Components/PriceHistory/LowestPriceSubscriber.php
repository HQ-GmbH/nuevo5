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

namespace Nuevo5\Components\PriceHistory;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Price;

/**
 * Adds the lowest price of the last 30 days (§ 11 PAngV) to the product arrays of the storefront.
 *
 * Added key: lowestPrice30Days (array with 'price', the lowest price in the display currency and tax mode of the
 * shop, and 'net'). It is set only for products with a crossed-out price. The percentage of the reduction
 * (pseudopricePercent) is then based on this reference price, not on the crossed-out price: a reduction announced
 * in the storefront has to be calculated from the lowest price of the last 30 days (CJEU, C-330/23).
 *
 * Nothing is set if no reliable value exists (no history, history shorter than 30 days, price shown as "from").
 *
 * Exception of § 11 Abs. 4 Nr. 2 PAngV: if the free text field nuevo5_perishable_notice of the variant is filled (the
 * price was reduced because the goods are about to spoil or reach the end of their shelf life), the lowest price is
 * not determined; the key perishableNotice carries the notice, which the templates show instead, so that the reason
 * is made recognisable to consumers. The percentage then stays as calculated by the core.
 */
class LowestPriceSubscriber implements SubscriberInterface
{
    public const PERISHABLE_ATTRIBUTE = 'nuevo5_perishable_notice';

    /**
     * @param array{display?: bool} $config Block nuevo5_price_history of config.php
     */
    public function __construct(
        private readonly LowestPriceProvider $provider,
        private readonly array $config = []
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'Legacy_Struct_Converter_Convert_List_Product_List' => 'preloadList',
            'Legacy_Struct_Converter_Convert_List_Product' => 'onListProduct',
            'Legacy_Struct_Converter_Convert_Product' => 'onProduct',
        ];
    }

    public function preloadList(Enlight_Event_EventArgs $args): void
    {
        if (!$this->isEnabled()) {
            return;
        }

        $ids = [];
        $groups = [];
        foreach ((array) $args->get('products') as $product) {
            // onListProduct() needs no lowest price for a price shown as "from"
            if (!$product instanceof ListProduct || $product->displayFromPrice()) {
                continue;
            }
            $price = $product->getListingPrice();
            if ($price === null || !$this->hasReduction($price->getCalculatedPrice(), $price->getCalculatedPseudoPrice())
                || self::perishableNotice($product) !== null) {
                continue;
            }
            // The price history is kept per variant (s_articles_details.id).
            $ids[] = $product->getVariantId();
            $groups[] = (string) $price->getCustomerGroup()->getKey();
        }

        if ($ids !== []) {
            $this->provider->preload($ids, $groups);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function onListProduct(Enlight_Event_EventArgs $args): array
    {
        $data = $args->getReturn();
        $product = $args->get('product');
        if (!$this->isEnabled() || !$product instanceof ListProduct || $product->displayFromPrice()) {
            return $data;
        }

        return $this->enrich($data, $product, $product->getListingPrice());
    }

    /**
     * @return array<string, mixed>
     */
    public function onProduct(Enlight_Event_EventArgs $args): array
    {
        $data = $args->getReturn();
        $product = $args->get('product');
        if (!$this->isEnabled() || !$product instanceof Product) {
            return $data;
        }

        return $this->enrich($data, $product, $product->getVariantPrice());
    }

    /**
     * Notice of the variant for the exception of § 11 Abs. 4 Nr. 2 PAngV (translated by the core), or null.
     */
    public static function perishableNotice(ListProduct $product): ?string
    {
        $attribute = $product->getAttribute('core');
        if ($attribute === null) {
            return null;
        }
        $value = $attribute->get(self::PERISHABLE_ATTRIBUTE);

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function enrich(array $data, ListProduct $product, ?Price $price): array
    {
        if ($price === null || empty($data['has_pseudoprice']) || !\is_numeric($data['price_numeric'] ?? null)) {
            return $data;
        }

        $notice = self::perishableNotice($product);
        if ($notice !== null) {
            $data['perishableNotice'] = $notice;

            return $data;
        }

        $netPrice = $price->getRule()->getPrice();
        $calculated = (float) $data['price_numeric'];
        if ($netPrice <= 0 || $calculated <= 0) {
            return $data;
        }

        $entry = $this->provider->get($product->getVariantId(), (string) $price->getCustomerGroup()->getKey(), (int) $price->getFrom());
        // The history is outdated if it does not know the price that is valid now: show nothing.
        if ($entry === null || $entry['lowest'] === null || abs($entry['current'] - $netPrice) > 0.000001) {
            return $data;
        }

        // The factor contains tax, discount of the customer group and rounding rules of the price calculation.
        $reference = round($entry['lowest'] * $calculated / $netPrice, 2);

        $data['lowestPrice30Days'] = ['price' => $reference, 'net' => $entry['lowest']];

        if ($reference > $calculated) {
            $percent = round(($reference - $calculated) / $reference * 100, 2);
            $data['pseudopricePercent'] = ['int' => (int) round($percent), 'float' => $percent];
        } else {
            // No reduction compared to the lowest price of the last 30 days.
            $data['pseudopricePercent'] = null;
        }

        return $data;
    }

    private function isEnabled(): bool
    {
        return (bool) ($this->config['display'] ?? true);
    }

    private function hasReduction(?float $price, ?float $pseudoPrice): bool
    {
        return $pseudoPrice !== null && $price !== null && $pseudoPrice > $price;
    }
}
