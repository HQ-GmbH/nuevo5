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

use LogicException;
use Nuevo5\AdminApi\Form\FieldCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Conditions between fields. The new backend evaluates the same rules, so its test has the same cases.
 */
class FieldConditionTest extends TestCase
{
    /**
     * @return iterable<string, array{0: mixed, 1: string, 2: mixed, 3: bool}>
     */
    public static function cases(): iterable
    {
        yield 'eq' => ['smtp', 'eq', 'smtp', true];
        yield 'ne with null' => [null, 'ne', 'smtp', true];
        yield 'in' => ['mail', 'in', ['smtp', 'mail'], true];
        yield 'notEmpty with empty text' => ['', 'notEmpty', null, false];
        yield 'notEmpty with null' => [null, 'notEmpty', null, false];
        yield 'notEmpty with empty list' => [[], 'notEmpty', null, false];
        yield 'notEmpty with 0' => [0, 'notEmpty', null, true];
        yield 'notEmpty with false' => [false, 'notEmpty', null, true];
        yield '1 is not true' => [1, 'eq', true, false];
        yield 'text is not a number' => ['1', 'eq', 1, false];
        yield 'case' => ['SMTP', 'eq', 'smtp', false];
        yield 'whole decimal number' => [1.0, 'eq', 1, true];
        yield 'list never equals' => [['a'], 'eq', 'a', false];
    }

    #[DataProvider('cases')]
    public function testOperators(mixed $value, string $operator, mixed $expected, bool $visible): void
    {
        $fields = [['name' => 'a'], ['name' => 'b', 'visibleWhen' => [['field' => 'a', 'op' => $operator, 'value' => $expected]]]];
        static::assertSame(['a' => true, 'b' => $visible], FieldCondition::visibility($fields, ['a' => $value]));
    }

    public function testChainsAndRequiredFields(): void
    {
        $fields = [
            ['name' => 'c', 'required' => true, 'visibleWhen' => [['field' => 'b', 'op' => 'eq', 'value' => 'x']]],
            ['name' => 'b', 'visibleWhen' => [['field' => 'a', 'op' => 'eq', 'value' => true]]],
            ['name' => 'a'],
            ['name' => 'd', 'requiredWhen' => [['field' => 'b', 'op' => 'notEmpty']]],
        ];
        static::assertSame(['c', 'd'], FieldCondition::missing($fields, ['a' => true, 'b' => 'x', 'c' => '']));
        static::assertSame([], FieldCondition::missing($fields, ['a' => false, 'b' => 'x']), 'hidden fields are not required and do not count');
        static::assertSame(['d'], FieldCondition::missing($fields, ['a' => true, 'b' => 'y']));
    }

    /**
     * @return iterable<string, array{0: list<array<string, mixed>>}>
     */
    public static function mistakes(): iterable
    {
        $when = static fn (string $field, string $operator = 'eq', mixed $value = 1): array => [['field' => $field, 'op' => $operator, 'value' => $value]];
        yield 'unknown field' => [[['name' => 'a', 'visibleWhen' => $when('x')]]];
        yield 'unknown operator' => [[['name' => 'a'], ['name' => 'b', 'requiredWhen' => $when('a', 'gt')]]];
        yield 'list with eq' => [[['name' => 'a'], ['name' => 'b', 'visibleWhen' => $when('a', 'eq', [1])]]];
        yield 'no list with in' => [[['name' => 'a'], ['name' => 'b', 'visibleWhen' => $when('a', 'in', 1)]]];
        yield 'circle' => [[['name' => 'a', 'visibleWhen' => $when('b')], ['name' => 'b', 'visibleWhen' => $when('a')]]];
        yield 'unknown group' => [[['name' => 'a', 'group' => 'x']]];
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    #[DataProvider('mistakes')]
    public function testMistakesAreFound(array $fields): void
    {
        $this->expectException(LogicException::class);
        FieldCondition::assertValid($fields, [['name' => 'main']]);
    }
}
