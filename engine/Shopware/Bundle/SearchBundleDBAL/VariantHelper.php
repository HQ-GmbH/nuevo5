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

namespace Shopware\Bundle\SearchBundleDBAL;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use ReflectionException;
use RuntimeException;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\VariantFacet;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\FieldHelper;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\CustomListingHydrator;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\ReflectionHelper;
use Shopware_Components_Config;

class VariantHelper implements VariantHelperInterface
{
    public const VARIANTS_JOINED = 'all_variants';
    public const VARIANT_LISTING_PRICE_JOINED = 'variant_listing_price';

    /**
     * State of a query whose price is the same for all variants of an entry. Not set if a plugin replaces the methods.
     */
    public const LISTING_PRICE_OF_ENTRY = 'listing_price_of_entry';

    /**
     * @var Connection
     */
    protected $connection;

    /**
     * @var CustomListingHydrator
     */
    protected $customFacetGateway;

    /**
     * @var FieldHelper
     */
    protected $fieldHelper;

    /**
     * @var VariantFacet|bool|null
     */
    protected $variantFacet = false;

    /**
     * @var ReflectionHelper
     */
    protected $reflectionHelper;

    /**
     * @var Shopware_Components_Config
     */
    protected $config;

    /**
     * @var ListingPriceHelper
     */
    protected $listingPriceHelper;

    public function __construct(
        Connection $connection,
        CustomListingHydrator $customFacetGateway,
        FieldHelper $fieldHelper,
        Shopware_Components_Config $config,
        ListingPriceHelper $listingPriceHelper
    ) {
        $this->connection = $connection;
        $this->customFacetGateway = $customFacetGateway;
        $this->fieldHelper = $fieldHelper;
        $this->config = $config;
        $this->reflectionHelper = new ReflectionHelper();
        $this->listingPriceHelper = $listingPriceHelper;
    }

    /**
     * @throws ReflectionException
     *
     * @return VariantFacet|null
     */
    public function getVariantFacet()
    {
        if ($this->variantFacet !== false) {
            return $this->variantFacet;
        }

        $json = $this->connection->createQueryBuilder()
            ->addSelect('facet')
            ->from('s_search_custom_facet')
            ->where('unique_key = :key')
            ->andWhere('active = 1')
            ->setParameter('key', 'VariantFacet')
            ->executeQuery()
            ->fetchOne();

        if (empty($json)) {
            return $this->variantFacet = null;
        }

        /** @var array<class-string<VariantFacet>, array{label: string, depth: string}> $arr */
        $arr = json_decode($json, true);

        if (empty($arr)) {
            return $this->variantFacet = null;
        }

        $variantFacet = $this->reflectionHelper->createInstanceFromNamedArguments(key($arr), reset($arr));
        $this->variantFacet = $variantFacet;

        return $this->variantFacet;
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function joinPrices(QueryBuilder $query, ShopContextInterface $context, Criteria $criteria)
    {
        if ($this->config->get('hideNoInStock')) {
            $this->joinListingPrices($query, $context, $criteria);
        } else {
            $this->joinSalePrices($query, $context, $criteria);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function joinVariants(QueryBuilder $query)
    {
        if ($query->hasState(self::VARIANTS_JOINED)) {
            return;
        }

        $query->innerJoin(
            'product',
            's_articles_details',
            'allVariants',
            'allVariants.articleID = product.id AND allVariants.active = 1'
        );

        $query->addState(self::VARIANTS_JOINED);
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    public function joinVariantCondition(QueryBuilder $query, VariantCondition $condition)
    {
        $tableKey = $condition->getName();

        $suffix = md5(json_encode($condition, JSON_THROW_ON_ERROR));

        if ($query->hasState('option_' . $tableKey)) {
            return;
        }

        $query->addState('option_' . $tableKey);

        $where = [];

        foreach ($condition->getOptionIds() as $valueId) {
            $valueKey = $tableKey . '_' . $valueId . '_' . $suffix;
            $where[] = $tableKey . '.option_id = :' . $valueKey;
            $query->setParameter($valueKey, $valueId);
        }

        $where = implode(' OR ', $where);

        $query->innerJoin(
            'variant',
            's_article_configurator_option_relations',
            $tableKey,
            'variant.id = ' . $tableKey . '.article_id
             AND (' . $where . ')'
        );

        if (!$condition->expandVariants()) {
            return;
        }

        if (!$query->hasState('variant_group_by')) {
            $query->resetGroupBy();
        }

        $query->addState('variant_group_by');
        $query->addGroupBy($tableKey . '.option_id');
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    protected function joinListingPrices(QueryBuilder $query, ShopContextInterface $context, Criteria $criteria)
    {
        if ($query->hasState(self::VARIANT_LISTING_PRICE_JOINED)) {
            return;
        }

        $variantCondition = [
            'listing_price.product_id = variant.articleId',
        ];

        foreach ($this->getExpandedConditions($criteria) as $tableKey => $condition) {
            $this->joinVariantCondition($query, $condition);

            $variantCondition[] = 'listing_price.' . $tableKey . '_id = ' . $tableKey . '.option_id';
        }

        $priceTable = $this->createListingPriceTable($criteria, $context);

        $query->addSelect('listing_price.*');
        $query->leftJoin('variant', '(' . $priceTable->getSQL() . ')', 'listing_price', implode(' AND ', $variantCondition));

        $query->andWhere('variant.laststock * variant.instock >= variant.laststock * variant.minpurchase');

        $query->andWhere('variant.active = 1');

        $query->setParameter('fallbackCustomerGroup', $context->getFallbackCustomerGroup()->getKey());
        $query->setParameter('priceGroupCustomerGroup', $context->getCurrentCustomerGroup()->getId());

        if ($this->hasDifferentCustomerGroups($context)) {
            $query->setParameter('currentCustomerGroup', $context->getCurrentCustomerGroup()->getKey());
        }

        $query->addState(self::VARIANT_LISTING_PRICE_JOINED);
        $query->addState(self::LISTING_PRICE_OF_ENTRY);
    }

    /**
     * @throws RuntimeException
     * @throws InvalidArgumentException
     */
    protected function joinSalePrices(QueryBuilder $query, ShopContextInterface $context, Criteria $criteria)
    {
        if ($query->hasState(self::VARIANT_LISTING_PRICE_JOINED)) {
            return;
        }

        // Every entry of the list once, whatever the number of its variants: the prices are per entry. All columns of
        // the joins below have to come from one table, otherwise the database looks up the prices only by product.
        // The grouping of the sub query stops the database from resolving it and comparing every variant with every entry.
        $entryQuery = new QueryBuilder($this->connection);
        $entryQuery->select('variant.articleID AS product_id');
        $entryQuery->from('s_articles_details', 'variant');

        $variantCondition = [
            'listing_price.product_id = variant.articleId',
        ];

        $entryCondition = [
            '%s.product_id = entry.product_id',
        ];

        $subQuery = new QueryBuilder($this->connection);

        $expandedConditions = $this->getExpandedConditions($criteria);
        foreach ($expandedConditions as $tableKey => $condition) {
            $this->joinVariantCondition($query, $condition);
            $this->joinVariantCondition($entryQuery, $condition);

            $entryQuery->addSelect($tableKey . '.option_id AS ' . $tableKey . '_id');
            $variantCondition[] = 'listing_price.' . $tableKey . '_id = ' . $tableKey . '.option_id';
            $entryCondition[] = '%s.' . $tableKey . '_id = entry.' . $tableKey . '_id';
            $subQuery->addSelect('IFNULL(listing_price.' . $tableKey . '_id, onsale_listing_price.' . $tableKey . '_id) AS ' . $tableKey . '_id');
        }
        $entryQuery->addGroupBy('variant.articleID');

        $priceTable = $this->createListingPriceTable($criteria, $context);
        $onSalePriceTable = $this->createOnSaleListingPriceTable($criteria, $context);

        $subQuery->addSelect($this->getOnSalePriceColums());
        $subQuery->addSelect(
            'IFNULL(listing_price.cheapest_price, onsale_listing_price.cheapest_price) AS cheapest_price',
            'IFNULL(listing_price.variant_id, onsale_listing_price.variant_id) AS variant_id',
            'IFNULL(listing_price.different_price_count, onsale_listing_price.different_price_count) AS different_price_count',
            'IFNULL(listing_price.product_id, onsale_listing_price.product_id) AS product_id',
        );

        $subQuery->from('(' . $entryQuery->getSQL() . ')', 'entry');
        foreach (['listing_price' => $priceTable, 'onsale_listing_price' => $onSalePriceTable] as $alias => $table) {
            $subQuery->leftJoin('entry', '(' . $table->getSQL() . ')', $alias, str_replace('%s', $alias, implode(' AND ', $entryCondition)));
        }
        $subQuery->groupBy('entry.product_id');
        foreach ($expandedConditions as $tableKey => $condition) {
            $subQuery->addGroupBy('entry.' . $tableKey . '_id');
        }

        $query->addSelect('listing_price.*');
        $query->leftJoin('variant', '(' . $subQuery->getSQL() . ')', 'listing_price', implode(' AND ', $variantCondition));

        $query->andWhere('variant.active = 1');

        $query->setParameter('fallbackCustomerGroup', $context->getFallbackCustomerGroup()->getKey());
        $query->setParameter('priceGroupCustomerGroup', $context->getCurrentCustomerGroup()->getId());

        if ($this->hasDifferentCustomerGroups($context)) {
            $query->setParameter('currentCustomerGroup', $context->getCurrentCustomerGroup()->getKey());
        }

        $query->addState(self::VARIANT_LISTING_PRICE_JOINED);
        $query->addState(self::LISTING_PRICE_OF_ENTRY);
    }

    /**
     * Returns the price columns for the onsale option.
     *
     * @return string
     */
    protected function getOnSalePriceColums()
    {
        $template = 'IFNULL(listing_price.%s, onsale_listing_price.%s) %s';

        return implode(
            ',',
            array_map(
                function ($column) use ($template) {
                    return sprintf($template, $column, $column, $column);
                },
                $this->listingPriceHelper->getPriceColumns()
            )
        );
    }

    /**
     * @return \Doctrine\DBAL\Query\QueryBuilder
     */
    protected function createListingPriceTable(Criteria $criteria, ShopContextInterface $context)
    {
        $selection = $this->listingPriceHelper->getSelection($context);

        $query = $this->connection->createQueryBuilder();

        // Of the variant the shop shows the price of, see VariantCheapestPriceGateway
        $price = 'prices.price' . ($this->config->get('calculateCheapestPriceWithMinPurchase') ? ' * availableVariant.minpurchase' : '');
        $query->select(
            $this->getPriceTableColumns($price . ', prices.articledetailsID, prices.id'),
            'MIN(' . $selection . ') AS cheapest_price',
            'COUNT(DISTINCT price) as different_price_count',
        );

        $priceTable = $this->listingPriceHelper->getPriceTable($context);
        $priceTable->innerJoin('defaultPrice', 's_articles_details', 'details', 'details.id = defaultPrice.articledetailsID');
        $priceTable->andWhere('(details.laststock * details.instock) >= (details.laststock * details.minpurchase)');
        $priceTable->andWhere('details.active = 1');

        $query->from('s_articles', 'product');
        $query->innerJoin('product', '(' . $priceTable->getSQL() . ')', 'prices', 'product.id = prices.articleID');
        $query->innerJoin('prices', 's_articles_details', 'variant', 'variant.id = prices.articledetailsID AND variant.active = 1');
        $query->innerJoin('product', 's_core_tax', 'tax', 'tax.id = product.taxID');

        $this->joinAvailableVariant($query);
        $query->andWhere('prices.articledetailsID = availableVariant.id');

        $this->listingPriceHelper->joinPriceGroup($query);

        $this->joinExpandedOptions($query, $criteria);

        if ($this->config->get('useLastGraduationForCheapestPrice')) {
            $query->andWhere("prices.to = 'beliebig'");
        } else {
            $query->andWhere('prices.from = 1');
        }

        $query->setParameter('fallbackCustomerGroup', $context->getFallbackCustomerGroup()->getKey());
        $query->setParameter('priceGroupCustomerGroup', $context->getCurrentCustomerGroup()->getId());

        if ($this->hasDifferentCustomerGroups($context)) {
            $query->setParameter('currentCustomerGroup', $context->getCurrentCustomerGroup()->getKey());
        }

        $query->addGroupBy('prices.articleID');

        return $query;
    }

    /**
     * @return \Doctrine\DBAL\Query\QueryBuilder
     */
    protected function createOnSaleListingPriceTable(Criteria $criteria, ShopContextInterface $context)
    {
        $selection = $this->listingPriceHelper->getSelection($context);

        $query = $this->connection->createQueryBuilder();

        // Without an available variant the shop shows the price of the first one
        $query->select(
            $this->getPriceTableColumns('prices.articledetailsID, prices.id'),
            'MAX(' . $selection . ') AS cheapest_price',
            'COUNT(DISTINCT price) as different_price_count',
        );

        $priceTable = $this->listingPriceHelper->getPriceTable($context);

        if ($this->hasDifferentCustomerGroups($context)) {
            $priceTable->andWhere('IFNULL(customerPrice.`from`, defaultPrice.`from`)  = 1');
        } else {
            $priceTable->andWhere('defaultPrice.from = 1');
        }

        $query->from('s_articles', 'product');
        $query->innerJoin('product', '(' . $priceTable->getSQL() . ')', 'prices', 'product.id = prices.articleID');
        $query->innerJoin('prices', 's_articles_details', 'variant', 'variant.id = prices.articledetailsID AND variant.active = 1');
        $query->innerJoin('product', 's_core_tax', 'tax', 'tax.id = product.taxID');

        $this->joinAvailableVariant($query);
        $query->andWhere('prices.articledetailsID = availableVariant.id');

        $this->listingPriceHelper->joinSinglePiecePriceGroup($query);

        $this->joinExpandedOptions($query, $criteria);

        $query->setParameter('fallbackCustomerGroup', $context->getFallbackCustomerGroup()->getKey());
        $query->setParameter('priceGroupCustomerGroup', $context->getCurrentCustomerGroup()->getId());

        if ($this->hasDifferentCustomerGroups($context)) {
            $query->setParameter('currentCustomerGroup', $context->getCurrentCustomerGroup()->getKey());
        }

        $query->addGroupBy('prices.articleID');

        return $query;
    }

    /**
     * @return bool
     */
    protected function hasDifferentCustomerGroups(ShopContextInterface $context)
    {
        return $context->getCurrentCustomerGroup()->getId() !== $context->getFallbackCustomerGroup()->getId();
    }

    protected function joinAvailableVariant(\Doctrine\DBAL\Query\QueryBuilder $query)
    {
        $stockCondition = '';
        if ($this->config->get('hideNoInstock')) {
            $stockCondition = 'AND (availableVariant.laststock * availableVariant.instock) >= (availableVariant.laststock * availableVariant.minpurchase)';
        }

        $query->innerJoin(
            'product',
            's_articles_details',
            'availableVariant',
            'availableVariant.articleID = product.id
             AND availableVariant.active = 1 ' . $stockCondition
        );
    }

    /**
     * Every condition once: the same one can be a base condition and a condition of the customer.
     *
     * @return array<string, VariantCondition> by name
     */
    private function getExpandedConditions(Criteria $criteria): array
    {
        $conditions = [];
        foreach ($criteria->getConditionsByClass(VariantCondition::class) as $condition) {
            if ($condition->expandVariants()) {
                $conditions[$condition->getName()] ??= $condition;
            }
        }

        return $conditions;
    }

    /**
     * Groups the prices by the entries of the list. Only the filtered options: the list needs no others, and the
     * database compares every entry with every variant of the product.
     */
    private function joinExpandedOptions(\Doctrine\DBAL\Query\QueryBuilder $query, Criteria $criteria): void
    {
        foreach ($this->getExpandedConditions($criteria) as $tableKey => $condition) {
            $query->innerJoin(
                'prices',
                's_article_configurator_option_relations',
                $tableKey,
                $tableKey . '.article_id = prices.articledetailsID
                 AND ' . $tableKey . '.option_id IN (' . implode(', ', array_map(\intval(...), $condition->getOptionIds())) . ')'
            );
            $query->addSelect($tableKey . '.option_id AS ' . $tableKey . '_id');
            $query->addGroupBy($tableKey . '.option_id');
        }
    }

    /**
     * Columns of ListingPriceHelper::getPriceTable() for a grouped query. The pseudo price is the one of the first row
     * in the given order; it has to belong to the price of the group. The price without tax and discounts is the lowest
     * one. The other columns are those of any row, the shop does not use them.
     */
    private function getPriceTableColumns(string $order): string
    {
        $columns = [];
        foreach ([...$this->listingPriceHelper->getPriceColumns(), '`product_id`', '`variant_id`'] as $column) {
            $columns[] = match ($column) {
                '`price`' => 'MIN(prices.price) AS `price`',
                '`pseudoprice`' => 'SUBSTRING_INDEX(GROUP_CONCAT(IFNULL(prices.pseudoprice, 0) ORDER BY ' . $order . " SEPARATOR ','), ',', 1) + 0 AS pseudoprice",
                default => 'prices.' . $column,
            };
        }

        return implode(', ', $columns);
    }
}
