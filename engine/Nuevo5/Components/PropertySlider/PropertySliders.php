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

namespace Nuevo5\Components\PropertySlider;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Reads which properties have a slider and which number each value has. Both searches use it, so the search index needs
 * neither the settings nor the numbers and a change counts at once.
 *
 * @phpstan-import-type NumberOfValue from PropertyNumbers
 */
final class PropertySliders
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Properties with a slider among the given ones.
     *
     * @param array<int> $groupIds
     *
     * @return array<int, PropertySliderSettings> by the id of the property
     */
    public function settings(array $groupIds, ?ShopContextInterface $context = null): array
    {
        if ($groupIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, slider_unit, slider_digits, slider_step FROM s_filter_options WHERE slider = 1 AND filterable = 1 AND id IN (?)',
            [array_values(array_unique($groupIds))],
            [ArrayParameterType::INTEGER]
        );
        $units = $context !== null ? $this->translatedUnits(array_map(intval(...), array_column($rows, 'id')), $context) : [];
        $settings = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $unit = (string) $row['slider_unit'];
            $settings[$id] = new PropertySliderSettings(
                $id,
                $unit,
                // The script of the slider writes the unit as HTML
                str_replace(['<', '>'], '', $units[$id] ?? $unit),
                min(max((int) $row['slider_digits'], 0), PropertySliderSettings::MAX_DIGITS),
                (float) $row['slider_step'] > 0 ? (float) $row['slider_step'] : null
            );
        }

        return $settings;
    }

    /**
     * Numbers of all values of a property.
     *
     * @param string $unit unit of the property in the default language
     *
     * @return array<int, NumberOfValue> by the id of the value
     */
    public function numbers(int $groupId, string $unit): array
    {
        $values = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'value' => (string) $row['value'],
            'number' => $row['numeric_value'] !== null ? (float) $row['numeric_value'] : null,
        ], $this->connection->fetchAllAssociative('SELECT id, value, numeric_value FROM s_filter_values WHERE optionID = ?', [$groupId]));

        return PropertyNumbers::of($values, $unit);
    }

    /**
     * Numbers of all values of several properties, each with its own unit.
     *
     * @param list<int> $groupIds
     *
     * @return array<int, NumberOfValue> by the id of the value
     */
    public function numbersOfGroups(array $groupIds): array
    {
        $numbers = [];
        $units = $groupIds !== [] ? $this->connection->fetchAllKeyValue('SELECT id, slider_unit FROM s_filter_options WHERE id IN (?)', [$groupIds], [ArrayParameterType::INTEGER]) : [];
        foreach ($units as $groupId => $unit) {
            $numbers += $this->numbers((int) $groupId, (string) $unit);
        }

        return $numbers;
    }

    /**
     * Conditions for the chosen ranges; a property without a slider has none. Selected values (those without a number)
     * are alternatives to the range, as the values of one property are.
     *
     * @param array<int, PropertyRange> $ranges           by the id of the property
     * @param array<int, array<int>>    $selectedValueIds by the id of the property
     *
     * @return array<int, PropertyRangeCondition> by the id of the property
     */
    public function conditions(array $ranges, array $selectedValueIds): array
    {
        $conditions = [];
        // One query for all: an address can name any number of properties
        foreach ($this->settings(array_keys($ranges)) as $groupId => $settings) {
            $matching = [];
            foreach ($this->numbers($groupId, $settings->unit) as $valueId => $number) {
                if ($number['number'] !== null && $ranges[$groupId]->contains($number['number'])) {
                    $matching[] = $valueId;
                }
            }
            $conditions[$groupId] = new PropertyRangeCondition($ranges[$groupId], $matching, $selectedValueIds[$groupId] ?? []);
        }

        return $conditions;
    }

    /**
     * @param list<int> $groupIds
     *
     * @return array<int, string>
     */
    private function translatedUnits(array $groupIds, ShopContextInterface $context): array
    {
        $shop = $context->getShop();
        if ($groupIds === [] || $shop->isDefault()) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT objectkey, objectlanguage, objectdata FROM s_core_translations WHERE objecttype = 'propertyoption' AND objectkey IN (?) AND objectlanguage IN (?)",
            [$groupIds, [(string) $shop->getId(), (string) $shop->getFallbackId()]],
            [ArrayParameterType::INTEGER, ArrayParameterType::STRING]
        );
        $units = [];
        foreach ($rows as $row) {
            $data = @unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
            $unit = \is_array($data) ? ($data['sliderUnit'] ?? null) : null;
            // The language itself counts more than its fallback
            if (\is_string($unit) && $unit !== '' && ((int) $row['objectlanguage'] === $shop->getId() || !isset($units[(int) $row['objectkey']]))) {
                $units[(int) $row['objectkey']] = $unit;
            }
        }

        return $units;
    }
}
