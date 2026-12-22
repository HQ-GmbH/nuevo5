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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\CustomerAddressInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Address as AddressResource;
use Shopware\Models\Customer\Address;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Throwable;

/**
 * Addresses of a customer (step C3a3, docs/BACKEND-ARCHITEKTUR.md), as the tab "Addresses" of the customer window
 * of the Ext JS backend (Shopware_Controllers_Backend_Address): list, create, change, delete, default billing and
 * shipping address, free text fields of s_user_addresses_attributes.
 *
 * Saves through the address resource of the REST API and the AddressService of the shop, which check the address
 * with the AddressValidator; default addresses cannot be deleted.
 *
 * Privileges: resource "customer", "detail" to read, "update" to create, change and delete addresses.
 */
final class CustomerAddressController
{
    public const ATTRIBUTE_TABLE = 's_user_addresses_attributes';

    public const MAX_ADDRESSES = 500;

    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'addressId' => '[1-9][0-9]{0,9}'];

    private const FLAGS = ['defaultBilling', 'defaultShipping', 'attributes'];

    /**
     * @param Closure(): AddressResource $addresses
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $addresses,
        private readonly AttributeForm $attributeForm,
        private readonly CustomerAddressInput $addressInput,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, attributes: array{fields: list<array<string, mixed>>, unsupported: list<array{name: string, label: string, reason: string}>}}
     */
    #[AdminRoute(path: '/customers/{id}/addresses', methods: ['GET'], name: 'customers.addresses.list', acl: 'customer:detail', requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $customer = $this->customer((int) $request->attributes->get('id'));
        $attributes = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.*, c.countryname AS country_name, st.name AS state_name
             FROM s_user_addresses a
             LEFT JOIN s_core_countries c ON c.id = a.country_id
             LEFT JOIN s_core_countries_states st ON st.id = a.state_id
             WHERE a.user_id = ?
             ORDER BY a.id
             LIMIT ' . self::MAX_ADDRESSES,
            [$customer['id']]
        );

        return [
            'items' => array_map(fn (array $row): array => $this->present($row, $customer, $attributes['fields']), $rows),
            'attributes' => $attributes,
        ];
    }

    #[AdminRoute(path: '/customers/{id}/addresses', methods: ['POST'], name: 'customers.addresses.create', acl: 'customer:update', requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $customer = $this->customer((int) $request->attributes->get('id'));
        $checked = $this->check(JsonBody::decode($request), null, $context);

        $params = $checked['address'] + ['customer' => $customer['id']];
        if ($checked['defaultBilling']) {
            $params['__options_set_default_billing_address'] = true;
        }
        if ($checked['defaultShipping']) {
            $params['__options_set_default_shipping_address'] = true;
        }

        $this->connection->beginTransaction();
        try {
            $address = $this->save(static fn (AddressResource $resource): Address => $resource->create($params));
            $addressId = (int) $address->getId();
            if ($checked['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $addressId, $checked['attributes']);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::json($this->load($customer['id'], $addressId, $context), 201);
    }

    /**
     * Replaces the fields of an address: fields not sent are emptied (like the form of the Ext JS backend, which
     * always sends all fields). "defaultBilling"/"defaultShipping" true make it a default address; false does not
     * remove the default, because every customer needs one.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customers/{id}/addresses/{addressId}', methods: ['PUT'], name: 'customers.addresses.update', acl: 'customer:update', requirements: self::IDS)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $customer = $this->customer((int) $request->attributes->get('id'));
        $addressId = $this->addressOf($customer['id'], (int) $request->attributes->get('addressId'));
        $checked = $this->check(JsonBody::decode($request), $addressId, $context);

        $params = $checked['address'];
        if ($checked['defaultBilling']) {
            $params['__options_set_default_billing_address'] = true;
        }
        if ($checked['defaultShipping']) {
            $params['__options_set_default_shipping_address'] = true;
        }

        $this->connection->beginTransaction();
        try {
            $this->save(static function (AddressResource $resource) use ($addressId, $params): Address {
                // The resource ignores empty values when changing an address; empty fields are set here on the
                // entity, which the resource then loads from the identity map of the entity manager
                $address = $resource->getManager()->find(Address::class, $addressId);
                if (!$address instanceof Address) {
                    throw ProblemException::notFound('Unknown address.');
                }
                $empty = array_filter(array_keys(CustomerAddressInput::TEXT_FIELDS), static fn (string $field): bool => ($params[$field] ?? '') === '');
                $address->fromArray(array_fill_keys($empty, ''));
                if ($params['state'] === null) {
                    $address->setState(null);
                }

                return $resource->update($addressId, $params);
            });
            if ($checked['attributes'] !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $addressId, $checked['attributes']);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $this->load($customer['id'], $addressId, $context);
    }

    #[AdminRoute(path: '/customers/{id}/addresses/{addressId}', methods: ['DELETE'], name: 'customers.addresses.delete', acl: 'customer:update', requirements: self::IDS)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $customer = $this->customer((int) $request->attributes->get('id'));
        $addressId = $this->addressOf($customer['id'], (int) $request->attributes->get('addressId'));
        if (\in_array($addressId, [$customer['billing'], $customer['shipping']], true)) {
            throw new ProblemException(409, 'Conflict', 'A default billing or shipping address cannot be deleted.', 'about:blank', [], null, ['code' => 'default_address']);
        }

        // Default addresses are refused above; the AddressService refuses them as well
        ($this->addresses)()->delete($addressId);

        return ResponseFactory::noContent();
    }

    /**
     * @param array<string, mixed> $body
     * @param int|null             $addressId null when creating
     *
     * @return array{address: array<string, mixed>, defaultBilling: bool, defaultShipping: bool, attributes: array<string, mixed>}
     */
    private function check(array $body, ?int $addressId, AdminApiContext $context): array
    {
        $result = $this->addressInput->check($body, '', self::FLAGS);
        $errors = $result['errors'];
        $flags = [];
        foreach (['defaultBilling', 'defaultShipping'] as $flag) {
            $value = $body[$flag] ?? false;
            if (!\is_bool($value)) {
                $errors[] = ['field' => $flag, 'code' => 'type'];
            }
            $flags[$flag] = $value === true;
        }
        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $checked = $this->attributeForm->validate($fields, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $addressId, context: $context);
            $attributes = $checked['values'];
            array_push($errors, ...$checked['errors']);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['address' => $result['address'], 'defaultBilling' => $flags['defaultBilling'], 'defaultShipping' => $flags['defaultShipping'], 'attributes' => $attributes];
    }

    /**
     * Runs the address resource and turns the checks of the AddressValidator into 422 answers.
     *
     * @param Closure(AddressResource): Address $action
     */
    private function save(Closure $action): Address
    {
        $resource = ($this->addresses)();
        try {
            return $action($resource);
        } catch (ValidationException $exception) {
            $resource->getManager()->clear();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = self::violation($violation);
            }
            throw ProblemException::invalidFields($errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]);
        }
    }

    /**
     * @return array{field: string, code: string}
     */
    private static function violation(ConstraintViolationInterface $violation): array
    {
        $field = match ($path = $violation->getPropertyPath()) {
            'country' => 'countryId',
            'state' => 'stateId',
            default => $path,
        };

        return ['field' => $field, 'code' => 'required'];
    }

    /**
     * @return array{id: int, billing: int, shipping: int}
     */
    private function customer(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, default_billing_address_id, default_shipping_address_id FROM s_user WHERE id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown customer.');
        }

        return ['id' => (int) $row['id'], 'billing' => (int) $row['default_billing_address_id'], 'shipping' => (int) $row['default_shipping_address_id']];
    }

    private function addressOf(int $customerId, int $addressId): int
    {
        if ($this->connection->fetchOne('SELECT 1 FROM s_user_addresses WHERE id = ? AND user_id = ?', [$addressId, $customerId]) === false) {
            throw ProblemException::notFound('The customer has no address with this id.');
        }

        return $addressId;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $customerId, int $addressId, AdminApiContext $context): array
    {
        $customer = $this->customer($customerId);
        $row = $this->connection->fetchAssociative(
            'SELECT a.*, c.countryname AS country_name, st.name AS state_name
             FROM s_user_addresses a
             LEFT JOIN s_core_countries c ON c.id = a.country_id
             LEFT JOIN s_core_countries_states st ON st.id = a.state_id
             WHERE a.id = ?',
            [$addressId]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown address.');
        }

        return $this->present($row, $customer, $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields']);
    }

    /**
     * @param array<string, mixed>                        $row
     * @param array{id: int, billing: int, shipping: int} $customer
     * @param list<array<string, mixed>>                  $attributeFields
     *
     * @return array<string, mixed>
     */
    private function present(array $row, array $customer, array $attributeFields): array
    {
        $text = static fn (mixed $value): string => \is_string($value) ? $value : '';
        $id = (int) $row['id'];

        return [
            'id' => $id,
            'defaultBilling' => $id === $customer['billing'],
            'defaultShipping' => $id === $customer['shipping'],
            'company' => $text($row['company']),
            'department' => $text($row['department']),
            'vatId' => $text($row['ustid']),
            'salutation' => $text($row['salutation']),
            'title' => $text($row['title']),
            'firstname' => $text($row['firstname']),
            'lastname' => $text($row['lastname']),
            'street' => $text($row['street']),
            'additionalAddressLine1' => $text($row['additional_address_line1']),
            'additionalAddressLine2' => $text($row['additional_address_line2']),
            'zipcode' => $text($row['zipcode']),
            'city' => $text($row['city']),
            'countryId' => $row['country_id'] !== null ? (int) $row['country_id'] : null,
            'country' => $row['country_name'] !== null ? (string) $row['country_name'] : null,
            'stateId' => $row['state_id'] !== null ? (int) $row['state_id'] : null,
            'state' => $row['state_name'] !== null ? (string) $row['state_name'] : null,
            'phone' => $text($row['phone']),
            // An object in JSON, also without fields
            'attributes' => (object) $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $attributeFields),
        ];
    }
}
