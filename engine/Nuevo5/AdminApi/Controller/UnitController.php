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

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\ESIndexingBundle\BacklogProcessorInterface;
use Shopware\Bundle\ESIndexingBundle\Struct\Backlog;
use Shopware\Bundle\ESIndexingBundle\Subscriber\ORMBacklogSubscriber;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Unit;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Units of base prices, e.g. litre (docs/backend/countries-currencies.md).
 *
 * @phpstan-type Stored array{name: string, unit: string}
 */
final class UnitController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * @param Closure(): BacklogProcessorInterface $backlog
     * @param bool                                 $searchIndex  shopware.es.enabled
     * @param bool                                 $writeBacklog shopware.es.write_backlog
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
        private readonly Closure $backlog,
        private readonly bool $searchIndex,
        private readonly bool $writeBacklog,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'u.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'u.description', searchable: true),
            new ListColumn('unit', 'u.unit', searchable: true),
        ], 'name', 'u.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/units/schema', methods: ['GET'], name: 'units.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/units', methods: ['GET'], name: 'units.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('preiseinheiten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('u.id', 'u.description', 'u.unit', '(SELECT COUNT(DISTINCT d.articleID) FROM s_articles_details d WHERE d.unitID = u.id) AS article_count')
            ->from('s_core_units', 'u');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['description'],
            'unit' => (string) $row['unit'],
            'articleCount' => (int) $row['article_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/units/{id}', methods: ['GET'], name: 'units.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/units', methods: ['POST'], name: 'units.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->connection->transactional(function () use ($body): int {
            $input = $this->input(null, null, $body);
            $unit = new Unit();
            $unit->setName($input['name']);
            $unit->setUnit($input['unit']);
            $this->models->persist($unit);
            $this->models->flush();
            $this->index((int) $unit->getId(), ORMBacklogSubscriber::EVENT_UNIT_INSERTED);

            return (int) $unit->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/units/{id}', methods: ['PUT'], name: 'units.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body): void {
            $stored = $this->stored($id, true);
            $input = $this->input($id, $stored, ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored);
            $unit = $this->unit($id);
            $unit->setName($input['name']);
            $unit->setUnit($input['unit']);
            $this->models->flush();
            $this->index($id, ORMBacklogSubscriber::EVENT_UNIT_UPDATED);
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a unit that no article uses (409, code "in_use").
     */
    #[AdminRoute(path: '/units/{id}', methods: ['DELETE'], name: 'units.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $this->stored($id, true);
            $this->usageCheck->assertDeletable('unit', $id, $force, $context);
            $this->models->remove($this->unit($id));
            $this->models->flush();
            $this->index($id, ORMBacklogSubscriber::EVENT_UNIT_DELETED);
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * The ORM subscriber stores its entries at the end of the dispatch loop, which the Admin API does not run.
     *
     * @param ORMBacklogSubscriber::EVENT_UNIT_* $event
     */
    private function index(int $id, string $event): void
    {
        if ($this->searchIndex && $this->writeBacklog) {
            ($this->backlog)()->add([new Backlog($event, ['id' => $id])]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $stored = $this->stored($id);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'articleCount' => (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT articleID) FROM s_articles_details WHERE unitID = ?', [$id]),
        ];
    }

    /**
     * @return Stored
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT description, unit FROM s_core_units WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown unit.');
        }

        return ['name' => (string) $row['description'], 'unit' => (string) $row['unit']];
    }

    private function unit(int $id): Unit
    {
        $unit = $this->models->find(Unit::class, $id) ?? throw ProblemException::notFound('Unknown unit.');
        $this->models->refresh($unit);

        return $unit;
    }

    /**
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return Stored
     */
    private function input(?int $id, ?array $stored, array $body): array
    {
        $fields = new BodyFields($body, ['name', 'unit']);
        $input = ['name' => $fields->text('name', 255), 'unit' => $fields->text('unit', 255)];
        if ($input !== $stored && $this->connection->fetchOne('SELECT 1 FROM s_core_units WHERE description = ? AND unit = ? AND id <> ?', [$input['name'], $input['unit'], (int) $id]) !== false) {
            $fields->error('name', 'taken');
        }
        $fields->assertValid();

        return $input;
    }
}
