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

namespace Nuevo5\AdminApi\FreeText;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Usage\Usage;

/**
 * Settings that name a free text field: streams, filters, sortings, fields of the search and templates. They store the
 * name as text, so the database does not notice when the column is renamed or deleted: a stream would then stop with
 * an error.
 */
final class FieldUsages
{
    private const ARTICLES = 's_articles_attributes';
    private const CUSTOMERS = 's_user_attributes';

    private const PRODUCT = '/(^|\\\\)ProductAttribute(Condition|Facet|Sorting)(\||$)/D';
    private const CUSTOMER = '/(^|\\\\)CustomerAttributeCondition(\||$)/D';

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityTypeRegistry $entityTypes,
    ) {
    }

    /**
     * @param list<string> $tables tables that have the field
     *
     * @return list<array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}>
     */
    public function find(array $tables, string $column, AdminApiContext $context): array
    {
        $usages = [];
        if (\in_array(self::ARTICLES, $tables, true)) {
            $usages[] = $this->stored('product-stream', 'SELECT id, conditions, sorting FROM s_product_streams', self::PRODUCT, $column, $context);
            $usages[] = $this->stored('facet', 'SELECT id, facet FROM s_search_custom_facet', self::PRODUCT, $column, $context);
            $usages[] = $this->stored('sorting', 'SELECT id, sortings FROM s_search_custom_sorting', self::PRODUCT, $column, $context);
            $usages[] = $this->templates('article-filter-template', 'SELECT id, IF(public = 1, name, NULL) AS name, conditions AS content FROM s_nuevo5_article_filter_templates', $column, $context);
            $usages[] = $this->templates('article-import-template', 'SELECT id, name, mapping AS content FROM s_nuevo5_article_import_templates', $column, $context);
        }
        if (\in_array(self::CUSTOMERS, $tables, true)) {
            $usages[] = $this->stored('customer-stream', 'SELECT id, conditions FROM s_customer_streams', self::CUSTOMER, $column, $context);
        }
        $fields = $this->connection->fetchAllAssociative(
            'SELECT f.id, f.name FROM s_search_fields f INNER JOIN s_search_tables t ON t.id = f.tableID WHERE t.`table` IN (?) AND f.field = ? ORDER BY f.id',
            [$tables, $column],
            [ArrayParameterType::STRING, ParameterType::STRING]
        );
        $usages[] = self::usage('search-field', \count($fields), array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'label' => (string) $row['name'], 'description' => null],
            \array_slice($fields, 0, Usage::MAX_EXAMPLES)
        ));

        return array_values(array_filter($usages));
    }

    /**
     * Records with conditions as JSON: objects by class name, sometimes with a suffix, and inside other conditions.
     *
     * @param string $sql first column is the id, all others contain conditions
     *
     * @return array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}|null
     */
    private function stored(string $type, string $sql, string $class, string $column, AdminApiContext $context): ?array
    {
        $ids = [];
        foreach ($this->connection->fetchAllAssociative($sql . ' ORDER BY id') as $row) {
            foreach (\array_slice($row, 1) as $json) {
                // Fast check first: most records do not name the field at all
                if (\is_string($json) && str_contains($json, '"' . $column . '"') && self::names(json_decode($json, true), $class, $column)) {
                    $ids[] = (int) $row['id'];
                    break;
                }
            }
        }
        $entity = $this->entityTypes->get($type);
        $examples = [];
        if ($ids !== [] && $entity !== null && RegisteredRights::isAllowed($context, $entity->rights())) {
            foreach ($entity->resolve(\array_slice($ids, 0, Usage::MAX_EXAMPLES), 'id') as $item) {
                $examples[] = ['id' => $item->id, 'label' => $item->label, 'description' => $item->description];
            }
        }

        return self::usage($type, \count($ids), $examples);
    }

    /**
     * Templates of the article overview name the field "attr.<column>"; private ones have no name here.
     *
     * @return array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}|null
     */
    private function templates(string $type, string $sql, string $column, AdminApiContext $context): ?array
    {
        $count = 0;
        $examples = [];
        $allowed = $context->isAllowed('articlelist', 'read');
        foreach ($this->connection->fetchAllAssociative($sql . ' ORDER BY id') as $row) {
            if (!str_contains((string) $row['content'], '"' . ArticleFilterFields::ATTRIBUTE_PREFIX . $column . '"')) {
                continue;
            }
            ++$count;
            if ($allowed && $row['name'] !== null && \count($examples) < Usage::MAX_EXAMPLES) {
                $examples[] = ['id' => (int) $row['id'], 'label' => (string) $row['name'], 'description' => null];
            }
        }

        return self::usage($type, $count, $examples);
    }

    /**
     * @param list<array{id: int, label: string, description: string|null}> $examples
     *
     * @return array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}|null
     */
    private static function usage(string $type, int $count, array $examples): ?array
    {
        return $count > 0 ? ['type' => $type, 'count' => $count, 'effect' => Usage::EFFECT_BLOCKS, 'examples' => $examples] : null;
    }

    private static function names(mixed $conditions, string $class, string $column): bool
    {
        foreach (\is_array($conditions) ? $conditions : [] as $name => $condition) {
            if (!\is_array($condition)) {
                continue;
            }
            if (\is_string($name) && preg_match($class, $name) === 1 && ($condition['field'] ?? null) === $column) {
                return true;
            }
            if (self::names($condition, $class, $column)) {
                return true;
            }
        }

        return false;
    }
}
