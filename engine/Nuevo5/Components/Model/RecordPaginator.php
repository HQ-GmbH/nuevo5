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

namespace Nuevo5\Components\Model;

use ArrayIterator;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\OneToManyAssociationMapping;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Doctrine\ORM\Query\Expr\From;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Query\Expr\OrderBy;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Shopware\Components\Model\QueryBuilder;
use Traversable;

/**
 * Paginator for ordered lists over large tables.
 *
 * The paginator of Doctrine selects the ids of a page with DISTINCT over all joined tables. As soon as the list has an
 * order, the database has to read and sort the complete list for every page. If filters and orderings only use the table
 * of the listed records, this class reads the ids from this table alone, so the database can follow an index and stop at
 * the end of the page. Inner joins, which leave out records, are checked for each record. All other lists and the total
 * count work as before.
 *
 * @template T
 *
 * @extends Paginator<T>
 */
class RecordPaginator extends Paginator
{
    private const CHECK_ALIAS = 'paginator_record';

    /**
     * @param AbstractQuery::HYDRATE_* $hydrationMode
     */
    public function __construct(private readonly QueryBuilder $builder, private readonly string|int $hydrationMode)
    {
        parent::__construct($builder->getQuery()->setHydrationMode($hydrationMode));
        $this->setUseOutputWalkers(false);
    }

    public function getIterator(): Traversable
    {
        $idBuilder = $this->createIdBuilder();
        if ($idBuilder === null) {
            return parent::getIterator();
        }

        $ids = $idBuilder->getQuery()->getSingleColumnResult();
        if ($ids === []) {
            return new ArrayIterator([]);
        }

        /** @var string $id */
        $id = $idBuilder->getDQLPart('select')[0]->getParts()[0];
        $page = clone $this->builder;
        $page->andWhere($id . ' IN (:paginatorIds)')
            ->setParameter('paginatorIds', $ids)
            ->setFirstResult(0)
            ->setMaxResults(null);

        return new ArrayIterator($page->getQuery()->getResult($this->hydrationMode));
    }

    /**
     * @return QueryBuilder|null null if the list needs the joined tables for its filters or its order
     */
    private function createIdBuilder(): ?QueryBuilder
    {
        $builder = $this->builder;
        /** @var list<From> $from */
        $from = $builder->getDQLPart('from');
        if ($builder->getMaxResults() === null || \count($from) !== 1 || $builder->getDQLPart('groupBy') !== [] || $builder->getDQLPart('having') !== null) {
            return null;
        }
        $root = $from[0]->getAlias();
        $class = $builder->getEntityManager()->getClassMetadata($from[0]->getFrom());
        if ($class->isIdentifierComposite || $class->hasAssociation($class->identifier[0])) {
            return null;
        }
        $id = $root . '.' . $class->identifier[0];

        /** @var list<OrderBy> $orderBy */
        $orderBy = $builder->getDQLPart('orderBy');
        foreach ($orderBy as $ordering) {
            foreach (explode(',', implode(',', $ordering->getParts())) as $part) {
                if (preg_match('/^\s*' . $root . '\.\w+(\s+(ASC|DESC))?\s*$/i', $part) !== 1) {
                    return null;
                }
            }
        }

        $where = (string) $builder->getDQLPart('where');
        /** @var list<Join> $joins */
        $joins = $builder->getDQLPart('join')[$root] ?? [];
        $needed = $this->findRestrictingJoins($joins);
        foreach ($joins as $join) {
            // A condition usually narrows the list down, then the joined table is the better start
            if ((isset($needed[$join->getAlias()]) && ($join->getCondition() !== null || !str_contains($join->getJoin(), '.')))
                || preg_match('/(?<![\w.:])' . preg_quote((string) $join->getAlias(), '/') . '(?!\w)/', $where) === 1) {
                return null;
            }
        }

        $idBuilder = $builder->getEntityManager()->createQueryBuilder()
            ->select($id)
            ->from($from[0]->getFrom(), $root)
            ->setFirstResult($builder->getFirstResult())
            ->setMaxResults($builder->getMaxResults());
        if ($where !== '') {
            $idBuilder->where($where);
        }
        foreach ($orderBy as $ordering) {
            $idBuilder->addOrderBy($ordering);
        }
        foreach ($builder->getParameters() as $parameter) {
            if (preg_match('/[:?]' . preg_quote($parameter->getName(), '/') . '(?!\w)/', $where) === 1) {
                $idBuilder->setParameter($parameter->getName(), $parameter->getValue(), $parameter->typeWasSpecified() ? $parameter->getType() : null);
            }
        }

        $this->addJoinChecks($idBuilder, $needed, $root, $class);

        return $idBuilder;
    }

    /**
     * Inner joins leave out records, together with the joins they are based on.
     *
     * @param list<Join> $joins
     *
     * @return array<string, Join> by alias
     */
    private function findRestrictingJoins(array $joins): array
    {
        $parents = [];
        $needed = [];
        foreach (array_reverse($joins) as $join) {
            $alias = (string) $join->getAlias();
            if ($join->getJoinType() === Join::INNER_JOIN || isset($parents[$alias])) {
                $needed[$alias] = $join;
                $parents[(string) strstr($join->getJoin(), '.', true)] = true;
            }
        }

        return array_reverse($needed);
    }

    /**
     * Without CASE the database could read the condition as an inner join and start with the joined table again.
     *
     * @param array<string, Join>   $joins
     * @param ClassMetadata<object> $rootClass
     */
    private function addJoinChecks(QueryBuilder $idBuilder, array $joins, string $root, ClassMetadata $rootClass): void
    {
        $manager = $idBuilder->getEntityManager();
        $classes = [$root => $rootClass];
        $joined = [$root => true];
        $chainOf = [];
        $selects = [];
        $conditions = [];
        foreach ($joins as $alias => $join) {
            [$parent, $field] = explode('.', $join->getJoin());
            $association = $classes[$parent]->getAssociationMapping($field);
            $class = $manager->getClassMetadata($association->targetEntity);
            $classes[$alias] = $class;
            $id = $class->getSingleIdentifierFieldName();

            if (!isset($joined[$parent])) {
                $chain = $chainOf[$parent];
                $selects[$chain] .= sprintf(' %s JOIN %s %s', $join->getJoinType(), $join->getJoin(), $alias);
                $chainOf[$alias] = $chain;
            } elseif ($association instanceof ToOneOwningSideMapping && $this->refersToId($association, $class)) {
                // At most one row, the record is not repeated
                $joined[$alias] = true;
                $idBuilder->leftJoin($join->getJoin(), $alias)
                    ->andWhere(sprintf('CASE WHEN %s.%s IS NULL THEN 0 ELSE 1 END = 1', $alias, $id));
            } else {
                $chainOf[$alias] = $alias;
                $parentId = $classes[$parent]->getSingleIdentifierFieldName();
                $owner = $association instanceof OneToManyAssociationMapping ? $class->getAssociationMapping($association->mappedBy) : null;
                $target = null;
                if ($owner instanceof ToOneOwningSideMapping && $this->refersToId($owner, $classes[$parent])) {
                    $target = sprintf('%s.%s = %s.%s', $alias, $owner->fieldName, $parent, $parentId);
                } elseif ($association instanceof ToOneOwningSideMapping && \count($association->joinColumns) === 1) {
                    // E.g. the key of a customer group
                    $target = sprintf('%s.%s = IDENTITY(%s)', $alias, $class->getFieldForColumn($association->joinColumns[0]->referencedColumnName), $join->getJoin());
                }
                if ($target !== null) {
                    $selects[$alias] = sprintf('SELECT %1$s.%2$s FROM %3$s %1$s', $alias, $id, $class->name);
                    $conditions[$alias] = $target;
                } else {
                    $own = self::CHECK_ALIAS . '_' . $alias;
                    $selects[$alias] = sprintf('SELECT %1$s.%2$s FROM %3$s %1$s INNER JOIN %1$s.%4$s %5$s', $own, $parentId, $classes[$parent]->name, $field, $alias);
                    $conditions[$alias] = sprintf('%1$s.%2$s = %3$s.%2$s', $own, $parentId, $parent);
                }
            }
        }
        foreach ($selects as $alias => $select) {
            $idBuilder->andWhere(sprintf('CASE WHEN EXISTS (%s WHERE %s) THEN 1 ELSE 0 END = 1', $select, $conditions[$alias]));
        }
    }

    /**
     * @param ClassMetadata<object> $target
     */
    private function refersToId(ToOneOwningSideMapping $association, ClassMetadata $target): bool
    {
        return \count($association->joinColumns) === 1
            && $association->joinColumns[0]->referencedColumnName === $target->getSingleIdentifierColumnName();
    }
}
