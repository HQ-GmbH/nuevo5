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

use Nuevo5\AdminApi\Form\CustomerStreamConditions;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CustomerSearchBundle\Condition\AgeCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\CustomerAttributeCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\IsCustomerSinceCondition;

class CustomerStreamConditionsTest extends TestCase
{
    public function testChecksEachCondition(): void
    {
        $result = (new CustomerStreamConditions(['attr1']))->check([
            ['type' => 'age', 'operator' => 'BETWEEN', 'value' => ['min' => 18, 'max' => 30]],
            ['type' => 'isCustomerSince', 'customerSince' => '2026-02-30'],
            ['type' => 'orderedAtWeekday', 'weekdays' => ['monday', 'funday']],
            ['type' => 'hasOrderCount', 'minimumOrderCount' => 2],
            ['type' => 'hasOrderCount', 'minimumOrderCount' => 3],
            ['type' => 'Shopware\Components\Foo'],
            ['type' => 'searchTerm', 'term' => 'x', 'extra' => 1],
            ['type' => 'customerAttribute', 'field' => 'password', 'operator' => '=', 'value' => 'x'],
            ['type' => 'isInCustomerGroup', 'ids' => ['1']],
        ]);

        static::assertSame([
            ['field' => 'conditions.1.customerSince', 'code' => 'type'],
            ['field' => 'conditions.2.weekdays', 'code' => 'option'],
            ['field' => 'conditions.4.type', 'code' => 'duplicate'],
            ['field' => 'conditions.5.type', 'code' => 'option'],
            ['field' => 'conditions.6.extra', 'code' => 'unknown'],
            ['field' => 'conditions.7.field', 'code' => 'option'],
            ['field' => 'conditions.8.ids', 'code' => 'type'],
        ], $result['errors']);
        static::assertSame(['age', 'hasOrderCount'], array_column($result['conditions'], 'type'));
        static::assertSame('>=', $result['conditions'][1]['operator'], 'default operator of the condition class');
    }

    public function testStoresInTheFormatOfTheExtJsBackendAndKeepsUnknownConditions(): void
    {
        $conditions = new CustomerStreamConditions(['attr1']);
        $checked = $conditions->check([
            ['type' => 'customerAttribute', 'field' => 'ATTR1', 'operator' => 'IN', 'value' => ['a', 'b']],
            ['type' => 'hasCanceledOrders'],
        ]);
        static::assertSame([], $checked['errors']);
        $json = CustomerStreamConditions::toStored($checked['conditions'], ['Acme\VipCondition' => ['level' => 3]]);
        static::assertIsString($json);
        static::assertSame(
            [CustomerAttributeCondition::class . '|attr1', 'Shopware\Bundle\CustomerSearchBundle\Condition\HasCanceledOrdersCondition', 'Acme\VipCondition'],
            array_keys((array) json_decode($json, true))
        );
        static::assertStringContainsString('"HasCanceledOrdersCondition":{}', str_replace('Shopware\\\\Bundle\\\\CustomerSearchBundle\\\\Condition\\\\', '', $json));

        $read = $conditions->fromStored($json);
        static::assertSame($checked['conditions'], $read['conditions']);
        static::assertSame(['Acme\VipCondition' => ['level' => 3]], $read['unsupported']);
        static::assertNull(CustomerStreamConditions::toStored([]));
    }

    public function testReadsNumbersStoredAsTextAndCreatesTheConditions(): void
    {
        $read = (new CustomerStreamConditions())->fromStored((string) json_encode([
            AgeCondition::class => ['operator' => '>=', 'value' => '18'],
            IsCustomerSinceCondition::class => ['customerSince' => '2020-01-05T00:00:00', 'operator' => '<'],
        ]));
        static::assertSame([
            ['type' => 'age', 'operator' => '>=', 'value' => 18],
            ['type' => 'isCustomerSince', 'customerSince' => '2020-01-05', 'operator' => '<'],
        ], $read['conditions']);

        $objects = CustomerStreamConditions::create($read['conditions']);
        static::assertInstanceOf(AgeCondition::class, $objects[0]);
        static::assertSame(18, $objects[0]->getValue());
        static::assertInstanceOf(IsCustomerSinceCondition::class, $objects[1]);
        static::assertSame('2020-01-05', $objects[1]->getCustomerSince()->format('Y-m-d'));
    }
}
