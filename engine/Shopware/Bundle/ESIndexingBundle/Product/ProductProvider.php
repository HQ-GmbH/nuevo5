<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\ESIndexingBundle\Product;

use DateTimeInterface;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Dbal\GroupedResult;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\ESIndexingBundle\IdentifierSelector;
use Shopware\Bundle\ESIndexingBundle\ProviderInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Product;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\SearchBundleDBAL\VariantHelperInterface;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\FieldHelper;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\PropertyHydrator;
use Shopware\Bundle\StoreFrontBundle\Gateway\ListProductGatewayInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CheapestPriceServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ConfiguratorServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\Core\ContextService;
use Shopware\Bundle\StoreFrontBundle\Service\PriceCalculationServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\VoteServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Configurator\Group;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\Product\Price;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware_Components_Config;

class ProductProvider implements ProviderInterface
{
    /**
     * @var ContextServiceInterface
     */
    private $contextService;

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var ListProductGatewayInterface
     */
    private $productGateway;

    /**
     * @var CheapestPriceServiceInterface
     */
    private $cheapestPriceService;

    /**
     * @var VoteServiceInterface
     */
    private $voteService;

    /**
     * @var IdentifierSelector
     */
    private $identifierSelector;

    /**
     * @var PriceCalculationServiceInterface
     */
    private $priceCalculationService;

    /**
     * @var FieldHelper
     */
    private $fieldHelper;

    /**
     * @var PropertyHydrator
     */
    private $propertyHydrator;

    /**
     * @var ConfiguratorServiceInterface
     */
    private $configuratorService;

    /**
     * @var VariantHelperInterface
     */
    private $variantHelper;

    /**
     * @var ProductListingVariationLoader
     */
    private $listingVariationLoader;

    /**
     * @var ProductConfigurationLoader
     */
    private $configurationLoader;

    /**
     * @var CrudServiceInterface
     */
    private $crudService;

    /**
     * @var array
     */
    private $attributeConfigList;

    /**
     * @var ProductManualPositionLoaderInterface
     */
    private $manualPositionLoader;

    /**
     * @var Shopware_Components_Config
     */
    private $config;

    private ?ProductSortingLoader $sortingLoader;

    private ?ProductListingLoader $listingLoader;

    private ?ProductListingPriceLoader $listingPriceLoader;

    public function __construct(
        ListProductGatewayInterface $productGateway,
        CheapestPriceServiceInterface $cheapestPriceService,
        VoteServiceInterface $voteService,
        ContextServiceInterface $contextService,
        Connection $connection,
        IdentifierSelector $identifierSelector,
        PriceCalculationServiceInterface $priceCalculationService,
        FieldHelper $fieldHelper,
        PropertyHydrator $propertyHydrator,
        ConfiguratorServiceInterface $configuratorService,
        VariantHelperInterface $variantHelper,
        ProductConfigurationLoader $configurationLoader,
        ProductListingVariationLoader $visibilityLoader,
        CrudServiceInterface $crudService,
        ProductManualPositionLoaderInterface $manualPositionLoader,
        Shopware_Components_Config $config,
        ?ProductSortingLoader $sortingLoader = null,
        ?ProductListingLoader $listingLoader = null,
        ?ProductListingPriceLoader $listingPriceLoader = null
    ) {
        $this->productGateway = $productGateway;
        $this->cheapestPriceService = $cheapestPriceService;
        $this->voteService = $voteService;
        $this->contextService = $contextService;
        $this->connection = $connection;
        $this->identifierSelector = $identifierSelector;
        $this->priceCalculationService = $priceCalculationService;
        $this->fieldHelper = $fieldHelper;
        $this->propertyHydrator = $propertyHydrator;
        $this->configuratorService = $configuratorService;
        $this->variantHelper = $variantHelper;
        $this->configurationLoader = $configurationLoader;
        $this->listingVariationLoader = $visibilityLoader;
        $this->crudService = $crudService;
        $this->manualPositionLoader = $manualPositionLoader;
        $this->config = $config;
        $this->sortingLoader = $sortingLoader;
        $this->listingLoader = $listingLoader;
        $this->listingPriceLoader = $listingPriceLoader;
    }

    /**
     * {@inheritdoc}
     */
    public function get(Shop $shop, $numbers)
    {
        $context = $this->contextService->createShopContext(
            $shop->getId(),
            null,
            ContextService::FALLBACK_CUSTOMER_GROUP
        );

        $availability = null;
        $combinations = null;
        $configurations = null;
        $variantConfiguration = null;
        $products = $this->productGateway->getList($numbers, $context);
        $average = $this->voteService->getAverages($products, $context);
        $cheapest = $this->getCheapestPrices($products, $shop->getId());
        $calculated = $this->getCalculatedPrices($shop, $products, $cheapest);
        $categories = $this->getCategories($products);
        $properties = $this->getProperties($products, $context);

        $variantFacet = $this->variantHelper->getVariantFacet();

        $productIds = array_map(
            static function (ListProduct $product) {
                return $product->getId();
            },
            $products
        );

        if ($variantFacet) {
            $variantConfiguration = $this->configuratorService->getProductsConfigurations($products, $context);

            $configurations = $this->configurationLoader->getConfigurations($productIds, $context);

            $combinations = $this->configurationLoader->getCombinations($productIds);

            $availability = $this->listingVariationLoader->getAvailability($products, $variantConfiguration, $variantFacet);
        }

        $listings = null;
        $listingPrices = [];
        $prices = [];
        if ($this->listingLoader !== null && $this->listingPriceLoader !== null) {
            $variantOptions = $this->listingLoader->getVariantOptions(array_values(array_unique(array_map(\intval(...), $productIds))));
            $listings = $this->listingLoader->load($variantOptions, $variantFacet);
            $prices = $this->listingPriceLoader->load($variantOptions, array_values($this->getPriceContexts($shop)), $variantFacet);
            foreach ($products as $product) {
                $listingPrices[$product->getNumber()] = $prices[(int) $product->getVariantId()]['entries'] ?? [];
            }
        } elseif ($variantFacet) {
            $listingPrices = $this->listingVariationLoader->getListingPrices($shop, $products, $variantConfiguration ?? [], $variantFacet);
        }

        $manualPositions = $this->manualPositionLoader->get($productIds);
        $variantIds = array_values(array_map(static fn (ListProduct $product): int => (int) $product->getVariantId(), $products));
        $deliveryTimes = $this->sortingLoader?->getDeliveryTimes($variantIds) ?? [];
        $sortKeys = $this->sortingLoader?->getSortKeys($variantIds, (int) $shop->getId()) ?? [];

        $result = [];
        foreach ($products as $listProduct) {
            $listing = $listings[(int) $listProduct->getVariantId()] ?? null;
            if ($listings !== null && $listing === null) {
                // Not found by the database search either, for example without a row in s_articles_attributes
                continue;
            }
            $product = Product::createFromListProduct($listProduct);
            $number = $product->getNumber();
            $id = $product->getId();

            $product->setHasStock($product->getStock() >= $product->getUnit()->getMinPurchase());

            if ($variantFacet && $variantConfiguration) {
                $this->addVariantSearchDetails($product, $configurations, $variantFacet, $variantConfiguration, $combinations, $listingPrices, $availability);
            } elseif (!$product->isMainVariant()) {
                continue;
            } elseif ($listing === null && !$listProduct->isAvailable()) {
                $product->setHasAvailableVariant(false);
            }

            if (isset($average[$number])) {
                $product->setVoteAverage($average[$number]);
            }

            if (isset($calculated[$number])) {
                $product->setCalculatedPrices($this->useListingPrices($calculated[$number], $prices[(int) $product->getVariantId()]['product'] ?? []));
            }
            if ($listing !== null) {
                $listing->pseudoPrices = $prices[(int) $product->getVariantId()]['pseudoPrices'] ?? [];
                $listing->nameSort = $sortKeys[(int) $product->getVariantId()]['name'] ?? null;
                $listing->changeTime = $sortKeys[(int) $product->getVariantId()]['changeTime'] ?? null;
                $product->setListing($listing);
            }
            if (isset($categories[$id])) {
                $product->setCategoryIds($categories[$id]);
            }
            if (isset($properties[$id])) {
                $product->setProperties($properties[$id]);
            }

            if (isset($manualPositions[$id])) {
                $product->setManualSorting($manualPositions[$id]);
            }

            $product->setDeliveryTime($deliveryTimes[(int) $product->getVariantId()] ?? null);
            $product->setManufacturerSortName($sortKeys[(int) $product->getVariantId()]['manufacturer'] ?? null);
            $product->setNumberSortName($sortKeys[(int) $product->getVariantId()]['number'] ?? null);

            $product->setFormattedCreatedAt(
                $this->formatDate($product->getCreatedAt())
            );
            $product->setFormattedUpdatedAt(
                $this->formatDate($product->getUpdatedAt())
            );
            $product->setFormattedReleaseDate(
                $this->formatDate($product->getReleaseDate())
            );
            $product->addAttributes(
                $this->parseAttributes($product->getAttributes())
            );

            $product->setCreatedAt(null);
            $product->setUpdatedAt(null);

            $product->setReleaseDate(null);
            $product->setPrices(null);
            $product->setPriceRules(null);
            $product->setCheapestPriceRule(null);
            $product->setCheapestPrice(null);
            $product->setCheapestUnitPrice(null);
            $product->setAvailableCombinations(null);
            $product->setFullConfiguration(null);
            $product->resetStates();

            if (!$this->isValid($shop, $product)) {
                continue;
            }
            $result[$number] = $product;
        }

        return $result;
    }

    protected function addVariantSearchDetails(
        Product $product,
        array $configurations,
        VariantFacet $variantFacet,
        array $variantConfiguration,
        array $combinations,
        array $listingPrices,
        array $availability
    ) {
        $id = $product->getId();
        $number = $product->getNumber();

        if (!\array_key_exists($id, $configurations)) {
            return;
        }

        $groupIds = array_map(function (Group $group) {
            return $group->getId();
        }, $configurations[$id]);

        if (!$this->neededToIndex($groupIds, $variantFacet)) {
            return;
        }

        $product->setFullConfiguration($configurations[$id]);

        if (\array_key_exists($number, $variantConfiguration)) {
            $product->setConfiguration($variantConfiguration[$number]);
        }
        if (\array_key_exists($id, $combinations)) {
            $product->setAvailableCombinations($combinations[$id]);
        }

        if ($product->getConfiguration()) {
            $product->setVisibility(
                $this->listingVariationLoader->getVisibility($product, $variantFacet)
            );

            $product->setFilterConfiguration(
                $this->buildFilterConfiguration(
                    $variantFacet->getExpandGroupIds(),
                    $product->getConfiguration(),
                    $product->getFullConfiguration()
                )
            );

            if (\array_key_exists($product->getNumber(), $listingPrices)) {
                $product->setListingVariationPrices(
                    $listingPrices[$product->getNumber()]
                );
            }

            if (\array_key_exists($number, $availability)) {
                $product->setAvailability($availability[$number]);
            }
        }
    }

    /**
     * Lists are sorted and filtered by the price the database search uses. It differs from the calculated one for
     * customer groups that have own prices for some of the variants only.
     *
     * @param array<string, Price> $calculated
     * @param array<string, float> $listingPrices
     *
     * @return array<string, Price>
     */
    private function useListingPrices(array $calculated, array $listingPrices): array
    {
        foreach (array_intersect_key($listingPrices, $calculated) as $key => $price) {
            $calculated[$key]->setCalculatedPrice($price);
        }

        return $calculated;
    }

    private function formatDate(?DateTimeInterface $date = null): ?string
    {
        return !$date ? null : $date->format('Y-m-d');
    }

    /**
     * @param ListProduct[] $products
     *
     * @return array[]
     */
    private function getCategories($products): array
    {
        $ids = array_map(function (BaseProduct $product) {
            return (int) $product->getId();
        }, $products);

        $query = $this->connection->createQueryBuilder();
        $query->select('mapping.articleID AS productId', 'categories.id', 'categories.path')
            ->from('s_articles_categories', 'mapping')
            ->innerJoin('mapping', 's_categories', 'categories', 'categories.id = mapping.categoryID')
            ->where('mapping.articleID IN (:ids)')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER);

        $data = $query->executeQuery()->fetchAllAssociative();

        $result = [];
        foreach ($data as $row) {
            $productId = (int) $row['productId'];
            $categories = [];
            if (isset($result[$productId])) {
                $categories = $result[$productId];
            }
            $temp = explode('|', $row['path']);
            $temp[] = $row['id'];

            $result[$productId] = array_merge($categories, $temp);
        }

        return array_map(function ($row) {
            return array_values(array_unique(array_filter($row)));
        }, $result);
    }

    /**
     * @param ListProduct[] $products
     */
    private function getProperties(array $products, ShopContextInterface $context): array
    {
        $ids = array_map(function (ListProduct $product) {
            return $product->getId();
        }, $products);

        $query = $this->connection->createQueryBuilder();

        $query
            ->addSelect('filterArticles.articleID as productId')
            ->addSelect(...$this->fieldHelper->getPropertyOptionFields())
            ->addSelect(...$this->fieldHelper->getMediaFields())
            ->from('s_filter_articles', 'filterArticles')
            ->innerJoin('filterArticles', 's_filter_values', 'propertyOption', 'propertyOption.id = filterArticles.valueID')
            ->leftJoin('propertyOption', 's_media', 'media', 'propertyOption.media_id = media.id')
            ->leftJoin('media', 's_media_attributes', 'mediaAttribute', 'mediaAttribute.mediaID = media.id')
            ->leftJoin('media', 's_media_album_settings', 'mediaSettings', 'mediaSettings.albumID = media.albumID')
            ->leftJoin('propertyOption', 's_filter_values_attributes', 'propertyOptionAttribute', 'propertyOptionAttribute.valueID = propertyOption.id')
            ->where('filterArticles.articleID IN (:ids)')
            ->addOrderBy('filterArticles.articleID')
            ->addOrderBy('propertyOption.value')
            ->addOrderBy('propertyOption.id')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER);

        $this->fieldHelper->addPropertyOptionTranslation($query, $context);
        $this->fieldHelper->addMediaTranslation($query, $context);

        $data = GroupedResult::fetchAllAssociativeGrouped($query->executeQuery());
        $properties = [];

        $hydrator = $this->propertyHydrator;
        foreach ($data as $productId => $values) {
            $options = array_map(static function ($row) use ($hydrator) {
                return $hydrator->hydrateOption($row);
            }, $values);
            $properties[$productId] = $options;
        }

        return $properties;
    }

    /**
     * @param ListProduct[] $products
     */
    private function getCheapestPrices(array $products, int $shopId): array
    {
        $keys = $this->identifierSelector->getCustomerGroupKeys();
        $prices = [];
        foreach ($keys as $key) {
            $context = $this->contextService->createShopContext($shopId, null, $key);
            $customerPrices = $this->cheapestPriceService->getList($products, $context);
            foreach ($customerPrices as $number => $price) {
                $prices[$number][$key] = $price;
            }
        }

        return $prices;
    }

    /**
     * @param ListProduct[] $products
     */
    private function getCalculatedPrices(Shop $shop, array $products, array $priceRules): array
    {
        $contexts = $this->getPriceContexts($shop);

        $prices = [];
        foreach ($products as $product) {
            $number = $product->getNumber();
            if (!isset($priceRules[$number])) {
                continue;
            }

            $rules = $priceRules[$number];

            foreach ($contexts as $context) {
                $customerGroup = $context->getCurrentCustomerGroup()->getKey();
                $key = $customerGroup . '_' . $context->getCurrency()->getId();

                $rule = $rules[$context->getFallbackCustomerGroup()->getKey()];
                if (isset($rules[$customerGroup])) {
                    $rule = $rules[$customerGroup];
                }

                $product->setCheapestPriceRule($rule);

                $this->priceCalculationService->calculateProduct($product, $context);

                $priceObj = $product->getCheapestUnitPrice();

                if ($this->config->get('calculateCheapestPriceWithMinPurchase')) {
                    $priceObj = $product->getCheapestPrice();
                }

                if ($priceObj) {
                    $priceObj->setRule(null);

                    $prices[$number][$key] = $priceObj;
                }
            }
        }

        return $prices;
    }

    /**
     * @param string[] $customerGroups
     * @param int[]    $currencies
     */
    private function getContexts(int $shopId, array $customerGroups, array $currencies): array
    {
        $contexts = [];
        foreach ($customerGroups as $customerGroup) {
            foreach ($currencies as $currency) {
                $contexts[] = $this->contextService->createShopContext($shopId, $currency, $customerGroup);
            }
        }

        return $contexts;
    }

    private function isValid(Shop $shop, $product): bool
    {
        $valid = \in_array($shop->getCategory()->getId(), $product->getCategoryIds());
        if (!$valid) {
            return false;
        }

        return true;
    }

    private function getPriceContexts(Shop $shop): array
    {
        $currencies = $this->identifierSelector->getShopCurrencyIds($shop->getId());
        if (!$shop->isMain()) {
            $currencies = $this->identifierSelector->getShopCurrencyIds($shop->getParentId());
        }

        $defaultCurrencyId = $shop->getCurrency()->getId();

        if (!\in_array($defaultCurrencyId, $currencies, true)) {
            $currencies[] = $defaultCurrencyId;
        }

        $customerGroups = $this->identifierSelector->getCustomerGroupKeys();

        return $this->getContexts($shop->getId(), $customerGroups, $currencies);
    }

    /**
     * @param int[]   $expandGroupIds
     * @param Group[] $configurations
     * @param Group[] $fullConfiguration
     */
    private function buildFilterConfiguration(array $expandGroupIds, array $configurations, array $fullConfiguration): array
    {
        $merged = [];
        foreach ($configurations as $config) {
            if (\in_array($config->getId(), $expandGroupIds, true)) {
                $merged[] = $config;
                continue;
            }
            $merged[] = $this->getFullConfigurationGroup($config->getId(), $fullConfiguration);
        }

        return $merged;
    }

    /**
     * @param Group[] $groups
     */
    private function getFullConfigurationGroup(int $id, array $groups): ?Group
    {
        foreach ($groups as $group) {
            if ($group->getId() === $id) {
                return $group;
            }
        }

        return null;
    }

    private function parseAttributes(array $attributes): array
    {
        if (!isset($attributes['core'])) {
            return $attributes;
        }

        if ($this->attributeConfigList === null) {
            $this->attributeConfigList = $this->crudService->getList('s_articles_attributes');
        }

        foreach ($this->attributeConfigList as $attributeConfig) {
            $columnName = $attributeConfig->getColumnName();
            if ($attributes['core']->exists($columnName)) {
                $value = $attributes['core']->get($columnName);

                if ($attributeConfig->getColumnType() === 'boolean') {
                    $value = $value === '1';
                }

                $attributes['core']->set($columnName, $value);
            }
        }

        return $attributes;
    }

    private function neededToIndex(array $groups, VariantFacet $variantFacet): bool
    {
        foreach ($groups as $group) {
            if (\in_array($group, $variantFacet->getGroupIds(), true)) {
                return true;
            }
        }

        return false;
    }
}
