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
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Tax\TaxRuleReader;
use Nuevo5\AdminApi\Tax\TaxRuleResolver;
use Nuevo5\Components\Datev\OssTaxRules;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Area;
use Shopware\Models\Country\Country;
use Shopware\Models\Country\State;
use Shopware\Models\Customer\Group;
use Shopware\Models\Tax\Rule;
use Shopware\Models\Tax\Tax;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rules of a tax, one by one: a rule keeps its ID when it or its tax is saved, because the suggestions for OSS refer to
 * it ({@see OssTaxRules}). Zone and country follow from the more specific condition, as the shop needs them.
 *
 * @phpstan-type Input array{name: string, rate: float, active: bool, customerGroupId: int, areaId: int|null, countryId: int|null, stateId: int|null}
 */
final class TaxRuleController
{
    private const TAX_ID = ['id' => '[1-9][0-9]{0,9}'];

    private const RULE_ID = ['id' => '[1-9][0-9]{0,9}', 'ruleId' => '[1-9][0-9]{0,9}'];

    private const FIELDS = ['name', 'rate', 'active', 'customerGroupId', 'areaId', 'countryId', 'stateId'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly TaxRuleReader $rules,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    #[AdminRoute(path: '/taxes/{id}/rules', methods: ['POST'], name: 'taxes.rules.create', acl: 'config:update', requirements: self::TAX_ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $taxId = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request) + ['active' => true];
        $id = $this->connection->transactional(function () use ($taxId, $body): int {
            $tax = $this->lockTax($taxId);
            $input = $this->input($taxId, null, $body);
            $rule = new Rule();
            $rule->setGroup($tax);
            $this->fill($rule, $input);
            $this->models->persist($rule);
            $this->models->flush();
            // An entry of a deleted suggestion must not turn a new rule with the same ID into one
            $this->connection->executeStatement('DELETE FROM ' . OssTaxRules::TABLE . ' WHERE rule_id = ?', [(int) $rule->getId()]);

            return (int) $rule->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($taxId, $id), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/taxes/{id}/rules/{ruleId}', methods: ['PUT'], name: 'taxes.rules.update', acl: 'config:update', requirements: self::RULE_ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $taxId = (int) $request->attributes->get('id');
        $id = (int) $request->attributes->get('ruleId');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($taxId, $id, $body): void {
            $this->lockTax($taxId);
            $stored = $this->load($taxId, $id);
            $body = ChangeGuard::check($stored['changed'], $body);
            $input = $this->input($taxId, $id, $body + array_intersect_key($stored, array_flip(self::FIELDS)));
            $this->fill($this->rule($id), $input);
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return $this->load($taxId, $id);
    }

    #[AdminRoute(path: '/taxes/{id}/rules/{ruleId}', methods: ['DELETE'], name: 'taxes.rules.delete', acl: 'config:update', requirements: self::RULE_ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $taxId = (int) $request->attributes->get('id');
        $id = (int) $request->attributes->get('ruleId');
        $this->connection->transactional(function () use ($taxId, $id): void {
            $tax = $this->lockTax($taxId);
            $this->load($taxId, $id);
            $rule = $this->rule($id);
            $tax->getRules()->removeElement($rule);
            $this->models->remove($rule);
            $this->models->flush();
            $this->connection->executeStatement('DELETE FROM ' . OssTaxRules::TABLE . ' WHERE rule_id = ?', [$id]);
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * Rules of a tax are changed one after another, so that two requests cannot create the same rule.
     */
    private function lockTax(int $id): Tax
    {
        $this->connection->fetchOne('SELECT id FROM s_core_tax WHERE id = ? FOR UPDATE', [$id]);

        return $this->models->find(Tax::class, $id) ?? throw ProblemException::notFound('Unknown tax.');
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $taxId, int $id): array
    {
        foreach ($this->rules->describe($taxId) as $rule) {
            if ($rule['id'] === $id) {
                return $rule;
            }
        }

        throw ProblemException::notFound('Unknown tax rule.');
    }

    private function rule(int $id): Rule
    {
        return $this->models->find(Rule::class, $id) ?? throw ProblemException::notFound('Unknown tax rule.');
    }

    /**
     * @param Input $input
     */
    private function fill(Rule $rule, array $input): void
    {
        $rule->setName($input['name']);
        $rule->setTax(number_format($input['rate'], 2, '.', ''));
        $rule->setActive($input['active']);
        // The columns exist twice in the model; for writing, the associations count
        $rule->setCustomerGroup($this->models->find(Group::class, $input['customerGroupId']) ?? throw ProblemException::notFound('Unknown customer group.'));
        $rule->setArea($input['areaId'] !== null ? $this->models->getReference(Area::class, $input['areaId']) : null);
        $rule->setCountry($input['countryId'] !== null ? $this->models->getReference(Country::class, $input['countryId']) : null);
        $rule->setState($input['stateId'] !== null ? $this->models->getReference(State::class, $input['stateId']) : null);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return Input
     */
    private function input(int $taxId, ?int $id, array $body): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $input = [
            'name' => $fields->text('name', 255),
            'rate' => $fields->decimal('rate', 0, 100),
            'active' => $fields->flag('active'),
            'customerGroupId' => (int) $fields->id('customerGroupId', true),
            'areaId' => $fields->id('areaId'),
            'countryId' => $fields->id('countryId'),
            'stateId' => $fields->id('stateId'),
        ];
        $fields->assertValid();

        if ($this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE id = ?', [$input['customerGroupId']]) === false) {
            $fields->error('customerGroupId', 'option');
        }
        if ($input['stateId'] !== null) {
            $countryId = $this->connection->fetchOne('SELECT countryID FROM s_core_countries_states WHERE id = ?', [$input['stateId']]);
            if ($countryId === false || ($input['countryId'] !== null && $input['countryId'] !== (int) $countryId)) {
                $fields->error('stateId', 'option');
            }
            $input['countryId'] = (int) $countryId ?: null;
        }
        if ($input['countryId'] !== null) {
            $country = $this->connection->fetchAssociative('SELECT areaID FROM s_core_countries WHERE id = ?', [$input['countryId']]);
            if ($country === false) {
                $fields->error('countryId', 'option');
            } else {
                $input['areaId'] = $country['areaID'] !== null ? (int) $country['areaID'] : null;
            }
        }
        if ($input['areaId'] !== null && $input['countryId'] === null
            && $this->connection->fetchOne('SELECT 1 FROM s_core_countries_areas WHERE id = ?', [$input['areaId']]) === false) {
            $fields->error('areaId', 'option');
        }
        $fields->assertValid();

        if ($input['active']) {
            foreach ($this->rules->rules($taxId) as $rule) {
                if ($rule['id'] !== $id && $rule['active'] && TaxRuleResolver::conditions($rule) === TaxRuleResolver::conditions($input)) {
                    // The shop would choose one of the two at random
                    $fields->error('countryId', 'duplicate_rule');
                    $fields->assertValid();
                }
            }
        }

        return $input;
    }
}
