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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Reads shipping methods in the form of the API.
 *
 * @phpstan-import-type Row from CostScale
 *
 * @phpstan-type Stored array{name: string, description: string, comment: string, statusLink: string, active: bool, position: int, type: int, calculation: int, surchargeCalculation: int, taxId: int|null, shippingFreeFrom: float|null, shopId: int|null, customerGroupId: int|null, countryIds: list<int>, paymentIds: list<int>, categoryIds: list<int>, holidayIds: list<int>, bindShippingFree: int, bindInStock: int, bindLastStock: bool, timeFrom: string|null, timeTo: string|null, weekdayFrom: int|null, weekdayTo: int|null, weightFrom: float|null, weightTo: float|null, priceFrom: float|null, priceTo: float|null, costs: list<Row>, bindSql: string|null, calculationSql: string|null}
 */
class ShippingMethodDetails
{
    public const ATTRIBUTES = 's_premium_dispatch_attributes';

    public const RESOURCE = 'shipping';

    /**
     * Assignments of a shipping method: table and column by field
     */
    public const ASSIGNMENTS = [
        'countryIds' => ['s_premium_dispatch_countries', 'countryID'],
        'paymentIds' => ['s_premium_dispatch_paymentmeans', 'paymentID'],
        'categoryIds' => ['s_premium_dispatch_categories', 'categoryID'],
        'holidayIds' => ['s_premium_dispatch_holidays', 'holidayID'],
    ];

    public function __construct(private readonly Connection $connection, private readonly AttributeForm $attributes)
    {
    }

    /**
     * Own SQL is only part of the answer with the privilege "sql_rule"; without it the client learns that there is some.
     *
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context): array
    {
        $fields = $this->stored($id);
        $attributes = $this->attributeValues($id, $context);
        $mayUseSql = self::mayUseSql($context);

        return ['id' => $id] + ($mayUseSql ? [] : ['bindSql' => null, 'calculationSql' => null]) + $fields + [
            'hasBindSql' => $fields['bindSql'] !== null,
            'hasCalculationSql' => $fields['calculationSql'] !== null,
            'sqlEditable' => $mayUseSql,
            'shopMissing' => $fields['shopId'] !== null && $this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND main_id IS NULL', [$fields['shopId']]) === false,
            'customerGroupMissing' => $fields['customerGroupId'] !== null && $this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE id = ?', [$fields['customerGroupId']]) === false,
            'currency' => $this->currency(),
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($fields, $attributes),
        ];
    }

    /**
     * @return Stored
     */
    public function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_premium_dispatch WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown shipping method.');
        }
        $integer = static fn (mixed $value): ?int => $value !== null ? (int) $value : null;
        $decimal = static fn (mixed $value): ?float => $value !== null ? (float) $value : null;
        $text = static fn (mixed $value): ?string => trim((string) $value) !== '' ? (string) $value : null;
        $ids = ['countryIds' => [], 'paymentIds' => [], 'categoryIds' => [], 'holidayIds' => []];
        foreach (self::ASSIGNMENTS as $field => [$table, $column]) {
            $ids[$field] = array_map(intval(...), $this->connection->createQueryBuilder()->select($column)->from($table)->where('dispatchID = :id')->orderBy($column)->setParameter('id', $id)->executeQuery()->fetchFirstColumn());
        }

        return [
            'name' => (string) $row['name'],
            'description' => (string) $row['description'],
            'comment' => (string) $row['comment'],
            'statusLink' => (string) $row['status_link'],
            'active' => (int) $row['active'] === 1,
            'position' => (int) $row['position'],
            'type' => (int) $row['type'],
            'calculation' => (int) $row['calculation'],
            'surchargeCalculation' => (int) $row['surcharge_calculation'],
            'taxId' => (int) $row['tax_calculation'] ?: null,
            'shippingFreeFrom' => $decimal($row['shippingfree']),
            'shopId' => $integer($row['multishopID']),
            'customerGroupId' => $integer($row['customergroupID']),
            'countryIds' => $ids['countryIds'],
            'paymentIds' => $ids['paymentIds'],
            'categoryIds' => $ids['categoryIds'],
            'holidayIds' => $ids['holidayIds'],
            'bindShippingFree' => (int) $row['bind_shippingfree'],
            'bindInStock' => (int) $row['bind_instock'],
            'bindLastStock' => (int) $row['bind_laststock'] === 1,
            'timeFrom' => self::time($integer($row['bind_time_from'])),
            'timeTo' => self::time($integer($row['bind_time_to'])),
            'weekdayFrom' => $integer($row['bind_weekday_from']),
            'weekdayTo' => $integer($row['bind_weekday_to']),
            'weightFrom' => $decimal($row['bind_weight_from']),
            'weightTo' => $decimal($row['bind_weight_to']),
            'priceFrom' => $decimal($row['bind_price_from']),
            'priceTo' => $decimal($row['bind_price_to']),
            'costs' => CostScale::withEnds(array_map(static fn (array $cost): array => [
                'from' => (float) $cost['from'],
                'value' => (float) $cost['value'],
                'factor' => (float) $cost['factor'],
            ], $this->connection->fetchAllAssociative('SELECT `from`, value, factor FROM s_premium_shippingcosts WHERE dispatchID = ? ORDER BY `from`', [$id])), (int) $row['calculation']),
            'bindSql' => $text($row['bind_sql']),
            'calculationSql' => $text($row['calculation_sql']),
        ];
    }

    /**
     * Seconds of the day for the database; null stays null.
     */
    public static function seconds(?string $time): ?int
    {
        if ($time === null) {
            return null;
        }
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 3600 + $minutes * 60;
    }

    public static function mayUseSql(AdminApiContext $context): bool
    {
        return $context->isAllowed(self::RESOURCE, 'sql_rule');
    }

    /**
     * @param Stored               $fields
     * @param array<string, mixed> $attributes
     */
    public static function fingerprint(array $fields, array $attributes): string
    {
        return ChangeGuard::fingerprint($fields + ['attributes' => $attributes]);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributeValues(int $id, AdminApiContext $context): array
    {
        return $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * Currency of the costs; the shop converts them.
     */
    public function currency(): string
    {
        $code = $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1');

        return \is_string($code) ? $code : 'EUR';
    }

    private static function time(?int $seconds): ?string
    {
        // The end of the day (86400) limits nothing
        return $seconds !== null && $seconds < 86400 ? \sprintf('%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60)) : null;
    }
}
