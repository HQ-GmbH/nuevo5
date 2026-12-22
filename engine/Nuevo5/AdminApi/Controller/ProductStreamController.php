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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\ProductConditions;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\ProductStream\ProductConditionCatalog;
use Nuevo5\AdminApi\ProductStream\ProductConditionPreview;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\CoreUsages;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ProductStream\RepositoryInterface;
use Shopware\Models\ProductStream\ProductStream;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Product streams: article selections by conditions or by hand, for categories, shopping worlds and cross-selling
 * (docs/backend/product-streams.md).
 *
 * Privileges of the resource "productstream" as in the Ext JS backend: "read" for reading and the preview, "create"
 * for creating and duplicating, "update" for changing and the articles of a stream, "delete" for deleting.
 */
final class ProductStreamController
{
    public const ATTRIBUTE_TABLE = 's_product_streams_attributes';
    public const MAX_PREVIEW_LIMIT = 100;
    public const MAX_ADDED_PRODUCTS = 500;

    private const TYPES = ['condition' => ProductStream::TYPE_CONDITION, 'selection' => ProductStream::TYPE_SELECTION];
    private const FIELDS = ['name', 'description', 'sortingId', 'conditions', 'unsupportedConditions', 'attributes'];
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'articleId' => '[1-9][0-9]{0,9}'];
    private const MAX_DESCRIPTION = 20000;

    /**
     * Column "conditions" (TEXT)
     */
    private const MAX_CONDITIONS_BYTES = 65535;

    /**
     * The order chosen by hand belongs to a category, so a stream cannot use it (as in the Ext JS backend).
     */
    private const SORTINGS = "SELECT id, label, active, sortings FROM s_search_custom_sorting WHERE sortings NOT LIKE '%ManualSorting%'";

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ProductConditionCatalog $catalog,
        private readonly ProductConditionPreview $preview,
        private readonly RepositoryInterface $repository,
        private readonly AttributeForm $attributeForm,
        private readonly DataPersisterInterface $attributePersister,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'ps.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'ps.name', searchable: true),
            new ListColumn('description', 'ps.description', searchable: true, sortable: false),
            new ListColumn('type', 'CASE WHEN ps.type = 2 THEN \'selection\' ELSE \'condition\' END', options: [
                ['value' => 'condition', 'label' => 'By conditions'],
                ['value' => 'selection', 'label' => 'Chosen by hand'],
            ]),
            new ListColumn('sorting', 'cs.label'),
            new ListColumn('productCount', '(SELECT COUNT(*) FROM s_product_streams_selection sel WHERE sel.stream_id = ps.id)', ListColumn::TYPE_INTEGER, filterable: false),
            new ListColumn('categoryCount', '(SELECT COUNT(*) FROM (' . CoreUsages::STREAM_CATEGORIES . ') c WHERE c.stream_id = ps.id)', ListColumn::TYPE_INTEGER, filterable: false),
        ], 'name', 'ps.id');
    }

    public static function productDefinition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('number', 'd.ordernumber', searchable: true),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('manufacturer', 's.name', searchable: true),
            new ListColumn('active', 'a.active', ListColumn::TYPE_BOOLEAN),
            new ListColumn('stock', 'd.instock', ListColumn::TYPE_INTEGER),
        ], 'name', 'a.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/product-streams/schema', methods: ['GET'], name: 'product_streams.schema', acl: 'productstream:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/product-streams', methods: ['GET'], name: 'product_streams.list', acl: 'productstream:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('product-streams', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('ps.id', 'ps.name', 'ps.description', 'ps.type', 'cs.label AS sortingLabel')
            ->from('s_product_streams', 'ps')
            ->leftJoin('ps', 's_search_custom_sorting', 'cs', 'cs.id = ps.sorting_id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $products = $this->counts('SELECT stream_id, COUNT(*) FROM s_product_streams_selection WHERE stream_id IN (?) GROUP BY stream_id', $ids);
        $categories = $this->counts('SELECT stream_id, COUNT(*) FROM (' . CoreUsages::STREAM_CATEGORIES . ') c WHERE stream_id IN (?) GROUP BY stream_id', $ids);

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'type' => self::type($row),
            'sorting' => $row['sortingLabel'],
            // Articles of a stream with conditions are only known after a search (preview)
            'productCount' => self::type($row) === 'selection' ? $products[(int) $row['id']] ?? 0 : null,
            'categoryCount' => $categories[(int) $row['id']] ?? 0,
        ], $rows), $total, $query, $rows);
    }

    /**
     * Choices of the forms: conditions, sortings, currencies and customer groups of the preview, free text fields.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-streams/form-options', methods: ['GET'], name: 'product_streams.form_options', acl: 'productstream:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;

        return [
            'conditions' => $this->catalog->describe($locale),
            'sortings' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['label'], 'active' => (bool) $row['active']],
                $this->connection->fetchAllAssociative(self::SORTINGS . ' ORDER BY position, id')
            ),
            'currencies' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'code' => (string) $row['currency'], 'standard' => (bool) $row['standard']],
                $this->connection->fetchAllAssociative('SELECT id, name, currency, standard FROM s_core_currencies ORDER BY standard DESC, position, id')
            ),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative("SELECT groupkey, description FROM s_core_customergroups ORDER BY groupkey = 'EK' DESC, description, id")
            ),
            'attributes' => $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-streams/{id}', methods: ['GET'], name: 'product_streams.detail', acl: 'productstream:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/product-streams', methods: ['POST'], name: 'product_streams.create', acl: 'productstream:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $type = $body['type'] ?? null;
        if (!\is_string($type) || !isset(self::TYPES[$type])) {
            throw ProblemException::invalidFields([['field' => 'type', 'code' => $type === null ? 'required' : 'option']]);
        }
        unset($body['type']);
        $id = $this->transaction(function () use ($body, $type, $context): int {
            $data = $this->check($body, null, $type, $context);
            $stream = new ProductStream();
            $stream->setType(self::TYPES[$type]);
            $stream->setDescription('');
            $id = $this->save($stream, $data);
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $data['attributes']);

            return $id;
        });

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * Fields that are not sent keep their value. The type of a stream cannot be changed.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/product-streams/{id}', methods: ['PUT'], name: 'product_streams.update', acl: 'productstream:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $renamed = $this->transaction(function () use ($id, $body, $context): bool {
            $row = $this->row($id, true);
            $body = ChangeGuard::check($this->fingerprint($row, $context), $body);
            $data = $this->check($body, $row, self::type($row), $context);
            $this->save($this->model($id), $data);
            if ($data['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $data['attributes']);
            }

            return ($data['fields']['name'] ?? $row['name']) !== $row['name'];
        });
        $this->refreshPages($id, $this->pages($id), $renamed);

        return $this->load($id, $context);
    }

    /**
     * A stream used by categories or shopping worlds cannot be deleted; assignments to articles are removed with
     * force=1.
     */
    #[AdminRoute(path: '/product-streams/{id}', methods: ['DELETE'], name: 'product_streams.delete', acl: 'productstream:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = $request->query->get('force', '0');
        if (!\in_array($force, ['0', '1'], true)) {
            throw ProblemException::badRequest('"force" must be 0 or 1.');
        }
        try {
            $pages = $this->transaction(function () use ($id, $force, $context): array {
                $this->row($id, true);
                $this->usages->assertDeletable('product-stream', $id, $force === '1', $context);
                $pages = $this->pages($id);
                $this->models->remove($this->model($id));
                $this->models->flush();

                return $pages;
            });
        } catch (ForeignKeyConstraintViolationException $exception) {
            // Tables of plugins the usage check does not know, e.g. the synonym groups of the search
            throw new ProblemException(409, 'Conflict', 'A plugin still uses the stream.', 'about:blank', [], $exception, ['code' => 'in_use']);
        }
        $this->refreshPages($id, $pages, true);

        return ResponseFactory::noContent();
    }

    /**
     * Copy under a new name, with conditions, sorting, free text fields and the articles chosen by hand. As in the
     * Ext JS backend without the translations of name and description.
     */
    #[AdminRoute(path: '/product-streams/{id}/duplicate', methods: ['POST'], name: 'product_streams.duplicate', acl: 'productstream:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $errors = array_map(static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'], array_keys(array_diff_key($body, ['name' => 1])));
        $name = self::name($body['name'] ?? null, $errors);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $copyId = $this->transaction(function () use ($id, $name): int {
            $this->row($id, true);
            $source = $this->model($id);
            $copy = new ProductStream();
            $copy->setName($name);
            $copy->setDescription((string) $source->getDescription());
            $copy->setType($source->getType());
            $copy->setSorting((string) $source->getSorting());
            // null is the start value of both
            if ($source->getConditions() !== null) {
                $copy->setConditions($source->getConditions());
            }
            if ($source->getSortingId() !== null) {
                $copy->setSortingId($source->getSortingId());
            }
            $this->models->persist($copy);
            $this->models->flush();
            $copyId = (int) $copy->getId();
            $this->connection->executeStatement(
                'INSERT INTO s_product_streams_selection (stream_id, article_id) SELECT ?, article_id FROM s_product_streams_selection WHERE stream_id = ? ORDER BY id',
                [$copyId, $id]
            );
            $this->attributePersister->cloneAttribute(self::ATTRIBUTE_TABLE, $id, $copyId);

            return $copyId;
        });

        return ResponseFactory::json($this->load($copyId, $context), 201);
    }

    /**
     * Articles that match conditions which need not be saved, as in a shop. With "streamId" also the conditions of this
     * stream the API does not know ("unsupportedConditions": which of them; missing: all).
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int, currency: string}
     */
    #[AdminRoute(path: '/product-streams/preview', methods: ['POST'], name: 'product_streams.preview', acl: 'productstream:read')]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $streamId = $body['streamId'] ?? null;
        if ($streamId !== null && (!\is_int($streamId) || $streamId < 1)) {
            throw ProblemException::badRequest('"streamId" must be a positive whole number.');
        }
        $row = $streamId !== null ? $this->row($streamId) : null;
        $stored = $this->catalog->read($row['conditions'] ?? null);
        $checked = $this->catalog->check($body['conditions'] ?? null, $stored['conditions']);
        $errors = $checked['errors'];
        $kept = self::kept($body, $stored['unsupported'], $errors);
        $sortings = [];
        if (isset($body['sortingId'])) {
            $sorting = $this->sorting($body['sortingId']);
            if ($sorting === null) {
                $errors[] = ['field' => 'sortingId', 'code' => 'option'];
            }
            $sortings = $this->unserialize($sorting, SortingInterface::class);
        } elseif ($row !== null) {
            $sortings = $this->unserialize($row['sorting'], SortingInterface::class);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        [$page, $limit] = self::paging($body['page'] ?? 1, $body['limit'] ?? 20);
        $conditions = [...ProductConditions::create($checked['conditions']), ...$this->unserialize(json_encode($kept, JSON_THROW_ON_ERROR), ConditionInterface::class)];
        $shopContext = $this->preview->context($body['shopId'] ?? null, $body['currencyId'] ?? null, $body['customerGroupKey'] ?? null);

        return $this->preview->find($conditions, $sortings, $shopContext, $page, $limit) + ['page' => $page, 'limit' => $limit];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/product-streams/{id}/products/schema', methods: ['GET'], name: 'product_streams.products.schema', acl: 'productstream:read', requirements: self::ID)]
    public function productSchema(Request $request, AdminApiContext $context): array
    {
        return self::productDefinition()->describe();
    }

    /**
     * Articles chosen by hand; empty for a stream with conditions.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/product-streams/{id}/products', methods: ['GET'], name: 'product_streams.products', acl: 'productstream:read', requirements: self::ID, query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('product-stream-artikel', personalData: false)]
    public function products(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->row($id);
        $definition = self::productDefinition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('a.id', 'd.ordernumber', 'a.name', 's.name AS manufacturer', 'a.active', 'd.instock')
            ->from('s_product_streams_selection', 'sel')
            ->innerJoin('sel', 's_articles', 'a', 'a.id = sel.article_id')
            ->leftJoin('a', 's_articles_details', 'd', 'd.id = a.main_detail_id')
            ->leftJoin('a', 's_articles_supplier', 's', 's.id = a.supplierID')
            ->where('sel.stream_id = :stream')
            ->setParameter('stream', $id);
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'number' => (string) $row['ordernumber'],
            'name' => (string) $row['name'],
            'manufacturer' => (string) $row['manufacturer'],
            'active' => (bool) $row['active'],
            'stock' => (int) $row['instock'],
        ], $rows), $total, $query, $rows);
    }

    /**
     * Adds articles; articles the stream already has are no error.
     *
     * @return array{added: int}
     */
    #[AdminRoute(path: '/product-streams/{id}/products', methods: ['POST'], name: 'product_streams.products.add', acl: 'productstream:update', requirements: self::ID)]
    public function addProducts(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $articleIds = $body['articleIds'] ?? null;
        if (!\is_array($articleIds) || !array_is_list($articleIds) || array_filter($articleIds, static fn (mixed $articleId): bool => !\is_int($articleId) || $articleId < 1) !== []) {
            throw ProblemException::invalidFields([['field' => 'articleIds', 'code' => $articleIds === null ? 'required' : 'type']]);
        }
        if ($articleIds === [] || \count($articleIds) > self::MAX_ADDED_PRODUCTS) {
            throw ProblemException::invalidFields([['field' => 'articleIds', 'code' => $articleIds === [] ? 'required' : 'too_many']]);
        }
        $added = $this->transaction(function () use ($id, $articleIds): int {
            $this->requireSelection($this->row($id, true));
            $known = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles WHERE id IN (?)', [$articleIds], [ArrayParameterType::INTEGER]));
            $errors = [];
            foreach ($articleIds as $index => $articleId) {
                if (!\in_array($articleId, $known, true)) {
                    $errors[] = ['field' => 'articleIds.' . $index, 'code' => 'not_found'];
                }
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            $added = 0;
            foreach (array_unique($articleIds) as $articleId) {
                $added += (int) $this->connection->executeStatement('INSERT IGNORE INTO s_product_streams_selection (stream_id, article_id) VALUES (?, ?)', [$id, $articleId]);
            }

            return $added;
        });
        $this->refreshPages($id, $this->pages($id), false);

        return ['added' => $added];
    }

    #[AdminRoute(path: '/product-streams/{id}/products/{articleId}', methods: ['DELETE'], name: 'product_streams.products.remove', acl: 'productstream:update', requirements: self::IDS)]
    public function removeProduct(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->requireSelection($this->row($id));
        $deleted = $this->connection->executeStatement(
            'DELETE FROM s_product_streams_selection WHERE stream_id = ? AND article_id = ?',
            [$id, (int) $request->attributes->get('articleId')]
        );
        if ($deleted === 0) {
            throw ProblemException::notFound('The article is not in this stream.');
        }
        $this->refreshPages($id, $this->pages($id), false);

        return ResponseFactory::noContent();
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
        } finally {
            $this->models->clear();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, description, type, conditions, sorting, sorting_id FROM s_product_streams WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$id]
        );

        return $row !== false ? $row : throw ProblemException::notFound('Unknown product stream.');
    }

    private function model(int $id): ProductStream
    {
        return $this->models->find(ProductStream::class, $id) ?? throw ProblemException::notFound('Unknown product stream.');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function type(array $row): string
    {
        return (int) $row['type'] === ProductStream::TYPE_SELECTION ? 'selection' : 'condition';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function requireSelection(array $row): void
    {
        if (self::type($row) !== 'selection') {
            throw new ProblemException(409, 'Conflict', 'The conditions of the stream decide which articles it has.', 'about:blank', [], null, ['code' => 'not_selection']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $conditions = $this->catalog->read($row['conditions']);
        $sortingId = $row['sorting_id'] !== null ? (int) $row['sorting_id'] : null;

        return [
            'id' => (int) $row['id'],
            'changed' => $this->fingerprint($row, $context),
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'type' => self::type($row),
            'sortingId' => $sortingId !== null && $this->sorting($sortingId) !== null ? $sortingId : null,
            'conditions' => $conditions['conditions'],
            'unsupportedConditions' => array_map(strval(...), array_keys($conditions['unsupported'])),
            'attributes' => (object) $this->attributes($id, $context),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(int $id, AdminApiContext $context): array
    {
        return $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields']);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function fingerprint(array $row, AdminApiContext $context): string
    {
        return ChangeGuard::fingerprint(array_map(static fn (mixed $value): ?string => $value !== null ? (string) $value : null, $row) + ['attributes' => $this->attributes((int) $row['id'], $context)]);
    }

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $row  stored stream, null for a new one
     *
     * @return array{fields: array{name?: string, description?: string, conditions?: string|null}, sorting: array{id: int, sortings: string}|null, attributes: array<string, mixed>}
     */
    private function check(array $body, ?array $row, string $type, AdminApiContext $context): array
    {
        $errors = [];
        foreach (array_keys(array_diff_key($body, array_flip(self::FIELDS))) as $name) {
            $errors[] = ['field' => (string) $name, 'code' => $name === 'type' ? 'readOnly' : 'unknown'];
        }
        $fields = [];
        if ($row === null || \array_key_exists('name', $body)) {
            $fields['name'] = self::name($body['name'] ?? null, $errors);
        }
        if (\array_key_exists('description', $body)) {
            $description = $body['description'] ?? '';
            if (!\is_string($description)) {
                $errors[] = ['field' => 'description', 'code' => 'type'];
            } elseif (mb_strlen($description) > self::MAX_DESCRIPTION) {
                $errors[] = ['field' => 'description', 'code' => 'length'];
            } else {
                $fields['description'] = trim($description);
            }
        }

        $sorting = null;
        if ($row === null || \array_key_exists('sortingId', $body)) {
            $sortingId = $body['sortingId'] ?? null;
            $sortings = \is_int($sortingId) ? $this->sorting($sortingId) : null;
            if (\is_int($sortingId) && $sortings !== null) {
                $sorting = ['id' => $sortingId, 'sortings' => $sortings];
            } else {
                $errors[] = ['field' => 'sortingId', 'code' => $sortingId === null ? 'required' : 'option'];
            }
        }

        if (\array_key_exists('conditions', $body) || \array_key_exists('unsupportedConditions', $body) || ($row === null && $type === 'condition')) {
            if ($type === 'selection') {
                $errors[] = ['field' => 'conditions', 'code' => 'unknown'];
            } else {
                $fields['conditions'] = $this->checkConditions($body, $row, $errors);
            }
        }

        $attributes = $this->attributeForm->validate(
            $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'],
            $body['attributes'] ?? [],
            'attributes.',
            self::ATTRIBUTE_TABLE,
            $row !== null ? (int) $row['id'] : 0,
            $context
        );
        array_push($errors, ...$attributes['errors']);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['fields' => $fields, 'sorting' => $sorting, 'attributes' => $attributes['values']];
    }

    /**
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>|null                $row
     * @param list<array{field: string, code: string}> $errors
     */
    private function checkConditions(array $body, ?array $row, array &$errors): ?string
    {
        $stored = $this->catalog->read($row['conditions'] ?? null);
        $checked = $this->catalog->check(\array_key_exists('conditions', $body) || $row === null ? $body['conditions'] ?? [] : $stored['conditions'], $stored['conditions']);
        array_push($errors, ...$checked['errors']);
        $kept = self::kept($body, $stored['unsupported'], $errors);
        if ($checked['errors'] !== []) {
            return null;
        }
        // Without a condition the stream would contain every article
        if ($checked['conditions'] === [] && $kept === []) {
            $errors[] = ['field' => 'conditions', 'code' => 'required'];

            return null;
        }
        $json = $this->catalog->toStored($checked['conditions'], $kept);
        if (\strlen((string) $json) > self::MAX_CONDITIONS_BYTES) {
            $errors[] = ['field' => 'conditions', 'code' => 'too_long'];
        }

        return $json;
    }

    /**
     * Conditions the API does not know and the client wants to keep; all of them if it does not say so.
     *
     * @param array<string, mixed>                     $body
     * @param array<string, mixed>                     $unsupported
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, mixed>
     */
    private static function kept(array $body, array $unsupported, array &$errors): array
    {
        $keys = $body['unsupportedConditions'] ?? null;
        if ($keys === null) {
            return $unsupported;
        }
        if (!\is_array($keys) || !array_is_list($keys) || array_filter($keys, static fn (mixed $key): bool => !\is_string($key) || !\array_key_exists($key, $unsupported)) !== []) {
            $errors[] = ['field' => 'unsupportedConditions', 'code' => 'option'];

            return $unsupported;
        }

        return array_intersect_key($unsupported, array_flip($keys));
    }

    /**
     * The shop shows the name without escaping it, so it must not contain HTML.
     *
     * @param list<array{field: string, code: string}> $errors
     */
    private static function name(mixed $name, array &$errors): string
    {
        $code = match (true) {
            $name === null, $name === '' => 'required',
            !\is_string($name) => 'type',
            trim($name) === '' => 'required',
            mb_strlen(trim($name)) > 255 => 'length',
            strip_tags($name) !== $name => 'html',
            default => null,
        };
        if ($code !== null) {
            $errors[] = ['field' => 'name', 'code' => $code];

            return '';
        }

        return trim((string) $name);
    }

    /**
     * Stored sorting as JSON; null if it does not exist or cannot be used for streams.
     */
    private function sorting(mixed $id): ?string
    {
        $row = \is_int($id) ? $this->connection->fetchAssociative(self::SORTINGS . ' AND id = ?', [$id]) : false;

        return $row !== false ? (string) $row['sortings'] : null;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function unserialize(mixed $json, string $class): array
    {
        $data = \is_string($json) ? json_decode($json, true) : null;

        return array_values(array_filter(
            \is_array($data) ? $this->repository->unserialize($data) : [],
            static fn (object $object): bool => $object instanceof $class
        ));
    }

    /**
     * @param array{fields: array{name?: string, description?: string, conditions?: string|null}, sorting: array{id: int, sortings: string}|null, attributes: array<string, mixed>} $data
     */
    private function save(ProductStream $stream, array $data): int
    {
        if (isset($data['fields']['name'])) {
            $stream->setName($data['fields']['name']);
        }
        if (isset($data['fields']['description'])) {
            $stream->setDescription($data['fields']['description']);
        }
        if (isset($data['fields']['conditions'])) {
            $stream->setConditions($data['fields']['conditions']);
        }
        if ($data['sorting'] !== null) {
            // The shop reads the sorting itself and uses this copy if it is deleted
            $stream->setSortingId($data['sorting']['id']);
            $stream->setSorting($data['sorting']['sortings']);
        }
        $this->models->persist($stream);
        $this->models->flush();

        return (int) $stream->getId();
    }

    /**
     * Pages of the shop that show the stream.
     *
     * @return array{categories: list<int>, emotions: list<int>, articles: list<int>}
     */
    private function pages(int $id): array
    {
        $ids = fn (string $sql): array => array_values(array_map('intval', $this->connection->fetchFirstColumn($sql, [$id])));

        return [
            'categories' => $ids('SELECT id FROM (' . CoreUsages::STREAM_CATEGORIES . ') c WHERE stream_id = ?'),
            'emotions' => $ids("SELECT DISTINCT v.emotionID FROM s_library_component_field f INNER JOIN s_emotion_element_value v ON v.fieldID = f.id WHERE f.name IN ('article_slider_stream', 'sideview_stream_selection') AND v.value = CAST(? AS CHAR)"),
            'articles' => $ids('SELECT article_id FROM s_product_streams_articles WHERE stream_id = ?'),
        ];
    }

    /**
     * Article pages show only the name of the stream and load its articles separately (cache id of the stream), so they
     * change only with it.
     *
     * @param array{categories: list<int>, emotions: list<int>, articles: list<int>} $pages
     */
    private function refreshPages(int $id, array $pages, bool $renamed): void
    {
        $this->refresh->productStream($id);
        array_map($this->refresh->category(...), $pages['categories']);
        array_map($this->refresh->emotion(...), $pages['emotions']);
        if ($renamed) {
            $this->refresh->articles($pages['articles']);
        }
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, int> by stream
     */
    private function counts(string $sql, array $ids): array
    {
        return $ids === [] ? [] : array_map('intval', $this->connection->fetchAllKeyValue($sql, [$ids], [ArrayParameterType::INTEGER]));
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function paging(mixed $page, mixed $limit): array
    {
        if (!\is_int($page) || $page < 1 || $page > 100000 || !\is_int($limit) || $limit < 1 || $limit > self::MAX_PREVIEW_LIMIT) {
            throw ProblemException::badRequest(sprintf('"page" must be a positive whole number and "limit" one from 1 to %d.', self::MAX_PREVIEW_LIMIT));
        }

        return [$page, $limit];
    }
}
