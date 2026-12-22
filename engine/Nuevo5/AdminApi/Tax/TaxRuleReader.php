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

namespace Nuevo5\AdminApi\Tax;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\Components\Datev\OssTaxRules;

/**
 * Tax rules as the backend shows them: with the names of their conditions, mistakes and whether a rule is one of the
 * suggestions for OSS ({@see OssTaxRules}).
 *
 * @phpstan-import-type Rule from TaxRuleResolver
 */
final class TaxRuleReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Rules of a tax for {@see TaxRuleResolver}.
     *
     * @return list<Rule>
     */
    public function rules(int $taxId): array
    {
        return array_map(self::rule(...), $this->rows($taxId));
    }

    /**
     * Rules of a tax in the form of the API, sorted by customer group and place.
     *
     * @return list<array<string, mixed>>
     */
    public function describe(int $taxId): array
    {
        $rows = $this->rows($taxId);
        $issues = TaxRuleResolver::issues(array_map(self::rule(...), $rows));

        return array_map(static function (array $row) use ($issues): array {
            $rule = self::rule($row);
            unset($rule['countryAreaId'], $rule['stateCountryId']);

            return $rule + [
                'customerGroup' => self::text($row['customer_group']),
                'area' => self::text($row['area']),
                'country' => self::text($row['country']),
                'state' => self::text($row['state']),
                'ossSuggestion' => (bool) $row['oss'],
                'issue' => $issues[$rule['id']] ?? null,
                'changed' => self::fingerprint($rule),
            ];
        }, $rows);
    }

    /**
     * @param array{name: string, rate: float, active: bool, customerGroupId: int, areaId: int|null, countryId: int|null, stateId: int|null, ...} $rule
     */
    public static function fingerprint(array $rule): string
    {
        return ChangeGuard::fingerprint([
            $rule['name'], $rule['rate'], $rule['active'], $rule['customerGroupId'], $rule['areaId'], $rule['countryId'], $rule['stateId'],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(int $taxId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT r.id, r.name, r.tax, r.active, r.customer_groupID, r.areaID, r.countryID, r.stateID,
                    g.description AS customer_group, a.name AS area, c.countryname AS country, c.areaID AS country_area,
                    s.name AS state, s.countryID AS state_country, o.rule_id IS NOT NULL AS oss
             FROM s_core_tax_rules r
             LEFT JOIN s_core_customergroups g ON g.id = r.customer_groupID
             LEFT JOIN s_core_countries_areas a ON a.id = r.areaID
             LEFT JOIN s_core_countries c ON c.id = r.countryID
             LEFT JOIN s_core_countries_states s ON s.id = r.stateID
             LEFT JOIN ' . OssTaxRules::TABLE . ' o ON o.rule_id = r.id AND o.country_id = r.countryID AND o.group_id = r.groupID AND o.customer_group_id = r.customer_groupID
             WHERE r.groupID = ?
             ORDER BY r.customer_groupID, c.countryname IS NOT NULL, a.name, c.countryname, s.name, r.id',
            [$taxId]
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Rule
     */
    private static function rule(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'rate' => (float) $row['tax'],
            'active' => (int) $row['active'] === 1,
            'customerGroupId' => (int) $row['customer_groupID'],
            'areaId' => self::id($row['areaID']),
            'countryId' => self::id($row['countryID']),
            'stateId' => self::id($row['stateID']),
            'countryAreaId' => self::id($row['country_area']),
            'stateCountryId' => self::id($row['state_country']),
        ];
    }

    private static function id(mixed $value): ?int
    {
        return $value !== null ? (int) $value : null;
    }

    private static function text(mixed $value): ?string
    {
        return $value !== null ? (string) $value : null;
    }
}
