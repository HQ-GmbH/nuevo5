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

namespace Nuevo5\AdminApi\Emotion;

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\ProductStream\ProductConditionPreview;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\AutofillLayout;
use Nuevo5\Components\Emotion\AutofillProducts;
use Nuevo5\Components\Emotion\AutofillReferences;
use Nuevo5\Components\Emotion\AutofillResult;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;

/**
 * Articles for the free areas of a shopping world and their places, for the editor. Calculates with the classes of the
 * shop and stores nothing.
 *
 * @phpstan-import-type Area from AutofillLayout
 */
final class AutofillPreview
{
    /**
     * @param Closure(): AutofillProducts $products
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly AutofillReferences $references,
        private readonly Closure $products,
        private readonly ProductConditionPreview $contexts,
        private readonly MediaLibrary $media,
        private readonly EmotionShops $shops,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function calculate(AutofillPreviewInput $input): array
    {
        // A deleted stream or category is no error here: the answer names the source, and the shop goes on with the next
        $errors = array_values(array_filter($this->references->errors($input->config), static fn (array $error): bool => $error['code'] !== 'not_found'));
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $shopId = $input->shopId ?? $this->shops->preferred($input->categoryIds);
        $context = $this->contexts->context($shopId, $input->currencyId, $input->customerGroupKey);

        $layout = AutofillLayout::fromConfig($input->config, $input->cols, $input->mode, $input->devices, $input->elements);
        $slots = $layout->slots();
        // As the shop: without a free place there is only something to look for if a button leads to further articles
        $result = $input->config->active() && ($slots > 0 || $input->config->loadMore)
            ? ($this->products)()->find($input->config, $input->categoryIds, $this->articleIds($input->articleNumbers), 0, $slots, $context)
            : new AutofillResult([], false, array_fill(0, \count($input->config->sources), AutofillResult::STATE_UNUSED));
        $placed = \count($result->products);
        $positions = [];
        $free = [];
        foreach (AutofillConfig::VIEWS as $view) {
            $positions[$view] = $layout->positions($view, $placed);
            $free[$view] = $layout->freeCells($view, $placed);
        }

        return [
            'shopId' => $shopId,
            'reference' => $layout->referenceView(),
            'slots' => $slots,
            'placed' => $placed,
            'currency' => (string) $context->getCurrency()->getCurrency(),
            'items' => $this->items($result->products, $positions),
            'free' => $free,
            'sources' => array_map(static fn (string $state): array => ['state' => $state], $result->states),
        ];
    }

    /**
     * @param list<ListProduct>         $products
     * @param array<string, list<Area>> $positions by view
     *
     * @return list<array<string, mixed>>
     */
    private function items(array $products, array $positions): array
    {
        $covers = array_map(static fn (ListProduct $product): int => (int) $product->getCover()?->getId(), $products);
        $media = $this->media->byIds(array_values(array_unique(array_filter($covers))));
        $items = [];
        foreach ($products as $index => $product) {
            $price = $product->getCheapestPrice()?->getCalculatedPrice();
            $items[] = [
                'id' => (int) $product->getId(),
                'number' => (string) $product->getNumber(),
                'name' => (string) $product->getName(),
                'price' => $price !== null ? (float) $price : null,
                'thumbnail' => $media[$covers[$index]]['previewPath'] ?? null,
                'viewports' => array_map(static fn (array $areas): array => $areas[$index], $positions),
            ];
        }

        return $items;
    }

    /**
     * Numbers without an article are ignored: an element can name a deleted one.
     *
     * @param list<string> $numbers
     *
     * @return list<int>
     */
    private function articleIds(array $numbers): array
    {
        return $numbers === [] ? [] : array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT DISTINCT articleID FROM s_articles_details WHERE ordernumber IN (?)',
            [$numbers],
            [ArrayParameterType::STRING]
        ));
    }
}
