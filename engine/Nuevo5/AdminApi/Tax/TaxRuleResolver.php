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

/**
 * Which tax rule applies: the same choice as the shop makes for a customer (TaxGateway::getAreaQuery), as a check for the
 * backend. Of the active rules of the customer group whose zone, country and state are empty or match, the most specific
 * one wins: first by zone, then by country, then by state. Without a rule the rate of the tax itself applies.
 *
 * @phpstan-type Rule array{id: int, name: string, rate: float, active: bool, customerGroupId: int, areaId: int|null, countryId: int|null, stateId: int|null, countryAreaId: int|null, stateCountryId: int|null}
 */
final class TaxRuleResolver
{
    /**
     * The zone of the country or the country of the state is a different one: the rule never applies
     */
    public const ISSUE_NEVER = 'never';

    /**
     * Zone or country is missing: the rule applies, but less specific rules win against it
     */
    public const ISSUE_INCOMPLETE = 'incomplete';

    /**
     * Another active rule has the same conditions: which one applies is up to chance
     */
    public const ISSUE_DUPLICATE = 'duplicate';

    /**
     * Active rules that match, the one that applies first.
     *
     * @param list<Rule> $rules rules of one tax
     *
     * @return list<Rule>
     */
    public static function matching(array $rules, int $customerGroupId, ?int $areaId, ?int $countryId, ?int $stateId): array
    {
        $matching = array_filter($rules, static fn (array $rule): bool => $rule['active']
            && $rule['customerGroupId'] === $customerGroupId
            && ($rule['areaId'] === null || $rule['areaId'] === $areaId)
            && ($rule['countryId'] === null || $rule['countryId'] === $countryId)
            && ($rule['stateId'] === null || $rule['stateId'] === $stateId));
        // An empty condition comes last. The ID only makes the order of equal rules stable, the shop has none for them.
        usort($matching, static fn (array $a, array $b): int => [$b['areaId'] ?? -1, $b['countryId'] ?? -1, $b['stateId'] ?? -1, $a['id']]
            <=> [$a['areaId'] ?? -1, $a['countryId'] ?? -1, $a['stateId'] ?? -1, $b['id']]);

        return $matching;
    }

    /**
     * Mistakes in the rules of a tax by ID of the rule. Inactive rules only get mistakes of their own conditions.
     *
     * @param list<Rule> $rules
     *
     * @return array<int, 'never'|'incomplete'|'duplicate'>
     */
    public static function issues(array $rules): array
    {
        $issues = [];
        $active = [];
        foreach ($rules as $rule) {
            if ($rule['active']) {
                $active[self::conditions($rule)][] = $rule['id'];
            }
        }
        foreach ($active as $ids) {
            if (\count($ids) > 1) {
                $issues += array_fill_keys($ids, self::ISSUE_DUPLICATE);
            }
        }
        foreach ($rules as $rule) {
            $missing = false;
            if ($rule['countryId'] !== null && $rule['areaId'] !== $rule['countryAreaId']) {
                if ($rule['areaId'] !== null) {
                    $issues[$rule['id']] = self::ISSUE_NEVER;
                    continue;
                }
                $missing = true;
            }
            if ($rule['stateId'] !== null && $rule['countryId'] !== $rule['stateCountryId']) {
                if ($rule['countryId'] !== null) {
                    $issues[$rule['id']] = self::ISSUE_NEVER;
                    continue;
                }
                $missing = true;
            }
            if ($missing) {
                $issues[$rule['id']] = self::ISSUE_INCOMPLETE;
            }
        }

        return $issues;
    }

    /**
     * @param array{customerGroupId: int, areaId: int|null, countryId: int|null, stateId: int|null, ...} $rule
     */
    public static function conditions(array $rule): string
    {
        return implode('-', [$rule['customerGroupId'], $rule['areaId'] ?? '', $rule['countryId'] ?? '', $rule['stateId'] ?? '']);
    }
}
