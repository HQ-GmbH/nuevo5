<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\Input\RelevanceInput;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
use HQGmbHEnterpriseSearch\AdminApi\SearchFields;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Relevance of the product fields (tab "Relevanz / Felder" of the Ext JS module): which field is searched with which
 * query type and boost. The search uses all active entries (Components/FieldBuilder); changes apply to the next search.
 */
final class RelevanceController
{
    private const TABLE = 's_plugin_hq_enterprise_search_relevance';
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Lookup $lookup,
        private readonly SearchFields $searchFields,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'r.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'r.name', searchable: true),
            new ListColumn('field', 'r.field', searchable: true),
            new ListColumn('queryType', 'r.queryType', operators: ['eq', 'in']),
            new ListColumn('boost', 'r.boost', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('shopId', 'r.shopId', ListColumn::TYPE_INTEGER),
            new ListColumn('active', 'r.active', ListColumn::TYPE_BOOLEAN),
        ], 'name', 'r.id');
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance/schema', methods: ['GET'], name: 'plugin.hq_enterprise_search.relevance_schema', acl: 'hq_enterprise_search:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance', methods: ['GET'], name: 'plugin.hq_enterprise_search.relevance', acl: 'hq_enterprise_search:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('r.id', 'r.name', 'r.boost', 'r.field', 'r.queryType', 'r.shopId', 'r.active')
            ->from(self::TABLE, 'r');
        $total = $definition->apply($builder, $query);

        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::present(...), $rows), $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance/{id}', methods: ['GET'], name: 'plugin.hq_enterprise_search.relevance_entry', acl: 'hq_enterprise_search:read', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return self::present($this->requireEntry(self::id($request)));
    }

    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance', methods: ['POST'], name: 'plugin.hq_enterprise_search.relevance_create', acl: 'hq_enterprise_search:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $row = $this->input($request, null);
        $this->connection->insert(self::TABLE, self::quoted($row));
        $id = (int) $this->connection->lastInsertId();

        return ResponseFactory::json(self::present($this->requireEntry($id)), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance/{id}', methods: ['PUT'], name: 'plugin.hq_enterprise_search.relevance_save', acl: 'hq_enterprise_search:update', requirements: self::ID)]
    public function save(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request);
        $current = $this->requireEntry($id);
        $row = $this->input($request, (string) $current['field']);
        $this->connection->update(self::TABLE, self::quoted($row), ['id' => $id]);

        return self::present($this->requireEntry($id));
    }

    #[AdminRoute(path: '/plugins/hq-enterprise-search/relevance/{id}', methods: ['DELETE'], name: 'plugin.hq_enterprise_search.relevance_delete', acl: 'hq_enterprise_search:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request);
        $this->requireEntry($id);
        $this->connection->delete(self::TABLE, ['id' => $id]);

        return ResponseFactory::noContent();
    }

    /**
     * @param string|null $currentField field of the stored entry; stays allowed even if the mapping no longer lists it
     *
     * @return array<string, int|float|string>
     */
    private function input(Request $request, ?string $currentField): array
    {
        $fields = $this->searchFields->names();
        if ($fields !== null && $currentField !== null && !\in_array($currentField, $fields, true)) {
            $fields[] = $currentField;
        }
        $shops = $this->lookup->shops();
        $checked = RelevanceInput::validate(JsonBody::decode($request), $fields, static fn (int $id): bool => isset($shops[$id]));
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }

        return $checked['row'];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireEntry(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, boost, field, queryType, shopId, active FROM ' . self::TABLE . ' WHERE id = :id', ['id' => $id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown relevance entry.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'boost' => (float) $row['boost'],
            'field' => (string) $row['field'],
            'queryType' => (string) $row['queryType'],
            'shopId' => (int) $row['shopId'],
            'active' => (int) $row['active'] === 1,
        ];
    }

    /**
     * @param array<string, int|float|string> $row
     *
     * @return array<string, int|float|string>
     */
    private static function quoted(array $row): array
    {
        $quoted = [];
        foreach (RelevanceInput::COLUMNS as $column) {
            if (\array_key_exists($column, $row)) {
                $quoted['`' . $column . '`'] = $row[$column];
            }
        }

        return $quoted;
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
