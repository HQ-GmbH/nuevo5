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

use Nuevo5\AdminApi\CustomerGroup\CustomerGroupStreamUsages;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\ProblemException;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CustomerSearchBundle\Condition\HasNewsletterRegistrationCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\IsInCustomerGroupCondition;
use Shopware\Bundle\CustomerSearchBundle\Condition\IsNotInCustomerGroupCondition;

/**
 * Reading a body with BodyFields and finding customer groups in the conditions of customer streams
 */
class CustomerGroupInputTest extends TestCase
{
    public function testFieldsAreReadAndRounded(): void
    {
        $fields = new BodyFields(['name' => '  Händler ', 'rate' => 19, 'active' => false, 'id' => 3], ['name', 'rate', 'active', 'id']);

        static::assertSame('Händler', $fields->text('name', 30));
        static::assertSame(19.0, $fields->decimal('rate', 0, 100));
        static::assertFalse($fields->flag('active'));
        static::assertSame(3, $fields->id('id'));
        static::assertSame([], $fields->errors());
        $fields->assertValid();
    }

    public function testAllErrorsAreNamed(): void
    {
        $fields = new BodyFields(['foo' => 1, 'name' => ' ', 'rate' => 19.005, 'high' => 100.1, 'low' => -1, 'text' => '7', 'flag' => 1, 'id' => 0], ['name', 'rate', 'high', 'low', 'text', 'flag', 'id', 'missing']);
        $fields->text('name', 30);
        $fields->decimal('rate', 0, 100);
        $fields->decimal('high', 0, 100);
        $fields->decimal('low', 0, 100);
        $fields->decimal('text', 0, 100);
        $fields->flag('flag');
        $fields->id('id');
        $fields->decimal('missing', 0, 100);

        static::assertSame([
            'foo' => 'unknown', 'name' => 'required', 'rate' => 'decimals', 'high' => 'max', 'low' => 'min',
            'text' => 'type', 'flag' => 'type', 'id' => 'type', 'missing' => 'required',
        ], array_column($fields->errors(), 'code', 'field'));
        $this->expectException(ProblemException::class);
        $fields->assertValid();
    }

    public function testErrorsOfRowsNameTheRow(): void
    {
        $fields = new BodyFields(['rows' => [['from' => 1], ['from' => 'x', 'foo' => 1], 'text']], ['rows']);
        $rows = $fields->rows('rows', ['from'], 10);
        static::assertCount(2, $rows);
        static::assertSame(1.0, $rows[0]->decimal('from', 0, 10));
        $rows[1]->decimal('from', 0, 10);
        static::assertSame([['field' => 'rows.1.foo', 'code' => 'unknown'], ['field' => 'rows.1.from', 'code' => 'type']], $rows[1]->errors());
        static::assertSame([['field' => 'rows.2', 'code' => 'type']], $fields->errors());

        $fields = new BodyFields(['rows' => [[], []]], ['rows']);
        static::assertSame([], $fields->rows('rows', [], 1));
        static::assertSame([['field' => 'rows', 'code' => 'too_many']], $fields->errors());
    }

    public function testGroupsInConditionsOfStreams(): void
    {
        $conditions = (string) json_encode([
            IsInCustomerGroupCondition::class => ['ids' => ['1', 2]],
            IsNotInCustomerGroupCondition::class => ['ids' => [2, 3]],
            HasNewsletterRegistrationCondition::class => ['ids' => [4]],
        ]);
        static::assertSame([1, 2, 3], CustomerGroupStreamUsages::groupIds($conditions));
        static::assertSame([], CustomerGroupStreamUsages::groupIds('no json'));
        static::assertSame([], CustomerGroupStreamUsages::groupIds(''));
    }
}
