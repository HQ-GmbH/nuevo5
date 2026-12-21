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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use HQGmbHEnterpriseSearch\AdminApi\Input\SynonymGroupInput;
use HQGmbHEnterpriseSearch\AdminApi\Lookup;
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
 * Synonym groups with their synonyms, validity period, redirect, shopping world, product stream and banner fields
 * (tab "Synonymgruppen / Aktionen" of the Ext JS module, controller HQGmbHEnterpriseSearchSynonyms).
 *
 * Synonyms are part of the group: GET returns them, POST and PUT replace them as a whole. Changes reach the
 * synonym filter of the search index only after the index is rebuilt (as in the Ext JS module).
 */
final class SynonymGroupController
{
    private const GROUPS = 's_plugin_hq_enterprise_search_synonym_groups';
    private const SYNONYMS = 's_plugin_hq_enterprise_search_synonyms';
    private const PREVIEW_SYNONYMS = 20;
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Lookup $lookup,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'g.id', ListColumn::TYPE_INTEGER),
            new ListColumn('groupName', 'g.groupName', searchable: true),
            new ListColumn('shopId', 'g.shopId', ListColumn::TYPE_INTEGER),
            new ListColumn('active', 'g.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('validFrom', 'g.normalSearchValidFrom', ListColumn::TYPE_DATETIME),
            new ListColumn('validTo', 'g.normalSearchValidTo', ListColumn::TYPE_DATETIME),
            new ListColumn('redirect', "(g.normalSearchRedirectUrl <> '')", ListColumn::TYPE_BOOLEAN),
            new ListColumn('synonymCount', '(SELECT COUNT(*) FROM ' . self::SYNONYMS . ' sc WHERE sc.synonymGroupId = g.id)', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('synonym', 's.name', sortable: false, searchable: true, exists: 'FROM ' . self::SYNONYMS . ' s WHERE s.synonymGroupId = g.id', operators: ['eq', 'contains']),
        ], 'groupName', 'g.id');
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups/schema', methods: ['GET'], name: 'plugin.hq_enterprise_search.synonym_groups_schema', acl: 'hq_enterprise_search:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups', methods: ['GET'], name: 'plugin.hq_enterprise_search.synonym_groups', acl: 'hq_enterprise_search:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'g.id',
                'g.groupName',
                'g.shopId',
                'shop.name AS shopName',
                'g.active',
                'g.normalSearchValidFrom',
                'g.normalSearchValidTo',
                'g.normalSearchRedirectUrl',
                '(SELECT COUNT(*) FROM ' . self::SYNONYMS . ' sc WHERE sc.synonymGroupId = g.id) AS synonymCount'
            )
            ->from(self::GROUPS, 'g')
            ->leftJoin('g', 's_core_shops', 'shop', 'shop.id = g.shopId');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        $synonyms = $this->synonymPreview(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $data = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $data[] = [
                'id' => $id,
                'groupName' => (string) $row['groupName'],
                'shopId' => (int) $row['shopId'],
                'shopName' => $row['shopName'] !== null ? (string) $row['shopName'] : null,
                'active' => (int) $row['active'] === 1,
                'validFrom' => self::date($row['normalSearchValidFrom']),
                'validTo' => self::date($row['normalSearchValidTo']),
                'redirectUrl' => (string) $row['normalSearchRedirectUrl'],
                'synonymCount' => (int) $row['synonymCount'],
                'synonyms' => $synonyms[$id] ?? [],
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups/{id}', methods: ['GET'], name: 'plugin.hq_enterprise_search.synonym_group', acl: 'hq_enterprise_search:read', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->load(self::id($request));
    }

    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups', methods: ['POST'], name: 'plugin.hq_enterprise_search.synonym_group_create', acl: 'hq_enterprise_search:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $input = $this->input($request);
        $id = $this->connection->transactional(function (Connection $connection) use ($input): int {
            $connection->insert(self::GROUPS, self::quoted($input['row']));
            $id = (int) $connection->lastInsertId();
            $this->writeSynonyms($connection, $id, $input['synonyms']);

            return $id;
        });

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups/{id}', methods: ['PUT'], name: 'plugin.hq_enterprise_search.synonym_group_save', acl: 'hq_enterprise_search:update', requirements: self::ID)]
    public function save(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request);
        $this->requireGroup($id);
        $input = $this->input($request);
        $this->connection->transactional(function (Connection $connection) use ($id, $input): void {
            $connection->update(self::GROUPS, self::quoted($input['row']), ['id' => $id]);
            $connection->delete(self::SYNONYMS, ['synonymGroupId' => $id]);
            $this->writeSynonyms($connection, $id, $input['synonyms']);
        });

        return $this->load($id);
    }

    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups/{id}', methods: ['DELETE'], name: 'plugin.hq_enterprise_search.synonym_group_delete', acl: 'hq_enterprise_search:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = self::id($request);
        $this->requireGroup($id);
        $this->connection->transactional(function (Connection $connection) use ($id): void {
            $connection->delete(self::SYNONYMS, ['synonymGroupId' => $id]);
            $connection->delete(self::GROUPS, ['id' => $id]);
        });

        return ResponseFactory::noContent();
    }

    /**
     * Copy of a group with its synonyms, name with "Clone" appended (as "Duplizieren" in the Ext JS module).
     */
    #[AdminRoute(path: '/plugins/hq-enterprise-search/synonym-groups/{id}/duplicate', methods: ['POST'], name: 'plugin.hq_enterprise_search.synonym_group_duplicate', acl: 'hq_enterprise_search:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $source = $this->requireGroup(self::id($request));
        $row = [];
        foreach (SynonymGroupInput::COLUMNS as $column) {
            $row[$column] = $source[$column] ?? null;
        }
        $row['groupName'] = mb_substr((string) $source['groupName'] . 'Clone', 0, SynonymGroupInput::MAX_TEXT);
        $row['normalSearchRedirectUrl'] = (string) ($source['normalSearchRedirectUrl'] ?? '');
        $synonyms = $this->connection->fetchFirstColumn(
            'SELECT name FROM ' . self::SYNONYMS . ' WHERE synonymGroupId = :id ORDER BY id',
            ['id' => (int) $source['id']]
        );

        $id = $this->connection->transactional(function (Connection $connection) use ($row, $synonyms): int {
            $connection->insert(self::GROUPS, self::quoted($row));
            $id = (int) $connection->lastInsertId();
            $this->writeSynonyms($connection, $id, array_map('strval', $synonyms));

            return $id;
        });

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * @return array{row: array<string, int|string|null>, synonyms: list<string>}
     */
    private function input(Request $request): array
    {
        $checked = SynonymGroupInput::validate(JsonBody::decode($request), $this->lookup->existsCheck());
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }

        return ['row' => $checked['row'], 'synonyms' => $checked['synonyms']];
    }

    /**
     * @param list<string> $synonyms
     */
    private function writeSynonyms(Connection $connection, int $groupId, array $synonyms): void
    {
        foreach ($synonyms as $name) {
            $connection->insert(self::SYNONYMS, ['`synonymGroupId`' => $groupId, '`name`' => $name]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function requireGroup(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM ' . self::GROUPS . ' WHERE id = :id', ['id' => $id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown synonym group.');
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $row = $this->requireGroup($id);
        $synonyms = array_map(
            static fn (array $synonym): array => ['id' => (int) $synonym['id'], 'name' => (string) $synonym['name']],
            $this->connection->fetchAllAssociative('SELECT id, name FROM ' . self::SYNONYMS . ' WHERE synonymGroupId = :id ORDER BY id', ['id' => $id])
        );
        $shops = $this->lookup->shops();

        return [
            'id' => (int) $row['id'],
            'shopId' => (int) $row['shopId'],
            'shopName' => $shops[(int) $row['shopId']] ?? null,
            'groupName' => (string) $row['groupName'],
            'active' => (int) $row['active'] === 1,
            'normalSearchValidFrom' => self::storedDate($row['normalSearchValidFrom'] ?? null),
            'normalSearchValidTo' => self::storedDate($row['normalSearchValidTo'] ?? null),
            'normalSearchRedirectUrl' => (string) ($row['normalSearchRedirectUrl'] ?? ''),
            // The Ext JS module uses -1 for "none" in its selections
            'normalSearchEmotionId' => self::reference($row['normalSearchEmotionId'] ?? null),
            'normalSearchProductStreamId' => self::reference($row['normalSearchProductStreamId'] ?? null),
            'normalSearchBanner' => (string) ($row['normalSearchBanner'] ?? ''),
            'normalSearchLink' => (string) ($row['normalSearchLink'] ?? ''),
            'normalSearchHeader' => (string) ($row['normalSearchHeader'] ?? ''),
            'normalSearchDescription' => (string) ($row['normalSearchDescription'] ?? ''),
            'ajaxSearchBanner' => (string) ($row['ajaxSearchBanner'] ?? ''),
            'ajaxSearchLink' => (string) ($row['ajaxSearchLink'] ?? ''),
            'ajaxSearchHeader' => (string) ($row['ajaxSearchHeader'] ?? ''),
            'ajaxSearchDescription' => (string) ($row['ajaxSearchDescription'] ?? ''),
            'synonyms' => $synonyms,
        ];
    }

    /**
     * First synonyms of the listed groups, for the list.
     *
     * @param list<int> $ids
     *
     * @return array<int, list<string>>
     */
    private function synonymPreview(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $preview = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT synonymGroupId, name FROM ' . self::SYNONYMS . ' WHERE synonymGroupId IN (:ids) ORDER BY synonymGroupId, id',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER]
        );
        foreach ($rows as $row) {
            $groupId = (int) $row['synonymGroupId'];
            if (\count($preview[$groupId] ?? []) < self::PREVIEW_SYNONYMS) {
                $preview[$groupId][] = (string) $row['name'];
            }
        }

        return $preview;
    }

    /**
     * Column names in backticks for insert() and update(); the names come from SynonymGroupInput::COLUMNS.
     *
     * @param array<string, int|string|null> $row
     *
     * @return array<string, int|string|null>
     */
    private static function quoted(array $row): array
    {
        $quoted = [];
        foreach ($row as $column => $value) {
            if (!\in_array($column, SynonymGroupInput::COLUMNS, true)) {
                continue;
            }
            $quoted['`' . $column . '`'] = $value;
        }

        return $quoted;
    }

    private static function reference(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }

    /**
     * Date with time as stored ("YYYY-MM-DD hh:mm:ss"), the format of the form.
     */
    private static function storedDate(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        $date = date_create_immutable($value);

        return $date !== false ? $date->format(SynonymGroupInput::DATE_FORMAT) : null;
    }

    /**
     * Date in lists: ISO 8601 as in the other lists of the Admin API.
     */
    private static function date(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        $date = date_create_immutable($value);

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }
}
