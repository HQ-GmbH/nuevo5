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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Tax\TaxRuleResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type Rule from TaxRuleResolver
 */
class TaxRuleResolverTest extends TestCase
{
    /**
     * @param list<int> $expected
     */
    #[DataProvider('places')]
    public function testMostSpecificRuleComesFirst(array $expected, int $customerGroupId, ?int $areaId, ?int $countryId, ?int $stateId): void
    {
        $rules = [
            self::rule(1),
            self::rule(2, area: 3),
            self::rule(3, area: 3, country: 23),
            self::rule(4, area: 3, country: 23, state: 5),
            self::rule(5, area: 3, country: 23, active: false),
            self::rule(6, customerGroup: 2),
        ];

        static::assertSame($expected, array_column(TaxRuleResolver::matching($rules, $customerGroupId, $areaId, $countryId, $stateId), 'id'));
    }

    /**
     * @return iterable<string, array{0: list<int>, 1: int, 2: int|null, 3: int|null, 4: int|null}>
     */
    public static function places(): iterable
    {
        yield 'state' => [[4, 3, 2, 1], 1, 3, 23, 5];
        yield 'country' => [[3, 2, 1], 1, 3, 23, null];
        yield 'another country of the zone' => [[2, 1], 1, 3, 24, null];
        yield 'another zone' => [[1], 1, 1, 2, null];
        yield 'no country' => [[1], 1, null, null, null];
        yield 'another customer group' => [[6], 2, 3, 23, 5];
        yield 'customer group without rules' => [[], 9, 3, 23, 5];
    }

    public function testRuleForACountryWithoutItsZoneLosesAgainstTheZone(): void
    {
        $rules = [self::rule(1, country: 23), self::rule(2, area: 3)];

        static::assertSame([2, 1], array_column(TaxRuleResolver::matching($rules, 1, 3, 23, null), 'id'));
    }

    public function testIssues(): void
    {
        $rules = [
            self::rule(1, area: 3, country: 23),
            self::rule(2, area: 1, country: 24),
            self::rule(3, country: 25),
            self::rule(4, area: 3, country: 26, state: 5, stateCountry: 23),
            self::rule(5, area: 3, state: 5, stateCountry: 23),
            self::rule(6, area: 2),
            self::rule(7, area: 2),
            self::rule(8, area: 2, active: false),
            self::rule(9, area: 2, customerGroup: 2),
            // A country without a zone is complete
            self::rule(10, country: 27, countryArea: null),
        ];

        $issues = TaxRuleResolver::issues($rules);
        ksort($issues);
        static::assertSame([2 => 'never', 3 => 'incomplete', 4 => 'never', 5 => 'incomplete', 6 => 'duplicate', 7 => 'duplicate'], $issues);
    }

    /**
     * @return Rule
     */
    private static function rule(int $id, ?int $area = null, ?int $country = null, ?int $state = null, int $customerGroup = 1, bool $active = true, ?int $countryArea = 3, int $stateCountry = 23): array
    {
        return [
            'id' => $id, 'name' => 'rule ' . $id, 'rate' => 20.0, 'active' => $active, 'customerGroupId' => $customerGroup,
            'areaId' => $area, 'countryId' => $country, 'stateId' => $state,
            'countryAreaId' => $country !== null ? $countryArea : null, 'stateCountryId' => $state !== null ? $stateCountry : null,
        ];
    }
}
