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
use Nuevo5\AdminApi\Country\ChangeConsequences;
use Nuevo5\AdminApi\Country\ReferenceRenamer;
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
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Area;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zones: groups of countries for tax rules and risk rules (docs/backend/countries-currencies.md). Tax rules refer to
 * the ID of a zone, risk rules to its name, so a new name is carried along there.
 *
 * @phpstan-type Stored array{name: string, active: bool}
 */
final class CountryAreaController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ChangeConsequences $consequences,
        private readonly ReferenceRenamer $renamer,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'a.name', searchable: true),
            new ListColumn('active', '(a.active = 1)', ListColumn::TYPE_BOOLEAN),
        ], 'name', 'a.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/country-areas/schema', methods: ['GET'], name: 'country_areas.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/country-areas', methods: ['GET'], name: 'country_areas.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('laender-zonen', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'a.id',
                'a.name',
                'a.active',
                '(SELECT COUNT(*) FROM s_core_countries c WHERE c.areaID = a.id) AS country_count',
                '(SELECT COUNT(*) FROM s_core_countries c WHERE c.areaID = a.id AND c.active = 1) AS active_country_count',
                '(SELECT COUNT(*) FROM s_core_tax_rules r WHERE r.areaID = a.id AND r.countryID IS NULL) AS tax_rule_count'
            )
            ->from('s_core_countries_areas', 'a');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
            'countryCount' => (int) $row['country_count'],
            'activeCountryCount' => (int) $row['active_country_count'],
            'taxRuleCount' => (int) $row['tax_rule_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/country-areas/{id}', methods: ['GET'], name: 'country_areas.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/country-areas', methods: ['POST'], name: 'country_areas.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request) + ['active' => true];
        $id = $this->connection->transactional(function () use ($body): int {
            $input = $this->input(null, null, $body);
            $area = new Area();
            $area->setName($input['name']);
            $area->setActive($input['active'] ? 1 : 0);
            $this->models->persist($area);
            $this->models->flush();

            return (int) $area->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * Changes a zone. If risk rules name it, a new name answers 409 (code "confirm_changes") until "confirmed" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/country-areas/{id}', methods: ['PUT'], name: 'country_areas.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $confirmed = ($body['confirmed'] ?? false) === true;
        unset($body['confirmed']);
        $this->connection->transactional(function () use ($id, $body, $confirmed): void {
            $stored = $this->stored($id, true);
            $input = $this->input($id, $stored, ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored);
            ChangeConsequences::assertConfirmed($this->consequences->zone($stored['name'], $input['name'], $stored['active'] && !$input['active']), $confirmed);
            if ($input['name'] !== $stored['name']) {
                $this->renamer->zone($stored['name'], $input['name']);
            }
            $area = $this->area($id);
            $area->setName($input['name']);
            $area->setActive($input['active'] ? 1 : 0);
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a zone without countries. A zone that is in use answers 409 (code "in_use"); ?force=1 confirms that the
     * tax rules for the whole zone are deleted as well.
     */
    #[AdminRoute(path: '/country-areas/{id}', methods: ['DELETE'], name: 'country_areas.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $this->stored($id, true);
            // The model deletes the countries of a zone with it, so this check must not be left out
            $this->usageCheck->assertDeletable('country-area', $id, $force, $context);
            $this->connection->executeStatement('DELETE FROM s_core_tax_rules WHERE areaID = ? AND countryID IS NULL', [$id]);
            // Rules of a country that still hold the old zone of that country
            $this->connection->executeStatement('UPDATE s_core_tax_rules r JOIN s_core_countries c ON c.id = r.countryID SET r.areaID = c.areaID WHERE r.areaID = ?', [$id]);
            $this->models->remove($this->area($id));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $stored = $this->stored($id);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'countries' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['countryname'], 'iso' => (string) $row['countryiso'], 'active' => (int) $row['active'] === 1],
                $this->connection->fetchAllAssociative('SELECT id, countryname, countryiso, active FROM s_core_countries WHERE areaID = ? ORDER BY active DESC, countryname, id', [$id])
            ),
            'taxRuleCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_tax_rules WHERE areaID = ? AND countryID IS NULL', [$id]),
        ];
    }

    /**
     * @return Stored
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT name, active FROM s_core_countries_areas WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown zone.');
        }

        return ['name' => (string) $row['name'], 'active' => (int) $row['active'] === 1];
    }

    private function area(int $id): Area
    {
        $area = $this->models->find(Area::class, $id) ?? throw ProblemException::notFound('Unknown zone.');
        $this->models->refresh($area);

        return $area;
    }

    /**
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return Stored
     */
    private function input(?int $id, ?array $stored, array $body): array
    {
        $fields = new BodyFields($body, ['name', 'active']);
        $input = ['name' => $fields->text('name', 255), 'active' => $fields->flag('active')];
        if ($input['name'] !== '' && $input['name'] !== ($stored['name'] ?? null)
            && $this->connection->fetchOne('SELECT 1 FROM s_core_countries_areas WHERE name = ? AND id <> ? FOR UPDATE', [$input['name'], (int) $id]) !== false) {
            $fields->error('name', 'taken');
        }
        $fields->assertValid();

        return $input;
    }
}
