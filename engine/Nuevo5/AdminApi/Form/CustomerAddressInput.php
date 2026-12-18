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

namespace Nuevo5\AdminApi\Form;

use Doctrine\DBAL\Connection;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;

/**
 * Checks an address of a customer sent to the Admin API (steps C3a2, C3a3) with the rules of the AddressValidator
 * of the shop: required fields depending on the basic settings, lengths of the columns of s_user_addresses,
 * salutation, country and state. Returns the values for Address::fromArray (country and state as ids).
 */
final class CustomerAddressInput
{
    /**
     * Text fields and their maximum length (columns of s_user_addresses).
     */
    public const TEXT_FIELDS = [
        'salutation' => 30, 'title' => 100, 'company' => 255, 'department' => 35, 'vatId' => 50,
        'firstname' => 50, 'lastname' => 60, 'street' => 255, 'additionalAddressLine1' => 255,
        'additionalAddressLine2' => 255, 'zipcode' => 50, 'city' => 70, 'phone' => 40,
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * @param list<string> $extraFields further keys the caller handles itself (not reported as unknown)
     *
     * @return array{address: array<string, mixed>, errors: list<array{field: string, code: string}>}
     */
    public function check(mixed $input, string $prefix, array $extraFields = []): array
    {
        $errors = [];
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            return ['address' => [], 'errors' => [['field' => rtrim($prefix, '.'), 'code' => 'type']]];
        }

        $address = [];
        $tooLong = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            if ($name === 'countryId' || $name === 'stateId' || \in_array($name, $extraFields, true)) {
                continue;
            }
            if (!isset(self::TEXT_FIELDS[$name])) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'unknown'];
                continue;
            }
            if ($value !== null && !\is_string($value)) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'type'];
                $tooLong[] = $name;
                continue;
            }
            $value = trim((string) $value);
            if (mb_strlen($value) > self::TEXT_FIELDS[$name]) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'length'];
                $tooLong[] = $name;
                continue;
            }
            $address[$name] = $value;
        }
        foreach ($this->requiredFields() as $name) {
            if (($address[$name] ?? '') === '' && !\in_array($name, $tooLong, true)) {
                $errors[] = ['field' => $prefix . $name, 'code' => 'required'];
            }
        }
        if (($address['salutation'] ?? '') !== '' && !\in_array($address['salutation'], self::salutationKeys($this->config), true)) {
            $errors[] = ['field' => $prefix . 'salutation', 'code' => 'option'];
        }

        $countryId = $input['countryId'] ?? null;
        $country = \is_int($countryId)
            ? $this->connection->fetchAssociative('SELECT id, force_state_in_registration FROM s_core_countries WHERE id = ?', [$countryId])
            : false;
        if ($country === false) {
            $errors[] = ['field' => $prefix . 'countryId', 'code' => $countryId === null ? 'required' : 'option'];
        } else {
            $address['country'] = (int) $country['id'];
            $address['state'] = null;
            $stateId = $input['stateId'] ?? null;
            if ($stateId !== null) {
                if (!\is_int($stateId) || $this->connection->fetchOne('SELECT 1 FROM s_core_countries_states WHERE id = ? AND countryID = ?', [$stateId, $country['id']]) === false) {
                    $errors[] = ['field' => $prefix . 'stateId', 'code' => 'option'];
                } else {
                    $address['state'] = $stateId;
                }
            } elseif ((int) $country['force_state_in_registration'] === 1) {
                $errors[] = ['field' => $prefix . 'stateId', 'code' => 'required'];
            }
        }

        return ['address' => $address, 'errors' => $errors];
    }

    /**
     * @return list<string>
     */
    public function requiredFields(): array
    {
        $required = ['firstname', 'lastname', 'street', 'zipcode', 'city'];
        if ($this->config->get('shopsalutationrequired')) {
            $required[] = 'salutation';
        }
        if ($this->config->get('showphonenumberfield') && $this->config->get('requirePhoneField')) {
            $required[] = 'phone';
        }
        foreach ([1, 2] as $line) {
            if ($this->config->get('showAdditionAddressLine' . $line) && $this->config->get('requireAdditionAddressLine' . $line)) {
                $required[] = 'additionalAddressLine' . $line;
            }
        }

        return $required;
    }

    /**
     * Countries with their states for address forms (customer addresses C3a2/C3a3, order addresses C3b4).
     *
     * @return list<array{id: int, name: string, active: bool, stateRequired: bool, states: list<array{id: int, name: string, active: bool}>}>
     */
    public function countries(): array
    {
        $states = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, countryID, name, active FROM s_core_countries_states ORDER BY position, name, id') as $row) {
            $states[(int) $row['countryID']][] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'active' => (int) $row['active'] === 1];
        }

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'active' => (int) $row['active'] === 1,
                'stateRequired' => (int) $row['force_state_in_registration'] === 1,
                'states' => $states[(int) $row['id']] ?? [],
            ],
            $this->connection->fetchAllAssociative('SELECT id, countryname AS name, active, force_state_in_registration FROM s_core_countries ORDER BY active DESC, position, countryname, id')
        );
    }

    /**
     * Salutations with their labels from the snippet namespace "frontend/salutation" (locale set by the caller).
     *
     * @return list<array{value: string, label: string}>
     */
    public function salutations(Shopware_Components_Snippet_Manager $snippets): array
    {
        $namespace = $snippets->getNamespace('frontend/salutation');
        $salutations = [];
        foreach (self::salutationKeys($this->config) as $key) {
            $label = $namespace->get($key);
            $salutations[] = ['value' => $key, 'label' => \is_string($label) && $label !== '' ? $label : $key];
        }

        return $salutations;
    }

    /**
     * Address settings of the basic settings, as the forms need them.
     *
     * @return array<string, bool>
     */
    public function settings(): array
    {
        return [
            'salutationRequired' => (bool) $this->config->get('shopsalutationrequired'),
            'showPhone' => (bool) $this->config->get('showphonenumberfield'),
            'phoneRequired' => (bool) $this->config->get('showphonenumberfield') && (bool) $this->config->get('requirePhoneField'),
            'showAdditionalAddressLine1' => (bool) $this->config->get('showAdditionAddressLine1'),
            'additionalAddressLine1Required' => (bool) $this->config->get('showAdditionAddressLine1') && (bool) $this->config->get('requireAdditionAddressLine1'),
            'showAdditionalAddressLine2' => (bool) $this->config->get('showAdditionAddressLine2'),
            'additionalAddressLine2Required' => (bool) $this->config->get('showAdditionAddressLine2') && (bool) $this->config->get('requireAdditionAddressLine2'),
        ];
    }

    /**
     * Salutations of the basic setting "shopsalutations".
     *
     * @return list<string>
     */
    public static function salutationKeys(Shopware_Components_Config $config): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $config->get('shopsalutations'))), static fn (string $key): bool => $key !== ''));
    }
}
