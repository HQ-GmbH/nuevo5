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

namespace Nuevo5\AdminApi\Article;

/**
 * Combinations of configurator options for generating variants (step C3c6, docs/BACKEND-ARCHITEKTUR.md), as the
 * Ext JS article module computes them (Shopware_Controllers_Backend_Article::prepareGeneratorData,
 * prepareVariantData, prepareVariantPrice, interpretNumberSyntax), without SQL:
 *
 * - The combinations are the cross product of the active options of the groups, ordered by the position of the
 *   groups and, within a group, of the options; the first group changes slowest. A combination is addressed by its
 *   index, so that the generation can run in steps (offset, limit) like the Ext JS module.
 * - A dependency ("Option A nicht mit Option B") excludes every combination that contains both options.
 * - A price variation ("Aufpreis") applies to every combination that contains all of its options; gross variations
 *   are converted to net with the tax rate of the article. A price never falls below 0.01.
 * - Numbers of new variants: "{mainDetail.number}.{n}" as in the Ext JS module. The pattern of "Nummern neu erzeugen"
 *   knows the commands {mainDetail.number}, {n} and {options.name}; the results of the commands are joined with a
 *   dot and spaces become "-", as there. The Ext JS module called any getter named in the pattern; here other
 *   commands are refused.
 */
final class VariantCombinations
{
    public const DEFAULT_PATTERN = '{mainDetail.number}.{n}';

    public const COMMANDS = ['mainDetail.number', 'n', 'options.name'];

    /**
     * Number of combinations; above PHP_INT_MAX the result is PHP_INT_MAX.
     *
     * @param list<list<int>> $groups option ids per group, in the order of the groups
     */
    public static function count(array $groups): int
    {
        if ($groups === []) {
            return 0;
        }
        $count = 1;
        foreach ($groups as $options) {
            if ($options === []) {
                return 0;
            }
            if ($count > intdiv(PHP_INT_MAX, \count($options))) {
                return PHP_INT_MAX;
            }
            $count *= \count($options);
        }

        return $count;
    }

    /**
     * Combination number $index (from 0): one option id per group, in the order of the groups.
     *
     * @param list<list<int>> $groups
     *
     * @return list<int>
     */
    public static function at(array $groups, int $index): array
    {
        $result = [];
        for ($group = \count($groups) - 1; $group >= 0; --$group) {
            $size = \count($groups[$group]);
            $result[$group] = $groups[$group][$index % $size];
            $index = intdiv($index, $size);
        }
        ksort($result);

        return array_values($result);
    }

    /**
     * True if a dependency excludes the combination: it contains both options of the dependency.
     *
     * @param list<int>                                   $optionIds
     * @param list<array{parentId: int, childId: int}> $dependencies
     */
    public static function excluded(array $optionIds, array $dependencies): bool
    {
        foreach ($dependencies as $dependency) {
            if (\in_array($dependency['parentId'], $optionIds, true) && \in_array($dependency['childId'], $optionIds, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Net surcharge of a combination: the sum of the price variations whose options are all in the combination.
     *
     * @param list<int>                                                         $optionIds
     * @param list<array{options: list<int>, variation: float, isGross: bool}> $variations
     */
    public static function surcharge(array $optionIds, array $variations, float $taxRate): float
    {
        $total = 0.0;
        foreach ($variations as $variation) {
            if ($variation['options'] === [] || array_diff($variation['options'], $optionIds) !== []) {
                continue;
            }
            $total += $variation['isGross'] ? $variation['variation'] / ((100 + $taxRate) / 100) : $variation['variation'];
        }

        return $total;
    }

    /**
     * Net price after a surcharge, at least 0.01 as in the Ext JS module.
     */
    public static function price(float $net, float $surcharge): float
    {
        return max($net + $surcharge, 0.01);
    }

    /**
     * The commands of a number pattern ("{mainDetail.number}.{n}" → ["mainDetail.number", "n"]), or null if the
     * pattern has no command or an unknown one.
     *
     * @return list<string>|null
     */
    public static function parsePattern(string $pattern): ?array
    {
        if (preg_match_all('/\{([^{}]*)\}/', $pattern, $matches) < 1) {
            return null;
        }
        $commands = [];
        foreach ($matches[1] as $command) {
            if (!\in_array($command, self::COMMANDS, true)) {
                return null;
            }
            $commands[] = $command;
        }

        return $commands;
    }

    /**
     * Number of a variant from the commands of a pattern.
     *
     * @param list<string> $commands
     * @param list<string> $optionNames names of the options of the variant, in the order of the groups
     */
    public static function number(array $commands, string $mainNumber, array $optionNames, int $counter): string
    {
        $parts = [];
        foreach ($commands as $command) {
            $parts[] = match ($command) {
                'n' => (string) $counter,
                'mainDetail.number' => str_replace(' ', '-', $mainNumber),
                default => str_replace(' ', '-', implode('.', $optionNames)),
            };
        }

        return implode('.', $parts);
    }

    /**
     * Key of a set of options, independent of their order, to find existing variants.
     *
     * @param iterable<int> $optionIds
     */
    public static function key(iterable $optionIds): string
    {
        $ids = [];
        foreach ($optionIds as $id) {
            $ids[] = $id;
        }
        sort($ids);

        return implode(',', $ids);
    }
}
