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
use Nuevo5\AdminApi\Country\CountryStates;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Country;
use Shopware\Models\Country\State;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * States of a country, each saved on its own: addresses, orders and tax rules refer to the ID of a state, so saving the
 * country must never create them again.
 *
 * @phpstan-import-type StoredState from CountryStates
 */
final class CountryStateController
{
    private const FIELDS = ['name', 'shortCode', 'position', 'active'];

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const STATE_ID = self::ID + ['stateId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CountryStates $states,
        private readonly AttributeForm $attributeForm,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    #[AdminRoute(path: '/countries/{id}/states', methods: ['POST'], name: 'countries.states.create', acl: 'config:update', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $countryId = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $attributes = $body['attributes'] ?? [];
        unset($body['attributes']);
        $body += ['position' => 0, 'active' => true];
        $id = $this->connection->transactional(function () use ($countryId, $body, $attributes, $context): int {
            $country = $this->lockCountry($countryId);
            [$input, $values] = $this->input($countryId, null, null, $body, $attributes, $context);
            $state = new State();
            $state->setCountry($country);
            self::fill($state, $input);
            $this->models->persist($state);
            $this->models->flush();
            $this->attributeForm->persist(CountryStates::ATTRIBUTE_TABLE, (int) $state->getId(), $values);

            return (int) $state->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->states->one($countryId, $id, $context), 201);
    }

    /**
     * Changes a state; fields that are not sent keep their value.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/countries/{id}/states/{stateId}', methods: ['PUT'], name: 'countries.states.update', acl: 'config:update', requirements: self::STATE_ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $countryId = (int) $request->attributes->get('id');
        $id = (int) $request->attributes->get('stateId');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($countryId, $id, $body, $context): void {
            $country = $this->lockCountry($countryId);
            $stored = $this->states->stored($countryId, $id);
            $body = ChangeGuard::check($this->states->one($countryId, $id, $context)['changed'], $body);
            $attributes = $body['attributes'] ?? [];
            unset($body['attributes']);
            [$input, $values] = $this->input($countryId, $id, $stored, $body + $stored, $attributes, $context);
            if ($stored['active'] && !$input['active']) {
                $this->assertNotLast($country, $id);
            }
            self::fill($this->state($id), $input);
            $this->models->flush();
            if ($values !== []) {
                $this->attributeForm->persist(CountryStates::ATTRIBUTE_TABLE, $id, $values);
            }
        });
        $this->contentRefresh->everything();

        return $this->states->one($countryId, $id, $context);
    }

    /**
     * Deletes a state. A state that is in use answers 409 (code "in_use"); ?force=1 confirms that its tax rules are
     * deleted as well.
     */
    #[AdminRoute(path: '/countries/{id}/states/{stateId}', methods: ['DELETE'], name: 'countries.states.delete', acl: 'config:update', requirements: self::STATE_ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $countryId = (int) $request->attributes->get('id');
        $id = (int) $request->attributes->get('stateId');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($countryId, $id, $force, $context): void {
            $country = $this->lockCountry($countryId);
            if ($this->states->stored($countryId, $id)['active']) {
                $this->assertNotLast($country, $id);
            }
            $this->usageCheck->assertDeletable('country-state', $id, $force, $context);
            $this->connection->executeStatement('DELETE FROM s_core_tax_rules WHERE stateID = ?', [$id]);
            $state = $this->state($id);
            $country->getStates()->removeElement($state);
            $this->models->remove($state);
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * With "state is required" and no state to choose, nobody could enter an address in the country.
     */
    private function assertNotLast(Country $country, int $id): void
    {
        if ($country->getForceStateInRegistration() && $this->states->countActive((int) $country->getId(), $id) === 0) {
            throw new ProblemException(409, 'Conflict', 'The country requires a state, so its last active state must stay.', extensions: ['code' => 'last_state']);
        }
    }

    /**
     * States of a country are changed one after another.
     */
    private function lockCountry(int $id): Country
    {
        $this->connection->fetchOne('SELECT id FROM s_core_countries WHERE id = ? FOR UPDATE', [$id]);
        $country = $this->models->find(Country::class, $id) ?? throw ProblemException::notFound('Unknown country.');
        $this->models->refresh($country);

        return $country;
    }

    private function state(int $id): State
    {
        $state = $this->models->find(State::class, $id) ?? throw ProblemException::notFound('Unknown state.');
        $this->models->refresh($state);

        return $state;
    }

    /**
     * @param StoredState $input
     */
    private static function fill(State $state, array $input): void
    {
        $state->setName($input['name']);
        $state->setShortCode($input['shortCode']);
        $state->setPosition($input['position']);
        $state->setActive($input['active'] ? 1 : 0);
    }

    /**
     * @param StoredState|null     $stored
     * @param array<string, mixed> $body
     *
     * @return array{0: StoredState, 1: array<string, mixed>} the state and its free text fields
     */
    private function input(int $countryId, ?int $id, ?array $stored, array $body, mixed $attributes, AdminApiContext $context): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $input = [
            'name' => $fields->text('name', 255),
            'shortCode' => $fields->optionalText('shortCode', 255),
            'position' => $fields->integer('position', -9999999, 9999999),
            'active' => $fields->flag('active'),
        ];
        if ($input['shortCode'] === '' && ($stored === null || $stored['shortCode'] !== '')) {
            $fields->error('shortCode', 'required');
        } elseif ($input['shortCode'] !== '' && $input['shortCode'] !== ($stored['shortCode'] ?? null)
            && $this->connection->fetchOne('SELECT 1 FROM s_core_countries_states WHERE countryID = ? AND shortcode = ? AND id <> ?', [$countryId, $input['shortCode'], (int) $id]) !== false) {
            $fields->error('shortCode', 'taken');
        }
        $checked = $this->attributeForm->validate($this->states->fields($context), $attributes, 'attributes.', CountryStates::ATTRIBUTE_TABLE, $id, $context);
        $fields->assertValid($checked['errors']);

        return [$input, $checked['values']];
    }
}
