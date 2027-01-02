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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Exception;
use IteratorAggregate;
use Nuevo5\Components\ClassOrigin;
use RuntimeException;
use Shopware\Bundle\SearchBundle\Condition\CombinedCondition;
use Shopware\Bundle\SearchBundle\Condition\HasPseudoPriceCondition;
use Shopware\Bundle\SearchBundle\Condition\HeightCondition;
use Shopware\Bundle\SearchBundle\Condition\ImmediateDeliveryCondition;
use Shopware\Bundle\SearchBundle\Condition\IsAvailableCondition;
use Shopware\Bundle\SearchBundle\Condition\LengthCondition;
use Shopware\Bundle\SearchBundle\Condition\VariantCondition;
use Shopware\Bundle\SearchBundle\Condition\WeightCondition;
use Shopware\Bundle\SearchBundle\Condition\WidthCondition;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class QueryBuilderFactory implements QueryBuilderFactoryInterface
{
    /**
     * Parts of ORDER BY and HAVING that do not depend on a single variant: texts, parameters, aggregate functions,
     * columns of the product, names of other functions and keywords.
     */
    private const SAME_FOR_ENTRY = [
        '/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|:\w+/s',
        '/\b(?:AVG|COUNT|GROUP_CONCAT|MAX|MIN|SUM)\s*(\((?:[^()]++|(?1))*\))/i',
        '/\bproduct`?\.`?\w+/i',
        '/\b\w+(?=\()/',
        '/\b(?:AND|ASC|BETWEEN|BY|CASE|DESC|ELSE|END|FALSE|HAVING|IN|IS|LIKE|NOT|NULL|OR|ORDER|THEN|TRUE|WHEN)\b/i',
    ];

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var Enlight_Event_EventManager
     */
    private $eventManager;

    /**
     * @var SortingHandlerInterface[]
     */
    private $sortingHandlers;

    /**
     * @var ConditionHandlerInterface[]
     */
    private $conditionHandlers;

    public function __construct(
        Connection $connection,
        Enlight_Event_EventManager $eventManager,
        IteratorAggregate $conditionHandlers,
        IteratorAggregate $sortingHandlers,
        ContainerInterface $container
    ) {
        $this->connection = $connection;
        $this->conditionHandlers = iterator_to_array($conditionHandlers, false);
        $this->sortingHandlers = iterator_to_array($sortingHandlers, false);
        $this->eventManager = $eventManager;

        $this->conditionHandlers = $this->registerConditionHandlers();
        $this->sortingHandlers = $this->registerSortingHandlers();

        $container->set('shopware_searchdbal.condition_handlers', new ArrayCollection($this->conditionHandlers));
        $container->set('shopware_searchdbal.sorting_handlers', new ArrayCollection($this->sortingHandlers));
    }

    /**
     * {@inheritdoc}
     */
    public function createQueryWithSorting(Criteria $criteria, ShopContextInterface $context)
    {
        $query = $this->createQuery($criteria, $context);

        $this->addSorting($criteria, $query, $context);

        return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function createProductQuery(Criteria $criteria, ShopContextInterface $context)
    {
        $query = $criteria->hasConditionOfClass(VariantCondition::class)
            ? $this->createFirstVariantQuery($criteria, $context)
            : $this->createQueryWithSorting($criteria, $context);

        $select = $query->getSelectExpressions();
        $variantId = $query->hasState(QueryBuilder::SHOWS_FIRST_OF_GROUP) ? 'MIN(variant.id)' : 'variant.id';

        $query->select(
            ($criteria->fetchCount() ? 'SQL_CALC_FOUND_ROWS ' : '') . 'product.id as __product_id',
            $variantId . ' as __variant_id',
            $query->ofShownVariant('variant.ordernumber') . ' as __variant_ordernumber',
        );

        foreach ($select as $selection) {
            $query->addSelect($selection);
        }

        $query->addGroupBy('product.id');

        if ($criteria->getOffset() !== null) {
            $query->setFirstResult((int) $criteria->getOffset());
        }
        if ($criteria->getLimit() !== null) {
            $query->setMaxResults((int) $criteria->getLimit());
        }

        return $query;
    }

    /**
     * {@inheritdoc}
     *
     * @throws Exception
     */
    public function createQuery(Criteria $criteria, ShopContextInterface $context)
    {
        $query = $this->createQueryBuilder();

        $this->prepareHandlers($criteria);

        $query->from('s_articles', 'product');

        if ($criteria->hasConditionOfClass(VariantCondition::class)) {
            $query->innerJoin(
                'product',
                's_articles_details',
                'variant',
                'variant.articleID = product.id
                 AND variant.active = 1
                 AND product.active = 1'
            );
        } else {
            $query->innerJoin(
                'product',
                's_articles_details',
                'variant',
                'variant.id = product.main_detail_id
                 AND variant.active = 1
                 AND product.active = 1'
            );
        }
        $query->innerJoin(
            'variant',
            's_articles_attributes',
            'productAttribute',
            'productAttribute.articledetailsID = variant.id'
        );

        $this->addConditions($criteria, $query, $context);

        return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function createQueryBuilder()
    {
        return new QueryBuilder($this->connection);
    }

    /**
     * A list that shows the first variant of every entry, the one with the lowest id that meets all conditions. Several
     * variants of an entry can meet them, and the database does not define which one of a group it returns: that depends
     * on the order in which it reads the tables and is not the same in MySQL and MariaDB. The search server uses the same
     * rule (VariantSelector).
     *
     * The handlers of the shop take care of that in one query. Sortings, selections and group conditions of plugins do not
     * know about it, for them the first variants are determined before, with the same conditions. With 125,000 variants
     * in MariaDB this takes 10 to 30 percent longer, and twice as long with a filter by price or by any variant.
     */
    private function createFirstVariantQuery(Criteria $criteria, ShopContextInterface $context): QueryBuilder
    {
        if ($this->hasOnlySortingsOfShop($criteria)) {
            $query = $this->createFilteredVariantsQuery($criteria, $context);
            // Of a plugin, the conditions of the shop do not use them
            $isSameForEntry = $this->isSameForEntry($this->getHaving($query) . $this->getOrderBy($query));
            $query->addState(QueryBuilder::SHOWS_FIRST_OF_GROUP);
            $this->addSorting($criteria, $query, $context);
            if ($isSameForEntry && $this->hasOnlySelectionsOfEntry($query)) {
                return $query;
            }
        }

        $first = $this->createFilteredVariantsQuery($criteria, $context);
        $this->addSorting($criteria, $first, $context);
        // MAX(), although it is the grouped column: otherwise MariaDB can calculate the sub query again for every row
        $first->select('MAX(product.id) AS product_id', 'MIN(variant.id) AS id');
        $first->addGroupBy('product.id');
        $first->resetOrderBy();

        $query = $this->createFilteredVariantsQuery($criteria, $context);
        $this->addSorting($criteria, $query, $context);
        // A condition on all variants of an entry, e.g. on their number, does not fit the query with only one of them
        ($this->isSameForEntry($this->getHaving($query)) ? $query : $first)->resetHaving();
        // With the product the database only reads the first variants and not all of them a second time
        $query->innerJoin('variant', '(' . $first->getSQL() . ')', 'firstVariant', 'firstVariant.product_id = product.id AND firstVariant.id = variant.id');
        // A handler of a plugin can name its parameters anew at every call
        $this->addParametersOf($first, $query);

        return $query;
    }

    /**
     * Like createQuery(). Conditions that any variant of the product can meet become a sub query: as joins they would
     * repeat every matching variant as often as the product has variants.
     */
    private function createFilteredVariantsQuery(Criteria $criteria, ShopContextInterface $context): QueryBuilder
    {
        $conditions = $this->getConditionsOnAnyVariant($criteria);
        if ($conditions === []) {
            return $this->createQuery($criteria, $context);
        }

        $this->prepareHandlers($criteria);
        $filtered = clone $criteria;
        foreach ($conditions as $condition) {
            $filtered->removeBaseCondition($condition->getName());
            $filtered->removeCondition($condition->getName());
        }

        // One query for all of them: the same variant has to meet them
        $products = $this->createQueryBuilder()->select('product.id')->from('s_articles', 'product');
        foreach ($conditions as $condition) {
            $this->getConditionHandler($condition)->generateCondition($condition, $products, $context);
        }
        // Other selections and tables come from a plugin that has replaced a service of the handlers
        if ($products->getSelectExpressions() !== ['product.id'] || preg_match('/\b(variant|productAttribute)\./', $products->getSQL())) {
            return $this->createQuery($criteria, $context);
        }

        $query = $this->createQuery($filtered, $context);
        $this->prepareHandlers($criteria);
        $query->andWhere('product.id IN (' . $products->getSQL() . ')');
        $this->addParametersOf($products, $query);

        return $query;
    }

    private function addParametersOf(QueryBuilder $subQuery, QueryBuilder $query): void
    {
        foreach ($subQuery->getParameters() as $name => $value) {
            $query->setParameter($name, $value, $subQuery->getParameterType($name));
        }
    }

    /**
     * @return list<ConditionInterface>
     */
    private function getConditionsOnAnyVariant(Criteria $criteria): array
    {
        $classes = [HeightCondition::class, LengthCondition::class, WeightCondition::class, WidthCondition::class];
        $expanded = array_filter($criteria->getConditionsByClass(VariantCondition::class), static fn (VariantCondition $condition): bool => $condition->expandVariants());
        if ($expanded === []) {
            array_push($classes, HasPseudoPriceCondition::class, ImmediateDeliveryCondition::class, IsAvailableCondition::class);
        }

        $conditions = [];
        foreach ($criteria->getConditions() as $condition) {
            // Handlers of plugins and combined conditions can use the same joins
            if ($condition instanceof CombinedCondition || !$this->isHandlerOfShop($this->getConditionHandler($condition))) {
                return [];
            }
            if (\in_array($condition::class, $classes, true)) {
                $conditions[] = $condition;
            }
        }

        return $conditions;
    }

    private function isHandlerOfShop(ConditionHandlerInterface|SortingHandlerInterface $handler): bool
    {
        return ClassOrigin::isIn($handler, __NAMESPACE__);
    }

    private function hasOnlySortingsOfShop(Criteria $criteria): bool
    {
        foreach ($criteria->getSortings() as $sorting) {
            if (!$this->isHandlerOfShop($this->getSortingHandler($sorting))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether everything that the query selects is the same for all variants of an entry.
     */
    private function hasOnlySelectionsOfEntry(QueryBuilder $query): bool
    {
        $selections = ['searchTable.*'];
        if ($query->hasState(VariantHelper::LISTING_PRICE_OF_ENTRY)) {
            $selections[] = 'listing_price.*';
        }

        return array_diff($query->getSelectExpressions(), $selections) === [];
    }

    /**
     * Whether ORDER BY or HAVING is the same for all variants of an entry: aggregate functions and columns of the product
     * are. Everything else counts as a value of one variant.
     */
    private function isSameForEntry(string $expression): bool
    {
        $rest = preg_replace(self::SAME_FOR_ENTRY, '', $expression);

        return $rest !== null && preg_match('/[a-z_]/i', $rest) === 0;
    }

    /**
     * The query builder does not return its parts: what is missing without it.
     */
    private function getHaving(QueryBuilder $query): string
    {
        $query = (clone $query)->select('1')->resetOrderBy();

        return substr($query->getSQL(), \strlen((clone $query)->resetHaving()->getSQL()));
    }

    private function getOrderBy(QueryBuilder $query): string
    {
        $query = (clone $query)->select('1');

        return substr($query->getSQL(), \strlen((clone $query)->resetOrderBy()->getSQL()));
    }

    private function addConditions(Criteria $criteria, QueryBuilder $query, ShopContextInterface $context)
    {
        foreach ($criteria->getConditions() as $condition) {
            $handler = $this->getConditionHandler($condition);
            $handler->generateCondition($condition, $query, $context);
        }
    }

    private function addSorting(Criteria $criteria, QueryBuilder $query, ShopContextInterface $context)
    {
        foreach ($criteria->getSortings() as $sorting) {
            $handler = $this->getSortingHandler($sorting);
            $handler->generateSorting($sorting, $query, $context);
        }
        $query->addOrderBy($query->hasState(QueryBuilder::SHOWS_FIRST_OF_GROUP) ? 'MIN(variant.id)' : 'variant.id', 'ASC');
    }

    /**
     * @throws Exception
     *
     * @return SortingHandlerInterface
     */
    private function getSortingHandler(SortingInterface $sorting)
    {
        foreach ($this->sortingHandlers as $handler) {
            if ($handler->supportsSorting($sorting)) {
                return $handler;
            }
        }

        throw new Exception(sprintf('Sorting %s not supported', \get_class($sorting)));
    }

    /**
     * @throws Exception
     *
     * @return ConditionHandlerInterface
     */
    private function getConditionHandler(ConditionInterface $condition)
    {
        foreach ($this->conditionHandlers as $handler) {
            if ($handler->supportsCondition($condition)) {
                return $handler;
            }
        }

        throw new Exception(sprintf('Condition %s not supported', \get_class($condition)));
    }

    /**
     * @return SortingHandlerInterface[]
     */
    private function registerSortingHandlers()
    {
        $sortingHandlers = new ArrayCollection();
        $sortingHandlers = $this->eventManager->collect(
            'Shopware_SearchBundleDBAL_Collect_Sorting_Handlers',
            $sortingHandlers
        );

        $this->assertCollectionIsInstanceOf($sortingHandlers, __NAMESPACE__ . '\SortingHandlerInterface');

        return array_merge($sortingHandlers->toArray(), $this->sortingHandlers);
    }

    /**
     * @return ConditionHandlerInterface[]
     */
    private function registerConditionHandlers()
    {
        $conditionHandlers = new ArrayCollection();
        $conditionHandlers = $this->eventManager->collect(
            'Shopware_SearchBundleDBAL_Collect_Condition_Handlers',
            $conditionHandlers
        );

        $this->assertCollectionIsInstanceOf($conditionHandlers, __NAMESPACE__ . '\ConditionHandlerInterface');

        return array_merge($conditionHandlers->toArray(), $this->conditionHandlers);
    }

    /**
     * @param string $class
     *
     * @throws RuntimeException
     */
    private function assertCollectionIsInstanceOf(ArrayCollection $objects, $class)
    {
        foreach ($objects as $object) {
            if (!$object instanceof $class) {
                throw new RuntimeException(sprintf('Object of class "%s" must be instance of "%s".', \get_class($object), $class));
            }
        }
    }

    private function prepareHandlers(Criteria $criteria): void
    {
        $handlers = array_merge(
            $this->conditionHandlers,
            $this->sortingHandlers
        );

        foreach ($handlers as $handler) {
            if ($handler instanceof CriteriaAwareInterface) {
                $handler->setCriteria($criteria);
            }
        }
    }
}
