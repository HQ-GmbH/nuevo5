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

namespace Shopware\Components\Model;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\Query\Expr\Comparison;
use Doctrine\ORM\Query\Expr\From;
use Doctrine\ORM\Query\Expr\OrderBy;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder as BaseQueryBuilder;
use Nuevo5\Components\ResultLimit;

/**
 * The Shopware QueryBuilder is an extension of the standard Doctrine QueryBuilder.
 */
class QueryBuilder extends BaseQueryBuilder
{
    /**
     * @var string|null
     */
    protected $alias;

    /**
     * @var QueryOperatorValidator
     */
    protected $operatorValidator;

    public function __construct(EntityManagerInterface $em, QueryOperatorValidator $operatorValidator)
    {
        $this->operatorValidator = $operatorValidator;

        parent::__construct($em);
    }

    /**
     * @param string $alias
     *
     * @return QueryBuilder
     */
    public function setAlias($alias)
    {
        $this->alias = $alias;

        return $this;
    }

    /**
     * Doctrine ORM 3 accepts only int|null; numeric strings (e.g. request parameters) are converted and reported as
     * deprecation (bridge of nuevo5, see {@see ResultLimit::normalize()}).
     *
     * @param int|string|float|null $firstResult
     *
     * @return $this
     */
    public function setFirstResult(mixed $firstResult): static
    {
        return parent::setFirstResult(ResultLimit::normalize($firstResult, 'orm-querybuilder-result-limit', 'QueryBuilder::setFirstResult', true));
    }

    /**
     * Doctrine ORM 3 accepts only int|null; numeric strings (e.g. request parameters) are converted and reported as
     * deprecation (bridge of nuevo5, see {@see ResultLimit::normalize()}).
     *
     * @param int|string|float|null $maxResults
     *
     * @return $this
     */
    public function setMaxResults(mixed $maxResults): static
    {
        return parent::setMaxResults(ResultLimit::normalize($maxResults, 'orm-querybuilder-result-limit', 'QueryBuilder::setMaxResults', true));
    }

    /**
     * Sets a collection of query parameters for the query being constructed.
     *
     * <code>
     *     $qb = $em->createQueryBuilder()
     *         ->select('u')
     *         ->from('User', 'u')
     *         ->where('u.id = :user_id1 OR u.id = :user_id2')
     *         ->setParameters(new ArrayCollection(array(
     *             new Parameter('user_id1', 1),
     *             new Parameter('user_id2', 2)
     * )));
     * </code>
     *
     * Notice: This method overrides ALL parameters in Doctrine 2.3 and up.
     * We keep the old Doctrine < 2.3 behavior here for Shopware BC reasons,
     * however this will change in the future. Use {@link setParameter()}
     * instead or call {@link setParameters()} only once, or with all the
     * parameters.
     *
     * @deprecated This method is deprecated since 5.4 and will be removed with Shopware 5.8
     *
     * @param ArrayCollection|array $parameters the query parameters to set
     *
     * @return static this QueryBuilder instance
     */
    public function setParameters($parameters): static
    {
        trigger_error(sprintf('%s::%s() is deprecated. Please use setParameter().', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $existingParameters = $this->getParameters();

        if (\count($existingParameters) && \is_array($parameters)) {
            return $this->addParameters($parameters);
        }

        if (\is_array($parameters)) {
            // Doctrine ORM 3 only accepts an ArrayCollection of Parameter objects
            $collection = new ArrayCollection();
            foreach ($parameters as $key => $value) {
                $collection->add($value instanceof Parameter ? $value : new Parameter($key, $value));
            }
            $parameters = $collection;
        }

        return parent::setParameters($parameters);
    }

    /**
     * Temporary helper method to use instead of {@link setParameters()},
     * when you really want old Doctrine parameter behavior.
     *
     * Warning: This method will be removed in Shopware 5+ and you
     * should only use it to quickly move backwards to the old
     * {@link setParameters()} behavior.
     *
     * @deprecated This method is deprecated since 5.4. and will be removed with Shopware 5.8
     *
     * @return QueryBuilder this QueryBuilder instance
     */
    public function addParameters(array $parameters)
    {
        trigger_error(sprintf('%s::%s() is deprecated. Please use addParameter().', __CLASS__, __METHOD__), E_USER_DEPRECATED);

        $existingParameters = $this->getParameters();
        $newParameters = new ArrayCollection();

        foreach ($existingParameters as $existingParameter) {
            if (!isset($parameters[$existingParameter->getName()])) {
                $newParameters->add($existingParameter);
            }
        }

        foreach ($parameters as $key => $value) {
            $parameter = new Parameter($key, $value);
            $newParameters->add($parameter);
        }

        $this->setParameters($newParameters);

        return $this;
    }

    /**
     * Adds filters to the query results.
     *
     * <code>
     *      $this->addFilter(array(
     *          'name' => 'A%'
     *      ));
     * </code>
     *
     * <code>
     *      $this->addFilter(array(array(
     *          'property' => 'name'
     *          'value' => 'A%'
     *      )));
     * </code>
     *
     * <code>
     *      $this->addFilter(array(array(
     *          'property'   => 'number'
     *          'expression' => '>',
     *          'value'      => '500'
     *      )));
     * </code>
     *
     * @param array<string, mixed>|array<array{property: string, value: mixed, expression?: string, operator?: string|null}> $filter
     *
     * @return QueryBuilder
     */
    public function addFilter(array $filter)
    {
        foreach ($filter as $exprKey => $where) {
            if (\is_object($where)) {
                $this->andWhere($where);
                continue;
            }

            $operator = null;
            $expression = null;

            if (\is_array($where) && isset($where['property'])) {
                $exprKey = $where['property'];

                if (!empty($where['expression'])) {
                    $expression = $where['expression'];
                }

                if (!empty($where['operator'])) {
                    $operator = $where['operator'];
                }

                $where = $where['value'] ?? null;
            }

            if (!preg_match('#^[a-z][a-z0-9_.]+$#i', $exprKey)) {
                continue;
            }

            // The return value of uniqid, even w/o parameters, may contain dots in some environments
            // so we make sure to strip those as well
            $parameterKey = str_replace(['.'], ['_'], $exprKey . uniqid());
            if (isset($this->alias) && strpos($exprKey, '.') === false) {
                $exprKey = $this->alias . '.' . $exprKey;
            } elseif (strpos($exprKey, '.') === false && !\in_array($exprKey, $this->getAllAliases(), true)) {
                // DQL needs an alias for every field: without one it belongs to the first entity of the query
                $rootAlias = $this->getRootAliases()[0] ?? null;
                $exprKey = $rootAlias !== null ? $rootAlias . '.' . $exprKey : $exprKey;
            }

            if ($expression == null) {
                switch (true) {
                    case \is_string($where):
                        $expression = 'LIKE';
                        break;

                    case \is_array($where):
                        $expression = 'IN';
                        break;

                    case $where === null:
                        $expression = 'IS NULL';
                        break;

                    default:
                        $expression = '=';
                        break;
                }
            }

            if ($where === null) {
                $expression = 'IS NULL';
            }

            $exprParameterKey = ':' . $parameterKey;
            if (\is_array($where)) {
                $exprParameterKey = '(' . $exprParameterKey . ')';
            }

            $this->operatorValidator->isValid($expression);
            $expression = new Comparison($exprKey, $expression, $where !== null ? $exprParameterKey : null);

            if (isset($operator)) {
                $this->orWhere($expression);
            } else {
                $this->andWhere($expression);
            }

            if ($where !== null) {
                $this->setParameter($parameterKey, $where);
            }
        }

        return $this;
    }

    /**
     * Adds an ordering to the query results.
     *
     * <code>
     *      $this->addOrderBy(array(array(
     *          'property' => 'name'
     *          'direction' => 'DESC'
     *      )));
     * </code>
     *
     * @param string|OrderBy|array<array{property: string, direction?: string}> $orderBy the ordering expression
     * @param string                                                            $order   the ordering direction
     */
    public function addOrderBy($orderBy, $order = null): static
    {
        /** @var array<int, mixed|null> $select */
        $select = $this->getDQLPart('select');
        if (\is_array($orderBy)) {
            foreach ($orderBy as $orderByParts) {
                if (!isset($orderByParts['property']) || !preg_match('#^[a-zA-Z0-9_.]+$#', $orderByParts['property'])) {
                    continue;
                }

                if (isset($select[0], $this->alias)
                    && $select[0]->count() === 1
                    && strpos($orderByParts['property'], '.') === false) {
                    $orderByParts['property'] = $this->alias . '.' . $orderByParts['property'];
                } elseif (!isset($this->alias) && $this->isOnlyFieldOfRootEntity($orderByParts['property'])) {
                    // As in addFilter()
                    $orderByParts['property'] = $this->getRootAliases()[0] . '.' . $orderByParts['property'];
                }

                if (isset($orderByParts['direction']) && $orderByParts['direction'] === 'DESC') {
                    $orderByParts['direction'] = 'DESC';
                } else {
                    $orderByParts['direction'] = 'ASC';
                }

                parent::addOrderBy(
                    $orderByParts['property'],
                    $orderByParts['direction']
                );
            }
        } else {
            parent::addOrderBy($orderBy, $order);
        }

        return $this;
    }

    /**
     * Adds a unique field as last ordering, so that rows with equal values keep the same order on every page.
     *
     * Call it after all other orderings. It takes over the direction of the last column, so an index of that column still
     * delivers the complete order; after an expression or an alias like _score it is ascending. Nothing is added if the
     * result is already ordered by the field or by another unique one, whose index could not be used otherwise.
     */
    public function addTieBreaker(string $field): static
    {
        $orderings = [];
        /** @var OrderBy $orderBy */
        foreach ($this->getDQLPart('orderBy') as $orderBy) {
            foreach (explode(',', implode(',', $orderBy->getParts())) as $ordering) {
                $ordering = trim($ordering);
                $property = (string) strtok($ordering, ' ');
                if ($property === $field || $this->isUniqueFieldOfSameEntity($property, $field)) {
                    return $this;
                }
                $orderings[] = $ordering;
            }
        }
        $descending = $orderings !== [] && preg_match('/^\w+(\.\w+)+\s+DESC$/i', $orderings[\count($orderings) - 1]) === 1;

        return parent::addOrderBy($field, $descending ? 'DESC' : 'ASC');
    }

    /**
     * Overrides the original function to add the SQL_NO_CACHE parameter
     * for each doctrine orm query if the global shopware debug mode is activated.
     */
    public function getQuery(): Query
    {
        /** @var Query<ModelEntity> $query */
        $query = parent::getQuery();

        $em = $this->getEntityManager();

        // Only SELECT statements carry a select part; ORM 3 removes QueryBuilder::getType().
        if ($em->isDebugModeEnabled() && $this->getDQLPart('select') !== []) {
            $em->addCustomHints($query, null, false, true);
        }

        return $query;
    }

    public function getEntityManager(): ModelManager
    {
        return parent::getEntityManager();
    }

    /**
     * A name without an alias that DQL does not know: it only takes those the select part gives ("… AS [HIDDEN] name").
     */
    private function isOnlyFieldOfRootEntity(string $name): bool
    {
        $entity = $this->getRootEntities()[0] ?? null;
        if (str_contains($name, '.') || $entity === null || !$this->getEntityManager()->getClassMetadata($entity)->hasField($name)) {
            return false;
        }
        foreach ($this->getDQLPart('select') as $select) {
            // "partial alias.{name}" gives no name
            $expressions = (string) preg_replace('/\{[^}]*\}/', '', implode(', ', $select->getParts()));
            if (preg_match('/[\s)]' . preg_quote($name, '/') . '\s*(?:,|$)/', $expressions) === 1) {
                return false;
            }
        }

        return true;
    }

    private function isUniqueFieldOfSameEntity(string $property, string $field): bool
    {
        [$alias, $name] = explode('.', $property . '.');
        if ($alias !== strstr($field, '.', true)) {
            return false;
        }
        /** @var From $from */
        foreach ($this->getDQLPart('from') as $from) {
            if ($from->getAlias() === $alias) {
                $class = $this->getEntityManager()->getClassMetadata($from->getFrom());

                return $class->hasField($name) && $class->isUniqueField($name) && !$class->isNullable($name);
            }
        }

        return false;
    }
}
