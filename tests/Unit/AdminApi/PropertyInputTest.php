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

use Nuevo5\AdminApi\Property\PropertyInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PropertyInputTest extends TestCase
{
    private const SET = ['name' => 'Kissen', 'position' => 4, 'comparable' => false, 'sortMode' => 3];

    public function testNewSetGetsDefaults(): void
    {
        static::assertSame(
            ['name' => 'Kissen', 'position' => null, 'comparable' => true, 'sortMode' => 0, 'groupIds' => null, 'errors' => []],
            PropertyInput::set(['name' => ' Kissen '], null)
        );
        static::assertSame([['field' => 'name', 'code' => 'required']], PropertyInput::set([], null)['errors']);
        static::assertSame([], PropertyInput::set(['name' => 'x', 'position' => null], null)['errors'], 'null: at the end');
    }

    public function testMissingFieldsKeepTheirValue(): void
    {
        static::assertSame(self::SET + ['groupIds' => null, 'errors' => []], PropertyInput::set([], self::SET));
        static::assertSame([3, 1], PropertyInput::set(['groupIds' => [3, 1]], self::SET)['groupIds']);
        static::assertSame([], PropertyInput::set(['groupIds' => []], self::SET)['groupIds']);
        static::assertSame(['name' => 'Farbe', 'filterable' => false, 'errors' => []], PropertyInput::group([], ['name' => 'Farbe', 'filterable' => false]));
        $value = ['groupId' => 5, 'value' => 'rot', 'mediaId' => 7];
        static::assertSame($value + ['errors' => []], PropertyInput::value([], $value));
        static::assertNull(PropertyInput::value(['mediaId' => null], $value)['mediaId']);
    }

    public function testSortModeOfAPluginStaysUntilItIsChanged(): void
    {
        $stored = ['sortMode' => 9] + self::SET;
        static::assertSame([], PropertyInput::set(['sortMode' => 9], $stored)['errors']);
        static::assertSame([['field' => 'sortMode', 'code' => 'option']], PropertyInput::set(['sortMode' => 2], $stored)['errors']);
    }

    /**
     * @return iterable<string, array{0: list<array{field: string, code: string}>, 1: string, 2: string}>
     */
    public static function invalid(): iterable
    {
        $set = static fn (array $body): array => PropertyInput::set($body, self::SET)['errors'];
        yield 'set unknown' => [$set(['id' => 1]), 'id', 'unknown'];
        yield 'set name' => [$set(['name' => '  ']), 'name', 'required'];
        yield 'set name type' => [$set(['name' => 5]), 'name', 'type'];
        yield 'set name long' => [$set(['name' => str_repeat('ä', 256)]), 'name', 'too_long'];
        yield 'set position' => [$set(['position' => '1']), 'position', 'type'];
        yield 'set position null' => [$set(['position' => null]), 'position', 'type'];
        yield 'set position small' => [$set(['position' => -1]), 'position', 'min'];
        yield 'set position large' => [$set(['position' => 2147483648]), 'position', 'max'];
        yield 'set comparable' => [$set(['comparable' => 1]), 'comparable', 'type'];
        yield 'set groups' => [$set(['groupIds' => 1]), 'groupIds', 'type'];
        yield 'set group' => [$set(['groupIds' => [1, '2']]), 'groupIds.1', 'type'];
        yield 'set group twice' => [$set(['groupIds' => [1, 1]]), 'groupIds.1', 'duplicate'];
        yield 'set groups many' => [$set(['groupIds' => range(1, 501)]), 'groupIds', 'too_many'];
        yield 'group filterable' => [PropertyInput::group(['name' => 'x', 'filterable' => null], null)['errors'], 'filterable', 'type'];
        yield 'value without property' => [PropertyInput::value(['value' => 'x'], null)['errors'], 'groupId', 'required'];
        yield 'value property type' => [PropertyInput::value(['value' => 'x', 'groupId' => '3'], null)['errors'], 'groupId', 'type'];
        yield 'value property fixed' => [PropertyInput::value(['groupId' => 2], ['groupId' => 1, 'value' => 'x', 'mediaId' => null])['errors'], 'groupId', 'unknown'];
        yield 'value media' => [PropertyInput::value(['value' => 'x', 'groupId' => 3, 'mediaId' => 0], null)['errors'], 'mediaId', 'type'];
        $order = static fn (array $body): array => PropertyInput::order($body, self::values())['errors'];
        yield 'order empty' => [$order([]), 'valueIds', 'required'];
        yield 'order two ways' => [$order(['sort' => 'numeric', 'valueIds' => [1, 2, 3]]), 'valueIds', 'required'];
        yield 'order unknown' => [$order(['order' => 1]), 'order', 'unknown'];
        yield 'order incomplete' => [$order(['valueIds' => [1, 2]]), 'valueIds', 'option'];
        yield 'order foreign' => [$order(['valueIds' => [1, 2, 9]]), 'valueIds', 'option'];
        yield 'order sort' => [$order(['sort' => 'random']), 'sort', 'option'];
        yield 'order move' => [$order(['move' => ['valueId' => 9, 'to' => 1]]), 'move.valueId', 'option'];
        yield 'order move type' => [$order(['move' => ['valueId' => 1]]), 'move.to', 'type'];
        yield 'order move small' => [$order(['move' => ['valueId' => 1, 'to' => 0]]), 'move.to', 'min'];
        yield 'order move large' => [$order(['move' => ['valueId' => 1, 'to' => 4]]), 'move.to', 'max'];
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('invalid')]
    public function testInvalid(array $errors, string $field, string $code): void
    {
        static::assertSame([['field' => $field, 'code' => $code]], $errors);
    }

    public function testOrder(): void
    {
        $order = static fn (array $body): array => PropertyInput::order($body, self::values())['ids'];
        static::assertSame([3, 1, 2], $order(['valueIds' => [3, 1, 2]]));
        static::assertSame([2, 3, 1], $order(['sort' => 'numeric']), '9, 9,5, 10');
        static::assertSame([2, 3, 1], $order(['sort' => 'alphanumeric']));
        static::assertSame([2, 3, 1], $order(['move' => ['valueId' => 1, 'to' => 3]]));
        static::assertSame([3, 1, 2], $order(['move' => ['valueId' => 3, 'to' => 1]]));
        static::assertSame([1, 2, 3], $order(['move' => ['valueId' => 2, 'to' => 2]]));
    }

    /**
     * @return list<array{id: int, value: string, position: int}>
     */
    private static function values(): array
    {
        return [
            ['id' => 1, 'value' => '10', 'position' => 0],
            ['id' => 2, 'value' => '9', 'position' => 1],
            ['id' => 3, 'value' => '9,5', 'position' => 2],
        ];
    }
}
