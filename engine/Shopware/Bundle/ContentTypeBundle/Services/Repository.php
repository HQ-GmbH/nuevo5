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

namespace Shopware\Bundle\ContentTypeBundle\Services;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\QueryBuilder;
use Exception;
use Nuevo5\Components\Dbal\RequestedSorting;
use Shopware\Bundle\ContentTypeBundle\Field\CheckboxField;
use Shopware\Bundle\ContentTypeBundle\Field\ResolveableFieldInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\SearchResult;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware_Components_Translation;

class Repository implements RepositoryInterface
{
    private const EXPRESSIONS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN', 'IS NULL', 'IS NOT NULL'];

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var Shopware_Components_Translation
     */
    private $translation;

    /**
     * @var ContextServiceInterface
     */
    private $contextService;

    /**
     * @var Type
     */
    private $type;

    /**
     * @var TypeFieldResolverInterface
     */
    private $fieldResolver;

    public function __construct(
        Connection $connection,
        Type $type,
        Shopware_Components_Translation $translation,
        ContextServiceInterface $contextService,
        TypeFieldResolverInterface $fieldResolver
    ) {
        $this->connection = $connection;
        $this->translation = $translation;
        $this->contextService = $contextService;
        $this->type = $type;
        $this->fieldResolver = $fieldResolver;
    }

    public function findAll(Criteria $criteria): SearchResult
    {
        $query = $this->buildQuery($criteria->offset, $criteria->limit, $criteria->sort, $criteria->filter);

        $items = $query->executeQuery()->fetchAllAssociative();

        $result = new SearchResult();
        $result->type = $this->type;

        if ($criteria->calculateTotal) {
            $result->total = (int) $this->connection->fetchOne('SELECT FOUND_ROWS()');
        }

        if ($criteria->loadTranslations) {
            $items = $this->translateItems($items);
        }

        if ($criteria->loadAssociations) {
            $items = $this->fieldResolver->resolveFields($this->type, $items);
        }

        $result->items = $items;

        return $result;
    }

    public function save(array $data, ?int $id = null): int
    {
        $this->validateFields($data);
        $data = $this->filterFields($data);
        $data = $this->quoteFields($data);

        $data['updated_at'] = date('Y-m-d H:i:s');
        if ($id) {
            $this->connection->update($this->getQuotedTableName(), $data, ['id' => $id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $this->connection->insert($this->getQuotedTableName(), $data);
            $id = (int) $this->connection->lastInsertId();
        }

        return $id;
    }

    public function delete(int $id): bool
    {
        $this->connection->delete($this->getQuotedTableName(), ['id' => $id]);

        return true;
    }

    protected function getQuery(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()->from($this->getQuotedTableName(), 'entity')->select('SQL_CALC_FOUND_ROWS entity.id, entity.*');
    }

    protected function buildQuery($offset = 0, $limit = 10, $sort = [], $filters = []): QueryBuilder
    {
        $query = $this->getQuery();

        if ($limit) {
            $query->setMaxResults((int) $limit);
        }

        if ($offset) {
            $query->setFirstResult((int) $offset);
        }

        if (!empty($sort)) {
            foreach ($sort as $item) {
                if (($item['property'] ?? null) === 'RANDOM') {
                    $query->addOrderBy('RAND()');
                    continue;
                }

                $query->addOrderBy(
                    $this->getColumn($item['property'] ?? null),
                    RequestedSorting::direction($item['direction'] ?? null)
                );
            }
        }

        $idSearch = null;
        if (!empty($filters)) {
            foreach ($filters as $item) {
                if ($item['property'] === 'search') {
                    $query->setParameter('search', '%' . $item['value'] . '%');

                    $searchConditions = [];
                    foreach ($this->type->getFields() as $field) {
                        if (!$field->isSearchAble()) {
                            continue;
                        }

                        $searchConditions[] = sprintf('`%s` LIKE :search', $field->getName());
                    }

                    if ($searchConditions !== []) {
                        $query->andWhere(CompositeExpression::or(...$searchConditions));
                    }
                } else {
                    $where = $item['value'] ?? null;
                    $column = $this->getColumn($item['property'] ?? null);
                    $expression = null;

                    if ($item['property'] === 'id') {
                        $idSearch = \is_array($where) ? $where : [$where];
                    }

                    if (isset($item['expression'])) {
                        $expression = strtoupper(trim((string) $item['expression']));
                        if (!\in_array($expression, self::EXPRESSIONS, true)) {
                            throw new CustomValidationException(sprintf('Invalid expression for the filter of field %s', $column));
                        }
                    }

                    if ($expression === null) {
                        switch (true) {
                            case \is_string($where):
                                $expression = 'LIKE';
                                break;
                            case \is_array($where):
                                $expression = 'IN';
                                break;
                            case $where === null:
                                $expression = 'IS NULL';
                                $where = null;
                                break;
                            default:
                                $expression = '=';
                                break;
                        }
                    }

                    if ($where === null && $expression !== 'IS NOT NULL') {
                        $expression = 'IS NULL';
                    }

                    if (\in_array($expression, ['IS NULL', 'IS NOT NULL'], true)) {
                        $cond = $column . ' ' . $expression;
                    } elseif (\is_array($where) || \in_array($expression, ['IN', 'NOT IN'], true)) {
                        $values = array_values(array_filter((array) $where, '\is_scalar'));
                        $cond = sprintf(
                            '%s %s (%s)',
                            $column,
                            \in_array($expression, ['NOT IN', '!=', '<>', 'NOT LIKE'], true) ? 'NOT IN' : 'IN',
                            $query->createNamedParameter($values === [] ? [null] : $values, ArrayParameterType::STRING)
                        );
                    } else {
                        $cond = $column . ' ' . $expression . ' ' . $query->createNamedParameter($where);
                    }

                    if (isset($item['operator'])) {
                        $query->orWhere($cond);
                    } else {
                        $query->andWhere($cond);
                    }
                }
            }
        }

        // Sorting result by given ids
        if ($idSearch && \count((array) $filters) === 1) {
            $idSearch = array_map('intval', $idSearch);

            $orderBy = sprintf('FIELD(`entity`.`id`, %s)', implode(',', $idSearch));

            $query->addOrderBy($orderBy);
        }

        return $query;
    }

    protected function translateItems(array $items): array
    {
        try {
            $context = $this->contextService->getShopContext()->getShop();
        } catch (Exception $e) {
            return $items;
        }

        $ids = array_column($items, 'id');
        $translations = $this->translation->readBatchWithFallback($context->getId(), $context->getFallbackId(), $this->type->getTableName(), $ids, false);

        if (empty($translations)) {
            return $items;
        }

        foreach ($items as &$item) {
            foreach ($translations as $translation) {
                if ($translation['objectkey'] === $item['id']) {
                    $item = array_merge($item, $translation['objectdata']);
                }
            }
        }

        unset($item);

        return $items;
    }

    protected function filterFields(array $fields): array
    {
        $names = array_map(static function (Field $field) {
            return $field->getName();
        }, $this->type->getFields());
        $names[] = 'updated_at';
        $names[] = 'created_at';

        foreach ($fields as $key => $field) {
            // PHP turns the key "2026" into a number
            if (!\in_array((string) $key, $names, true)) {
                unset($fields[$key]);
            }
        }

        return $fields;
    }

    /**
     * Types stored by older versions can have a name that is no plain table name.
     */
    private function getQuotedTableName(): string
    {
        return $this->connection->quoteSingleIdentifier($this->type->getTableName());
    }

    /**
     * Quoted column of a field of the type.
     *
     * @throws CustomValidationException if the type has no such field
     */
    private function getColumn(mixed $property): string
    {
        $name = \is_string($property) ? (string) preg_replace('/^entity\./', '', $property) : '';
        $names = ['id', 'created_at', 'updated_at'];
        foreach ($this->type->getFields() as $field) {
            $names[] = $field->getName();
        }

        if (!\in_array($name, $names, true)) {
            throw new CustomValidationException('Unknown field for sorting or filtering');
        }

        return '`entity`.`' . $name . '`';
    }

    private function validateFields(array $data): void
    {
        foreach ($this->type->getFields() as $field) {
            if (!$field->isRequired() || $field->getType() instanceof CheckboxField) {
                continue;
            }

            $value = $data[$field->getName()] ?? null;
            // 0 is a value of its own, only as the id of a record it means "none"
            $isZero = \in_array($value, [0, 0.0, '0'], true) && !$field->getType() instanceof ResolveableFieldInterface;
            if (empty($value) && !$isZero) {
                throw new CustomValidationException(sprintf('Field %s is required', $field->getName()));
            }
        }
    }

    private function quoteFields(array $data): array
    {
        foreach ($data as $key => $value) {
            unset($data[$key]);
            $data['`' . $key . '`'] = $value;
        }

        return $data;
    }
}
