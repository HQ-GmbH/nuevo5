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

namespace Nuevo5\Components\Emotion;

use Psr\Log\LoggerInterface;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\Sorting\RandomSorting;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\SearchBundle\StoreFrontCriteriaFactoryInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ListProductServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\ProductStream\RepositoryInterface;

/**
 * Articles for the free areas of a shopping world: the sources in their order, each article once, as a visitor of the
 * shop finds them (shop category, customer group, price).
 *
 * Each source is searched with a limit, without counting and without facets; only the articles of the requested part are
 * loaded.
 *
 * @phpstan-import-type Source from AutofillConfig
 */
class AutofillProducts
{
    /**
     * Rows read of one source at most; a search server refuses to go further by default
     */
    private const MAX_ROWS = 10000;

    public function __construct(
        private readonly AutofillReferences $references,
        private readonly StoreFrontCriteriaFactoryInterface $criteriaFactory,
        private readonly RepositoryInterface $streams,
        private readonly ProductNumberSearchInterface $search,
        private readonly ListProductServiceInterface $listProducts,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Articles that the search finds but the shop does not show leave no gap: the part is shorter then. It is not topped
     * up from the next part, whose articles have a fixed place in the order.
     *
     * @param list<int> $categoryIds categories assigned to the shopping world, for a source without own category
     * @param list<int> $excludedIds IDs of articles that must not appear
     * @param int       $count       0: only find out whether there are articles at all
     */
    public function find(AutofillConfig $config, array $categoryIds, array $excludedIds, int $offset, int $count, ShopContextInterface $context): AutofillResult
    {
        $excluded = array_fill_keys($excludedIds, true);
        // One more shows whether another part follows
        $wanted = $offset + $count + 1;
        $numbers = [];
        $states = [];
        $random = false;
        foreach ($config->sources as $source) {
            if (\count($numbers) >= $wanted) {
                $states[] = AutofillResult::STATE_UNUSED;
                continue;
            }
            $criteria = $this->createCriteria($source, $config, $categoryIds, $context);
            if ($criteria === null) {
                $states[] = AutofillResult::STATE_MISSING;
                continue;
            }
            $random = $random || $this->isRandom($criteria);
            $criteria->setFetchCount(false);
            $rows = 0;
            $limit = $wanted + \count($excluded);
            do {
                $criteria->offset($rows)->limit(min($limit, self::MAX_ROWS - $rows));
                $products = $this->search->search($criteria, $context)->getProducts();
                foreach ($products as $product) {
                    $id = (int) $product->getId();
                    if (!isset($excluded[$id])) {
                        $numbers[$id] ??= (string) $product->getNumber();
                    }
                }
                $rows += \count($products);
                // Product streams can list the variants of an article one by one: then the rows are more than the articles
                $isFinished = \count($products) < $limit || $rows >= self::MAX_ROWS;
                $limit *= 2;
            } while (!$isFinished && \count($numbers) < $wanted);
            $states[] = $rows === 0 ? AutofillResult::STATE_EMPTY : AutofillResult::STATE_OK;
        }
        // A random order has no second part: it would repeat articles of the first one
        if ($random && $offset > 0) {
            return new AutofillResult([], false, $states);
        }

        $part = \array_slice($numbers, $offset, $count);
        $products = $part === [] ? [] : array_values($this->listProducts->getList($part, $context));
        if ($config->onlyAvailable) {
            $products = array_values(array_filter(
                $products,
                static fn (ListProduct $product): bool => $product->isAvailable() || $product->hasAvailableVariant()
            ));
        }

        return new AutofillResult($products, !$random && \count($numbers) >= $wanted, $states);
    }

    /**
     * @param Source    $source
     * @param list<int> $categoryIds
     */
    private function createCriteria(array $source, AutofillConfig $config, array $categoryIds, ShopContextInterface $context): ?Criteria
    {
        $criteria = $this->criteriaFactory->createBaseCriteria([(int) $context->getShop()->getCategory()->getId()], $context);
        $found = $source['type'] === 'stream'
            ? $this->applyStream($criteria, $source['streamId'])
            : $this->applyCategory($criteria, $source['categoryId'] === null ? $categoryIds : [$source['categoryId']], $source['sortingId']);
        if (!$found) {
            return null;
        }
        if ($config->onlyAvailable) {
            $criteria->addBaseCondition(new InStockCondition());
        }
        $criteria->resetFacets();

        return $criteria;
    }

    private function applyStream(Criteria $criteria, int $streamId): bool
    {
        // The repository adds no condition for a missing stream, the search would find all articles of the shop
        if (!$this->references->streamExists($streamId)) {
            $this->logger->warning(sprintf('Shopping world, automatic articles: product stream %d does not exist.', $streamId));

            return false;
        }

        // Conditions are kept by name: those of the stream would replace the limits of the shop
        $own = $criteria->getBaseConditions();
        $this->streams->prepareCriteria($criteria, $streamId);
        foreach ($own as $name => $condition) {
            $current = $criteria->getBaseCondition($name);
            if ($current === $condition) {
                continue;
            }
            $criteria->addBaseCondition($condition);
            if ($current instanceof CategoryCondition) {
                $criteria->addCondition($current);
            }
        }

        return true;
    }

    /**
     * @param list<int> $categoryIds
     */
    private function applyCategory(Criteria $criteria, array $categoryIds, ?int $sortingId): bool
    {
        $existing = $this->references->existingCategories($categoryIds);
        if ($existing === []) {
            $this->logger->warning(sprintf('Shopping world, automatic articles: no category found (%s).', implode(', ', $categoryIds) ?: '-'));

            return false;
        }
        $criteria->addCondition(new CategoryCondition($existing));

        $sorting = $this->references->sorting($sortingId);
        if ($sorting === null) {
            // The search orders by the ID then
            $this->logger->warning(sprintf('Shopping world, automatic articles: sorting %s does not exist.', $sortingId ?? '-'));

            return true;
        }
        $sortings = json_decode($sorting, true);
        foreach (\is_array($sortings) ? $this->streams->unserialize($sortings) : [] as $part) {
            if ($part instanceof SortingInterface) {
                $criteria->addSorting($part);
            }
        }

        return true;
    }

    private function isRandom(Criteria $criteria): bool
    {
        foreach ($criteria->getSortings() as $sorting) {
            if ($sorting instanceof RandomSorting) {
                return true;
            }
        }

        return false;
    }
}
