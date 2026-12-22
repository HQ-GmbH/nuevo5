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

namespace Nuevo5\AdminApi\Shipping;

use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Translation\TranslationStore;

/**
 * Checks the fields of a shipping method that a client changes. Values that stay as they are stored are not checked, so
 * old shipping methods stay savable.
 *
 * @phpstan-import-type Row from CostScale
 *
 * @phpstan-type Values array{name?: string, description?: string, comment?: string, statusLink?: string, active?: bool, position?: int, type?: int, calculation?: int, surchargeCalculation?: int, taxId?: int|null, shippingFreeFrom?: float|null, shopId?: int|null, customerGroupId?: int|null, countryIds?: list<int>, paymentIds?: list<int>, categoryIds?: list<int>, holidayIds?: list<int>, bindShippingFree?: int, bindInStock?: int, bindLastStock?: bool, timeFrom?: string|null, timeTo?: string|null, weekdayFrom?: int|null, weekdayTo?: int|null, weightFrom?: float|null, weightTo?: float|null, priceFrom?: float|null, priceTo?: float|null, costs?: list<Row>, bindSql?: string|null, calculationSql?: string|null}
 */
final class ShippingMethodInput
{
    public const TYPE_STANDARD = 0;
    public const TYPE_FALLBACK = 1;

    /**
     * Own SQL, only with the privilege "sql_rule"
     */
    public const SQL = ['bindSql', 'calculationSql'];

    private const FIELDS = [
        'name', 'description', 'comment', 'statusLink', 'active', 'position', 'type', 'calculation', 'surchargeCalculation', 'taxId', 'shippingFreeFrom',
        'shopId', 'customerGroupId', 'countryIds', 'paymentIds', 'categoryIds', 'holidayIds', 'bindShippingFree', 'bindInStock', 'bindLastStock',
        'timeFrom', 'timeTo', 'weekdayFrom', 'weekdayTo', 'weightFrom', 'weightTo', 'priceFrom', 'priceTo', 'costs', ...self::SQL,
    ];

    /**
     * Highest value of the fields with a fixed list of values
     */
    private const CHOICES = ['type' => 4, 'calculation' => 3, 'surchargeCalculation' => 3, 'bindShippingFree' => 2, 'bindInStock' => 2];

    private const PAIRS = ['weight' => 'weightFrom', 'price' => 'priceFrom'];

    private const MAX_TEXT = 65535;

    private const MAX_RECORDS = 5000;

    private const MAX_AMOUNT = 9999999.0;

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored    null for a new shipping method
     * @param bool                      $mayUseSql privilege "sql_rule"
     *
     * @return array{values: Values, errors: list<array{field: string, code: string}>}
     */
    public static function check(array $body, ?array $stored, bool $mayUseSql): array
    {
        foreach ($stored ?? [] as $name => $value) {
            // The stored SQL is not in the answer without the privilege, so nothing may tell whether a guess is right
            if (\array_key_exists($name, $body) && $body[$name] === $value && ($mayUseSql || !\in_array($name, self::SQL, true))) {
                unset($body[$name]);
            }
        }
        if ($stored === null) {
            $body += ['name' => null, 'costs' => [['from' => 0, 'value' => 0, 'factor' => 0]]];
        }
        $fields = new BodyFields($body, self::FIELDS);
        $values = [];
        foreach (array_keys($body) as $name) {
            if (!$mayUseSql && \in_array($name, self::SQL, true)) {
                $fields->error($name, 'sql_privilege');
                continue;
            }
            switch ($name) {
                case 'name':
                    $values[$name] = $fields->text($name, 255);
                    break;
                case 'comment':
                    $values[$name] = $fields->optionalText($name, 255);
                    break;
                case 'description':
                case 'statusLink':
                    $values[$name] = $fields->optionalText($name, self::MAX_TEXT);
                    break;
                case 'bindSql':
                case 'calculationSql':
                    $values[$name] = $fields->optionalText($name, self::MAX_TEXT) ?: null;
                    break;
                case 'active':
                case 'bindLastStock':
                    $values[$name] = $fields->flag($name);
                    break;
                case 'position':
                    $values[$name] = $fields->integer($name, -999999, 999999);
                    break;
                case 'type':
                case 'calculation':
                case 'surchargeCalculation':
                case 'bindShippingFree':
                case 'bindInStock':
                    $values[$name] = \is_int($body[$name]) ? $body[$name] : 0;
                    if (!\is_int($body[$name]) || $body[$name] < 0 || $body[$name] > self::CHOICES[$name]) {
                        $fields->error($name, 'option');
                    }
                    break;
                case 'taxId':
                case 'shopId':
                case 'customerGroupId':
                    $values[$name] = $fields->id($name);
                    break;
                case 'shippingFreeFrom':
                    // The shop compares "free from > basket", so 0 would switch surcharges off for every basket
                    $values[$name] = $body[$name] === null ? null : $fields->decimal($name, 0.01, self::MAX_AMOUNT);
                    break;
                case 'weightFrom':
                case 'weightTo':
                    $values[$name] = $body[$name] === null ? null : $fields->decimal($name, 0.0, self::MAX_AMOUNT, 3);
                    break;
                case 'priceFrom':
                case 'priceTo':
                    $values[$name] = $body[$name] === null ? null : $fields->decimal($name, 0.0, self::MAX_AMOUNT);
                    break;
                case 'weekdayFrom':
                case 'weekdayTo':
                    $values[$name] = $body[$name] === null ? null : $fields->integer($name, 1, 7);
                    break;
                case 'timeFrom':
                case 'timeTo':
                    $values[$name] = self::time($fields, $name, $body[$name]);
                    break;
                case 'countryIds':
                case 'paymentIds':
                case 'categoryIds':
                case 'holidayIds':
                    $values[$name] = self::ids($fields, $name, $body[$name]);
                    break;
                case 'costs':
                    $calculation = \array_key_exists('calculation', $body) ? $body['calculation'] : $stored['calculation'] ?? CostScale::WEIGHT;
                    $values[$name] = CostScale::check($fields, $name, $body[$name], \is_int($calculation) ? $calculation : CostScale::WEIGHT);
                    break;
            }
        }
        foreach (['name', 'description', 'comment', 'statusLink', ...self::SQL] as $name) {
            if (isset($values[$name]) && !TranslationStore::isStorable($values[$name])) {
                $fields->error($name, 'characters');
            }
        }
        self::checkTogether($fields, $values, $values + ($stored ?? []), $mayUseSql);

        /** @var Values $checked the cases above set each field with its type */
        $checked = $values;

        return ['values' => $checked, 'errors' => $fields->errors()];
    }

    /**
     * Fields that depend on each other.
     *
     * @param array<string, mixed> $values changed fields
     * @param array<string, mixed> $result the shipping method after the change
     */
    private static function checkTogether(BodyFields $fields, array $values, array $result, bool $mayUseSql): void
    {
        foreach (self::PAIRS as $pair => $from) {
            $to = $pair . 'To';
            if ((\array_key_exists($from, $values) || \array_key_exists($to, $values)) && isset($result[$from], $result[$to]) && $result[$from] > $result[$to]) {
                $fields->error(\array_key_exists($to, $values) ? $to : $from, 'below_from');
            }
        }
        if (\array_key_exists('calculation', $values) && !\array_key_exists('costs', $values)) {
            // Kilograms do not become euros
            $fields->error('costs', 'required');
        }
        if ((\array_key_exists('calculation', $values) || \array_key_exists('calculationSql', $values)) && ($result['calculation'] ?? 0) === CostScale::CUSTOM && ($result['calculationSql'] ?? null) === null) {
            $fields->error($mayUseSql ? 'calculationSql' : 'calculation', $mayUseSql ? 'required' : 'sql_privilege');
        }
    }

    /**
     * "HH:MM"; 24:00 is the end of the day, which is the same as no end.
     */
    private static function time(BodyFields $fields, string $name, mixed $value): ?string
    {
        if ($value === null || ($name === 'timeTo' && $value === '24:00')) {
            return null;
        }
        if (!\is_string($value) || preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value) !== 1) {
            $fields->error($name, 'time');

            return null;
        }

        return $value;
    }

    /**
     * @return list<int> sorted, without duplicates
     */
    private static function ids(BodyFields $fields, string $name, mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id) || $id < 1) !== []) {
            $fields->error($name, $value === null ? 'required' : 'type');

            return [];
        }
        if (\count($value) > self::MAX_RECORDS) {
            $fields->error($name, 'too_many');

            return [];
        }
        /** @var list<int> $ids */
        $ids = array_values(array_unique($value));
        sort($ids);

        return $ids;
    }
}
