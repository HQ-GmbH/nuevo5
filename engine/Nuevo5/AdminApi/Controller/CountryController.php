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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Country\ChangeConsequences;
use Nuevo5\AdminApi\Country\CountryStates;
use Nuevo5\AdminApi\Country\ReferenceRenamer;
use Nuevo5\AdminApi\Form\AttributeForm;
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
use Nuevo5\Components\Datev\OssTaxRules;
use Nuevo5\Components\EInvoice\OrderInvoiceMapper;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Area;
use Shopware\Models\Country\Country;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Countries (docs/backend/countries-currencies.md). The states have their own endpoints
 * ({@see CountryStateController}), so that saving a country never touches them.
 *
 * Saves with Doctrine as the Ext JS backend does. Privileges of the resource "config" as for the form "Länder" there.
 *
 * @phpstan-type Stored array{name: string, isoName: string, iso: string, iso3: string, areaId: int|null, position: int, description: string, active: bool, allowShipping: bool, taxFree: bool, taxFreeUstId: bool, displayStateInRegistration: bool, forceStateInRegistration: bool}
 */
final class CountryController
{
    public const ATTRIBUTE_TABLE = 's_core_countries_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FIELDS = [
        'name', 'isoName', 'iso', 'iso3', 'areaId', 'position', 'description', 'active', 'allowShipping', 'taxFree', 'taxFreeUstId',
        'displayStateInRegistration', 'forceStateInRegistration',
    ];

    private const MAX_BATCH = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributeForm,
        private readonly CountryStates $states,
        private readonly ChangeConsequences $consequences,
        private readonly ReferenceRenamer $renamer,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'c.id', ListColumn::TYPE_INTEGER),
            new ListColumn('name', 'c.countryname', searchable: true),
            new ListColumn('isoName', 'c.countryen', searchable: true),
            new ListColumn('iso', 'c.countryiso', searchable: true),
            new ListColumn('iso3', 'c.iso3', searchable: true),
            new ListColumn('areaId', 'c.areaID', ListColumn::TYPE_INTEGER),
            new ListColumn('active', '(c.active = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('allowShipping', '(c.allow_shipping = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('taxFree', '(c.taxfree = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('taxFreeUstId', '(c.taxfree_ustid = 1)', ListColumn::TYPE_BOOLEAN),
            new ListColumn('position', 'c.position', ListColumn::TYPE_INTEGER),
        ], '-active,position,name', 'c.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/countries/schema', methods: ['GET'], name: 'countries.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/countries', methods: ['GET'], name: 'countries.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('laender', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'c.id',
                'c.countryname',
                'c.countryen',
                'c.countryiso',
                'c.iso3',
                'c.areaID',
                '(SELECT a.name FROM s_core_countries_areas a WHERE a.id = c.areaID) AS area_name',
                'c.active',
                'c.allow_shipping',
                'c.taxfree',
                'c.taxfree_ustid',
                'c.position',
                '(SELECT COUNT(*) FROM s_core_countries_states s WHERE s.countryID = c.id) AS state_count',
                '(SELECT COUNT(DISTINCT d.id) FROM s_premium_dispatch_countries dc JOIN s_premium_dispatch d ON d.id = dc.dispatchID AND d.active = 1 WHERE dc.countryID = c.id) AS dispatch_count'
            )
            ->from('s_core_countries', 'c');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['countryname'],
            'isoName' => (string) $row['countryen'],
            'iso' => (string) $row['countryiso'],
            'iso3' => (string) $row['iso3'],
            'areaId' => $row['areaID'] !== null ? (int) $row['areaID'] : null,
            'areaName' => $row['area_name'] !== null ? (string) $row['area_name'] : null,
            'active' => (int) $row['active'] === 1,
            'allowShipping' => (int) $row['allow_shipping'] === 1,
            'taxFree' => (int) $row['taxfree'] === 1,
            'taxFreeUstId' => (int) $row['taxfree_ustid'] === 1,
            'position' => (int) $row['position'],
            'stateCount' => (int) $row['state_count'],
            'shippingMethodCount' => (int) $row['dispatch_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/countries/{id}', methods: ['GET'], name: 'countries.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/countries', methods: ['POST'], name: 'countries.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $attributes = $body['attributes'] ?? [];
        unset($body['attributes']);
        $body += [
            'isoName' => '', 'position' => 0, 'description' => '', 'active' => true, 'allowShipping' => true, 'taxFree' => false, 'taxFreeUstId' => false,
            'displayStateInRegistration' => false, 'forceStateInRegistration' => false,
        ];
        $id = $this->connection->transactional(function () use ($body, $attributes, $context): int {
            [$input, $values] = $this->input(null, null, $body, $attributes, $context);
            $country = new Country();
            $country->setTaxFreeUstIdChecked(false);
            $this->fill($country, $input);
            $this->models->persist($country);
            $this->models->flush();
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, (int) $country->getId(), $values);

            return (int) $country->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * Changes a country; fields that are not sent keep their value. A new ISO code or zone answers 409 (code
     * "confirm_changes") with what it changes elsewhere, until "confirmed" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/countries/{id}', methods: ['PUT'], name: 'countries.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $confirmed = self::confirmed($body);
        unset($body['confirmed']);
        $this->connection->transactional(function () use ($id, $body, $confirmed, $context): void {
            $stored = $this->stored($id, true);
            $body = ChangeGuard::check(self::fingerprint($stored, $this->attributes($id, $context)), $body);
            $attributes = $body['attributes'] ?? [];
            unset($body['attributes']);
            [$input, $values] = $this->input($id, $stored, $body + $stored, $attributes, $context);
            ChangeConsequences::assertConfirmed([
                ...$this->consequences->countryCode($id, $stored['iso'], $input['iso']),
                ...$this->consequences->countryZone($id, $stored['areaId'], $input['areaId']),
            ], $confirmed);
            $this->save($id, $stored, $input);
            if ($values !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $values);
            }
        });
        $this->contentRefresh->everything();

        return $this->load($id, $context);
    }

    /**
     * Sets "active", "allowShipping" or the zone of several countries, all or none.
     *
     * @return array{updated: int}
     */
    #[AdminRoute(path: '/countries/batch', methods: ['POST'], name: 'countries.batch', acl: 'config:update')]
    public function batch(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $confirmed = self::confirmed($body);
        unset($body['confirmed']);
        $fields = new BodyFields($body, ['ids', 'set']);
        $ids = $body['ids'] ?? null;
        if (!\is_array($ids) || !array_is_list($ids) || $ids === [] || array_filter($ids, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $fields->error('ids', $ids === null || $ids === [] ? 'required' : 'type');
        } elseif (\count($ids) > self::MAX_BATCH) {
            $fields->error('ids', 'too_many');
        }
        $set = $body['set'] ?? null;
        if (!\is_array($set) || $set === []) {
            $fields->error('set', $set === null || $set === [] ? 'required' : 'type');
        }
        $fields->assertValid();
        \assert(\is_array($ids) && \is_array($set));
        $changes = new BodyFields($set, ['active', 'allowShipping', 'areaId'], 'set.');
        $new = [];
        foreach (['active', 'allowShipping'] as $name) {
            if (\array_key_exists($name, $set)) {
                $new[$name] = $changes->flag($name);
            }
        }
        if (\array_key_exists('areaId', $set)) {
            $new['areaId'] = $changes->id('areaId', true);
        }
        $changes->assertValid();

        $updated = $this->connection->transactional(function () use ($ids, $new, $changes, $confirmed): int {
            if (isset($new['areaId']) && !$this->areaExists($new['areaId'])) {
                $changes->error('areaId', 'option');
                $changes->assertValid();
            }
            $countries = [];
            $consequences = [];
            // In the same order everywhere, so that two requests do not wait for each other
            $ids = array_values(array_unique($ids));
            sort($ids);
            foreach ($ids as $id) {
                $stored = $this->stored($id, true);
                $input = array_replace($stored, $new);
                if ($input !== $stored) {
                    $countries[$id] = [$stored, $input];
                    array_push($consequences, ...$this->consequences->countryZone($id, $stored['areaId'], $input['areaId']));
                }
            }
            if (($new['active'] ?? true) === false && !$this->otherActive($ids)) {
                $changes->error('active', 'last_active');
                $changes->assertValid();
            }
            ChangeConsequences::assertConfirmed(ChangeConsequences::merge($consequences), $confirmed);
            foreach ($countries as $id => [$stored, $input]) {
                $this->save($id, $stored, $input);
            }

            return \count($countries);
        });
        $this->contentRefresh->everything();

        return ['updated' => $updated];
    }

    /**
     * Deletes a country with its states. A country that is in use answers 409 (code "in_use"); ?force=1 confirms that
     * its states, tax rules, surcharges and assignments to shipping and payment methods are deleted as well.
     */
    #[AdminRoute(path: '/countries/{id}', methods: ['DELETE'], name: 'countries.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $stored = $this->stored($id, true);
            if ($stored['active'] && !$this->otherActive([$id])) {
                throw new ProblemException(409, 'Conflict', 'The last active country cannot be deleted.', extensions: ['code' => 'last_active']);
            }
            $this->usageCheck->assertDeletable('country', $id, $force, $context);
            $this->renamer->dropSurcharges($stored['iso']);
            // Nothing in the database refers to the country, so what belongs to it is removed by hand
            foreach ([
                'DELETE FROM s_premium_dispatch_countries WHERE countryID = ?',
                'DELETE FROM s_core_paymentmeans_countries WHERE countryID = ?',
                'DELETE FROM s_core_tax_rules WHERE countryID = ? OR stateID IN (SELECT id FROM s_core_countries_states WHERE countryID = ?)',
                'DELETE FROM ' . OssTaxRules::TABLE . ' WHERE country_id = ?',
            ] as $sql) {
                $this->connection->executeStatement($sql, array_fill(0, substr_count($sql, '?'), $id));
            }
            // The states go with it (cascade)
            $this->models->remove($this->country($id));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function confirmed(array $body): bool
    {
        $confirmed = $body['confirmed'] ?? false;
        if (!\is_bool($confirmed)) {
            throw ProblemException::badRequest('"confirmed" must be true or false.');
        }

        return $confirmed;
    }

    /**
     * @param Stored $stored
     * @param Stored $input
     */
    private function save(int $id, array $stored, array $input): void
    {
        if ($stored['iso'] !== $input['iso'] && $stored['iso'] !== '') {
            $this->renamer->country($id, $stored['iso'], $input['iso']);
        }
        if ($stored['areaId'] !== $input['areaId'] && $input['areaId'] !== null) {
            $this->renamer->moveTaxRules($id, $input['areaId']);
        }
        $this->fill($this->country($id), $input);
        $this->models->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $stored = $this->stored($id);
        $attributes = $this->attributes($id, $context);
        $count = fn (string $sql): int => (int) $this->connection->fetchOne($sql, [$id]);

        return ['id' => $id] + $stored + [
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($stored, $attributes),
            'states' => $this->states->describe($id, $context),
            'euMember' => \in_array(strtoupper($stored['iso']), OrderInvoiceMapper::EU_COUNTRIES, true),
            'usage' => [
                // Shipping methods apply only to the countries chosen there, payment methods to all as long as none is chosen
                'shippingMethods' => $count('SELECT COUNT(DISTINCT d.id) FROM s_premium_dispatch_countries c JOIN s_premium_dispatch d ON d.id = c.dispatchID AND d.active = 1 WHERE c.countryID = ?'),
                'paymentMethods' => $count('SELECT COUNT(*) FROM s_core_paymentmeans p WHERE p.active = 1 AND (NOT EXISTS (SELECT 1 FROM s_core_paymentmeans_countries c WHERE c.paymentID = p.id) OR EXISTS (SELECT 1 FROM s_core_paymentmeans_countries c WHERE c.paymentID = p.id AND c.countryID = ?))'),
                'taxRules' => $count('SELECT COUNT(*) FROM s_core_tax_rules WHERE countryID = ?'),
            ],
        ];
    }

    /**
     * @return Stored
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_core_countries WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown country.');
        }

        return [
            'name' => (string) $row['countryname'],
            'isoName' => (string) $row['countryen'],
            'iso' => (string) $row['countryiso'],
            'iso3' => (string) $row['iso3'],
            'areaId' => $row['areaID'] !== null ? (int) $row['areaID'] : null,
            'position' => (int) $row['position'],
            'description' => (string) $row['notice'],
            'active' => (int) $row['active'] === 1,
            'allowShipping' => (int) $row['allow_shipping'] === 1,
            'taxFree' => (int) $row['taxfree'] === 1,
            'taxFreeUstId' => (int) $row['taxfree_ustid'] === 1,
            'displayStateInRegistration' => (int) $row['display_state_in_registration'] === 1,
            'forceStateInRegistration' => (int) $row['force_state_in_registration'] === 1,
        ];
    }

    private function country(int $id): Country
    {
        $country = $this->models->find(Country::class, $id) ?? throw ProblemException::notFound('Unknown country.');
        $this->models->refresh($country);

        return $country;
    }

    /**
     * @param list<int> $ids
     */
    private function otherActive(array $ids): bool
    {
        return $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_countries WHERE active = 1 AND id NOT IN (?)', [$ids], [ArrayParameterType::INTEGER]) > 0;
    }

    private function areaExists(int $id): bool
    {
        // Locked, so that the zone is not deleted at the same moment
        return $this->connection->fetchOne('SELECT 1 FROM s_core_countries_areas WHERE id = ? LOCK IN SHARE MODE', [$id]) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(int $id, AdminApiContext $context): array
    {
        return $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attributeFields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * Only new and changed values are checked for their form: shops have old countries without codes, which must stay
     * savable.
     *
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return array{0: Stored, 1: array<string, mixed>} the country and its free text fields
     */
    private function input(?int $id, ?array $stored, array $body, mixed $attributes, AdminApiContext $context): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $input = [
            'name' => $fields->text('name', 255),
            'isoName' => $fields->optionalText('isoName', 70),
            'iso' => $fields->optionalText('iso', 255),
            'iso3' => $fields->optionalText('iso3', 45),
            'areaId' => $fields->id('areaId', $stored === null || $stored['areaId'] !== null),
            'position' => $fields->integer('position', -9999999, 9999999),
            'description' => $fields->optionalText('description', 10000),
            'active' => $fields->flag('active'),
            'allowShipping' => $fields->flag('allowShipping'),
            'taxFree' => $fields->flag('taxFree'),
            'taxFreeUstId' => $fields->flag('taxFreeUstId'),
            'displayStateInRegistration' => $fields->flag('displayStateInRegistration'),
            'forceStateInRegistration' => $fields->flag('forceStateInRegistration'),
        ];
        $changed = static fn (string $name): bool => $stored === null || $stored[$name] !== $input[$name];

        foreach (['iso' => ['/^[A-Z]{2}$/D', 'countryiso'], 'iso3' => ['/^[A-Z]{3}$/D', 'iso3']] as $name => [$pattern, $column]) {
            if (!$changed($name)) {
                continue;
            }
            if ($input[$name] === '') {
                $fields->error($name, 'required');
            } elseif (preg_match($pattern, $input[$name]) !== 1) {
                $fields->error($name, 'format');
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_core_countries WHERE ' . $column . ' = ? AND id <> ? FOR UPDATE', [$input[$name], (int) $id]) !== false) {
                $fields->error($name, 'taken');
            }
        }
        if ($input['areaId'] !== null && $changed('areaId') && !$this->areaExists($input['areaId'])) {
            $fields->error('areaId', 'option');
        }
        if ($input['forceStateInRegistration'] && ($changed('forceStateInRegistration') || $changed('displayStateInRegistration'))) {
            if (!$input['displayStateInRegistration']) {
                $fields->error('forceStateInRegistration', 'needs_display');
            } elseif ($id === null || $this->states->countActive($id) === 0) {
                $fields->error('forceStateInRegistration', 'no_states');
            }
        }
        if ($stored !== null && $id !== null && $stored['active'] && !$input['active'] && !$this->otherActive([$id])) {
            $fields->error('active', 'last_active');
        }
        $checked = $this->attributeForm->validate($this->attributeFields($context), $attributes, 'attributes.', self::ATTRIBUTE_TABLE, $id, $context);
        $fields->assertValid($checked['errors']);

        return [$input, $checked['values']];
    }

    /**
     * @param Stored $input
     */
    private function fill(Country $country, array $input): void
    {
        $country->setName($input['name']);
        $country->setIsoName($input['isoName']);
        $country->setIso($input['iso']);
        $country->setIso3($input['iso3']);
        $country->setArea($input['areaId'] !== null ? $this->models->getReference(Area::class, $input['areaId']) : null);
        $country->setPosition($input['position']);
        $country->setDescription($input['description']);
        $country->setActive($input['active']);
        $country->setAllowShipping($input['allowShipping']);
        $country->setTaxFree($input['taxFree']);
        $country->setTaxFreeUstId($input['taxFreeUstId']);
        $country->setDisplayStateInRegistration($input['displayStateInRegistration']);
        $country->setForceStateInRegistration($input['forceStateInRegistration']);
    }

    /**
     * @param Stored               $stored
     * @param array<string, mixed> $attributes
     */
    private static function fingerprint(array $stored, array $attributes): string
    {
        return ChangeGuard::fingerprint($stored + ['attributes' => $attributes]);
    }
}
