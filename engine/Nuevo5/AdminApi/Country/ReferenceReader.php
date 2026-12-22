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

/**
 * Records that name a country, a zone or a currency by its code or name instead of its ID: risk rules and the
 * surcharges of payment methods. The database cannot follow a change there, see {@see ReferenceRenamer}.
 *
 * @phpstan-type RuleRow array{id: int, paymentId: int, payment: string, values: array<1|2, string>}
 */
final class ReferenceReader
{
    public const COUNTRY = ['LANDIS', 'LANDISNOT', 'BILLINGLANDIS', 'BILLINGLANDISNOT'];

    public const ZONE = ['ZONEIS', 'ZONEISNOT', 'BILLINGZONEIS', 'BILLINGZONEISNOT'];

    public const CURRENCY = ['CURRENCIESISOIS', 'CURRENCIESISOISNOT'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Rules that name the country with its ISO code.
     *
     * @return list<RuleRow> "values" holds the parts of the rule that match
     */
    public function countryRules(string $iso): array
    {
        return $this->rules(self::COUNTRY, static fn (string $value): bool => CodeReference::names($value, $iso));
    }

    /**
     * Rules that apply to the country with a pattern that does not name it, e.g. "A." for AT.
     *
     * @return list<RuleRow>
     */
    public function countryPatterns(string $iso): array
    {
        return $this->rules(self::COUNTRY, static fn (string $value): bool => $value !== '' && CodeReference::matches($value, $iso) && !CodeReference::names($value, $iso));
    }

    /**
     * @return list<RuleRow>
     */
    public function zoneRules(string $name): array
    {
        // The shop compares exactly, "Europa" is not "europa"
        return $name === '' ? [] : $this->rules(self::ZONE, static fn (string $value): bool => $value === $name);
    }

    /**
     * @return list<RuleRow>
     */
    public function currencyRules(string $code): array
    {
        return $code === '' ? [] : $this->rules(self::CURRENCY, static fn (string $value): bool => strcasecmp($value, $code) === 0);
    }

    /**
     * Payment methods with a surcharge for the country.
     *
     * @return list<array{id: int, name: string}>
     */
    public function surcharges(string $iso): array
    {
        $found = [];
        foreach ($this->connection->fetchAllAssociative("SELECT id, description, name, surchargestring FROM s_core_paymentmeans WHERE surchargestring <> '' ORDER BY position, id") as $row) {
            if (CodeReference::hasSurcharge((string) $row['surchargestring'], $iso)) {
                $found[] = ['id' => (int) $row['id'], 'name' => self::paymentName($row)];
            }
        }

        return $found;
    }

    /**
     * Active product exports that calculate shipping costs for the country, e.g. {$sArticle|@shippingcost:"prepayment":"de"}.
     *
     * @return list<string> names
     */
    public function productExports(string $iso): array
    {
        $names = [];
        foreach ($iso !== '' ? $this->connection->fetchAllAssociative("SELECT name, CONCAT_WS(' ', header, body, footer) AS template FROM s_export WHERE active = 1 ORDER BY name, id") : [] as $row) {
            if (CodeReference::inExport((string) $row['template'], $iso)) {
                $names[] = (string) $row['name'];
            }
        }

        return $names;
    }

    /**
     * @param list<string>           $types
     * @param callable(string): bool $matches
     *
     * @return list<RuleRow>
     */
    private function rules(array $types, callable $matches): array
    {
        $found = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.id, r.paymentID, r.rule1, r.value1, r.rule2, r.value2, p.description, p.name FROM s_core_rulesets r LEFT JOIN s_core_paymentmeans p ON p.id = r.paymentID ORDER BY r.id'
        );
        foreach ($rows as $row) {
            $values = [];
            foreach ([1, 2] as $part) {
                $value = (string) $row['value' . $part];
                if (\in_array((string) $row['rule' . $part], $types, true) && $matches($value)) {
                    $values[$part] = $value;
                }
            }
            if ($values !== []) {
                $found[] = ['id' => (int) $row['id'], 'paymentId' => (int) $row['paymentID'], 'payment' => self::paymentName($row), 'values' => $values];
            }
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function paymentName(array $row): string
    {
        return (string) (($row['description'] ?? '') !== '' ? $row['description'] : ($row['name'] ?? ''));
    }
}
