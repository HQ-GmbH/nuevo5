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

namespace Nuevo5\AdminApi\Country;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Reads the states of a country with their free text fields.
 *
 * @phpstan-type StoredState array{name: string, shortCode: string, position: int, active: bool}
 */
final class CountryStates
{
    public const ATTRIBUTE_TABLE = 's_core_countries_states_attributes';

    public function __construct(private readonly Connection $connection, private readonly AttributeForm $attributeForm)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function describe(int $countryId, AdminApiContext $context): array
    {
        $fields = $this->fields($context);
        $states = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, shortcode, position, active FROM s_core_countries_states WHERE countryID = ? ORDER BY position, name, id', [$countryId]) as $row) {
            $states[] = $this->state($row, $fields);
        }

        return $states;
    }

    /**
     * @return array<string, mixed>
     */
    public function one(int $countryId, int $id, AdminApiContext $context): array
    {
        return $this->state($this->row($countryId, $id, false), $this->fields($context));
    }

    /**
     * @return StoredState
     */
    public function stored(int $countryId, int $id): array
    {
        return self::values($this->row($countryId, $id, true));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fields(AdminApiContext $context): array
    {
        return $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];
    }

    public function countActive(int $countryId, int $without = 0): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_countries_states WHERE countryID = ? AND active = 1 AND id <> ?', [$countryId, $without]);
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function state(array $row, array $fields): array
    {
        $values = self::values($row);
        $attributes = $this->attributeForm->values(self::ATTRIBUTE_TABLE, (int) $row['id'], $fields);

        return ['id' => (int) $row['id']] + $values + [
            'attributes' => (object) $attributes,
            'changed' => ChangeGuard::fingerprint($values + ['attributes' => $attributes]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $countryId, int $id, bool $lock): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, shortcode, position, active FROM s_core_countries_states WHERE id = ? AND countryID = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $countryId]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown state.');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return StoredState
     */
    private static function values(array $row): array
    {
        return ['name' => (string) $row['name'], 'shortCode' => (string) $row['shortcode'], 'position' => (int) $row['position'], 'active' => (int) $row['active'] === 1];
    }
}
