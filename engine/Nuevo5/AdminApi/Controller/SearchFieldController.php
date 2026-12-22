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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\SearchSettings\SearchIndexRuns;
use Nuevo5\AdminApi\SearchSettings\SearchTables;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Where the search looks and how much a hit counts there (s_search_fields), and the search index
 * (docs/backend/search-settings.md), form "Search" of the classic settings. Rights of the resource "config" as there;
 * rebuilding the index needs performance/update as in the cache module.
 */
final class SearchFieldController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const FIELDS = ['name', 'relevance', 'tableId', 'field', 'doNotSplit'];
    private const MAX_RELEVANCE = 100000;

    private const SELECT = 'SELECT f.id, f.name, f.relevance, f.field, f.tableID, f.do_not_split, t.`table` FROM s_search_fields f LEFT JOIN s_search_tables t ON t.id = f.tableID WHERE f.id = ?';

    public function __construct(
        private readonly Connection $connection,
        private readonly SearchTables $tables,
        private readonly SearchIndexRuns $runs,
        private readonly ContentRefresh $refresh,
        private readonly bool $elasticsearch,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'f.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'f.name', searchable: true),
            new ListColumn('relevance', 'f.relevance', ListColumn::TYPE_INTEGER),
            new ListColumn('table', 't.`table`', searchable: true),
            new ListColumn('field', 'f.field', searchable: true),
            new ListColumn('doNotSplit', 'f.do_not_split', ListColumn::TYPE_BOOLEAN),
        ], '-relevance', 'f.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/search-fields/schema', methods: ['GET'], name: 'search_fields.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/search-fields', methods: ['GET'], name: 'search_fields.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('suchfelder', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('f.id', 'f.name', 'f.relevance', 'f.field', 'f.tableID', 'f.do_not_split', 't.`table`')
            ->from('s_search_fields', 'f')
            ->leftJoin('f', 's_search_tables', 't', 't.id = f.tableID');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::base(...), $rows), $total, $query, $rows);
    }

    /**
     * Tables and columns the search can use.
     *
     * @return array{tables: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/search-fields/form-options', methods: ['GET'], name: 'search_fields.form_options', acl: 'config:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        return ['tables' => $this->tables->all()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-fields/{id}', methods: ['GET'], name: 'search_fields.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return self::present($this->row((int) $request->attributes->get('id')));
    }

    #[AdminRoute(path: '/search-fields', methods: ['POST'], name: 'search_fields.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request) + ['name' => null, 'relevance' => null, 'tableId' => null, 'field' => null, 'doNotSplit' => false];
        $values = $this->transaction(function () use ($body): array {
            $values = $this->check($body, null);
            $this->connection->insert('s_search_fields', $values);

            return ['id' => (int) $this->connection->lastInsertId(), 'relevance' => $values['relevance']];
        });
        $this->refresh->everything();

        return ResponseFactory::json(self::present($this->row($values['id'])) + ['rebuildNeeded' => $values['relevance'] !== 0], 201);
    }

    /**
     * Fields that are not sent keep their value. "rebuildNeeded": the search finds hits in this field only after the
     * index has been built again.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/search-fields/{id}', methods: ['PUT'], name: 'search_fields.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $before = $this->transaction(function () use ($id, $body): array {
            $row = $this->row($id, true);
            $values = $this->check(ChangeGuard::check(self::fingerprint($row), $body), $row);
            $this->connection->update('s_search_fields', $values, ['id' => $id]);

            return $row;
        });
        $this->refresh->everything();
        $after = $this->row($id);

        return self::present($after) + ['rebuildNeeded' => (int) $after['relevance'] !== 0 && ((int) $before['relevance'] === 0 || self::source($before) !== self::source($after))];
    }

    #[AdminRoute(path: '/search-fields/{id}', methods: ['DELETE'], name: 'search_fields.delete', acl: 'config:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if ($this->connection->delete('s_search_fields', ['id' => (int) $request->attributes->get('id')]) === 0) {
            throw self::notFound();
        }
        $this->refresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * State of the search index. "enterpriseSearch": the bundled plugin is active; together with "elasticsearch" it
     * finds the articles itself, and the relevance of the fields does not apply.
     *
     * @return array{lastUpdate: string|null, runId: int|null, elasticsearch: bool, enterpriseSearch: bool}
     */
    #[AdminRoute(path: '/search-index', methods: ['GET'], name: 'search_index.status', acl: 'config:read')]
    public function index(Request $request, AdminApiContext $context): array
    {
        $value = $this->connection->fetchOne("SELECT v.value FROM s_core_config_values v INNER JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'fuzzysearchlastupdate' AND v.shop_id = 1");
        $value = \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : null;

        return [
            'lastUpdate' => \is_string($value) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $value) === 1 ? $value : null,
            'runId' => $this->runs->openRun(),
            'elasticsearch' => $this->elasticsearch,
            'enterpriseSearch' => $this->connection->fetchOne("SELECT 1 FROM s_core_plugins WHERE name = 'HQGmbHEnterpriseSearch' AND active = 1") !== false,
        ];
    }

    /**
     * Rebuilds the index in the background; the progress is at GET /v1/background-runs/search_index/{runId}.
     */
    #[AdminRoute(path: '/search-index/rebuild', methods: ['POST'], name: 'search_index.rebuild', acl: 'performance:update')]
    public function rebuild(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json(['runId' => $this->runs->create()], 202);
    }

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $row
     *
     * @return array{name: string, relevance: int, do_not_split: int, tableID: int, field: string} columns to save; what the body leaves out is as stored
     */
    private function check(array $body, ?array $row): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $values = [
            'name' => (string) ($row['name'] ?? ''),
            'relevance' => (int) ($row['relevance'] ?? 0),
            'do_not_split' => (int) ($row['do_not_split'] ?? 0),
            'tableID' => (int) ($row['tableID'] ?? 0),
            'field' => (string) ($row['field'] ?? ''),
        ];
        if (\array_key_exists('name', $body)) {
            $values['name'] = $fields->text('name', 255);
            if (strip_tags($values['name']) !== $values['name']) {
                $fields->error('name', 'html');
            }
        }
        if (\array_key_exists('relevance', $body)) {
            $values['relevance'] = (int) $fields->decimal('relevance', 0, self::MAX_RELEVANCE, 0);
        }
        if (\array_key_exists('doNotSplit', $body)) {
            $values['do_not_split'] = $fields->flag('doNotSplit') ? 1 : 0;
        }
        $tableId = \array_key_exists('tableId', $body) ? $fields->id('tableId', true) : $values['tableID'];
        $field = \array_key_exists('field', $body) ? $fields->text('field', 64) : $values['field'];
        if ($tableId !== null && $field !== '' && ($row === null || $tableId !== (int) $row['tableID'] || $field !== $row['field'])) {
            $values['tableID'] = $tableId;
            $values['field'] = $this->checkSource($tableId, $field, isset($row['id']) ? (int) $row['id'] : 0, $fields);
        }
        $fields->assertValid();

        return $values;
    }

    /**
     * Name of the column as in the database.
     */
    private function checkSource(int $tableId, string $field, int $id, BodyFields $fields): string
    {
        if (!$this->tables->exists($tableId)) {
            $fields->error('tableId', 'option');

            return '';
        }
        $column = $this->tables->column($tableId, $field);
        if ($column === null) {
            $fields->error('field', 'option');

            return '';
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_search_fields WHERE tableID = ? AND field = ? AND id <> ?', [$tableId, $column, $id]) !== false) {
            $fields->error('field', 'taken');
        }

        return $column;
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        return $this->connection->fetchAssociative(self::SELECT . ($lock ? ' FOR UPDATE' : ''), [$id]) ?: throw self::notFound();
    }

    private static function notFound(): ProblemException
    {
        return ProblemException::notFound('This search field does not exist.');
    }

    /**
     * What decides which words of the field are in the index.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    private static function source(array $row): array
    {
        return [(string) $row['tableID'], (string) $row['field'], (string) $row['do_not_split']];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint(array_map(static fn (mixed $value): string => (string) $value, $row));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return self::base($row) + ['changed' => self::fingerprint($row)];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function base(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'relevance' => (int) $row['relevance'],
            'tableId' => (int) $row['tableID'],
            'table' => (string) $row['table'],
            'field' => (string) $row['field'],
            'doNotSplit' => (bool) $row['do_not_split'],
        ];
    }
}
