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

use Nuevo5\AdminApi\Voucher\VoucherInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VoucherInputTest extends TestCase
{
    public function testAcceptsTheFields(): void
    {
        $checked = VoucherInput::check([
            'description' => ' Summer ', 'mode' => 'general', 'voucherCode' => ' SUN 10 ', 'orderCode' => 'GS-1', 'numberOfUnits' => 5, 'perCustomer' => 1,
            'percental' => true, 'value' => 9.999, 'minimumCharge' => 0, 'shippingFree' => false, 'validFrom' => '2026-01-31', 'validTo' => null, 'tax' => '4',
            'manufacturerId' => null, 'strict' => true, 'articleNumbers' => [' SW1 ', 'SW1', 'SW2'], 'shopId' => 1, 'customerGroupId' => null, 'customerStreamIds' => [3, 3],
            'attributes' => ['attr1' => 'x'],
        ], true);

        static::assertSame([], $checked['errors']);
        static::assertSame(['attr1' => 'x'], $checked['attributes']);
        $expected = [
            'description' => 'Summer', 'mode' => 'general', 'voucherCode' => 'SUN 10', 'orderCode' => 'GS-1', 'numberOfUnits' => 5, 'perCustomer' => 1,
            'percental' => true, 'value' => 10.0, 'minimumCharge' => 0.0, 'shippingFree' => false, 'validFrom' => '2026-01-31', 'validTo' => null, 'tax' => '4',
            'manufacturerId' => null, 'strict' => true, 'articleNumbers' => ['SW1', 'SW2'], 'shopId' => 1, 'customerGroupId' => null, 'customerStreamIds' => [3],
        ];
        $values = $checked['values'];
        ksort($expected);
        ksort($values);
        static::assertSame($expected, $values);
        static::assertSame([], VoucherInput::check([], false)['errors']);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, bool $creating, array $errors): void
    {
        static::assertSame($errors, array_column(VoucherInput::check($body, $creating)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'new without fields' => [[], true, ['description' => 'required', 'mode' => 'required', 'orderCode' => 'required', 'value' => 'required']];
        yield 'unknown' => [['modus' => 1], false, ['modus' => 'unknown']];
        yield 'empty' => [['description' => ' ', 'orderCode' => null, 'numberOfUnits' => null, 'percental' => null, 'value' => null, 'tax' => null], false, [
            'description' => 'required', 'orderCode' => 'required', 'numberOfUnits' => 'required', 'percental' => 'required', 'value' => 'required', 'tax' => 'required',
        ]];
        yield 'types' => [['description' => 1, 'mode' => 1, 'numberOfUnits' => '5', 'percental' => 1, 'value' => '5,00', 'validTo' => '31.01.2026', 'shopId' => 0, 'articleNumbers' => 'SW1'], false, [
            'description' => 'type', 'mode' => 'option', 'numberOfUnits' => 'type', 'percental' => 'type', 'value' => 'type', 'validTo' => 'type', 'shopId' => 'type', 'articleNumbers' => 'type',
        ]];
        yield 'limits' => [['description' => str_repeat('a', 256), 'orderCode' => str_repeat('a', 101), 'numberOfUnits' => 0, 'perCustomer' => 10000000, 'value' => -1, 'minimumCharge' => 10000000], false, [
            'description' => 'length', 'orderCode' => 'length', 'numberOfUnits' => 'min', 'perCustomer' => 'max', 'value' => 'min', 'minimumCharge' => 'max',
        ]];
        yield 'no such day' => [['validFrom' => '2026-02-30'], false, ['validFrom' => 'type']];
        yield 'characters' => [['voucherCode' => 'A\\B', 'articleNumbers' => ['SW1;SW2'], 'customerStreamIds' => ['1'], 'tax' => 'x'], false, [
            'voucherCode' => 'invalid', 'tax' => 'option', 'articleNumbers' => 'type', 'customerStreamIds' => 'type',
        ]];
        yield 'too many' => [['articleNumbers' => array_fill(0, 501, 'SW1')], false, ['articleNumbers' => 'too_many']];
    }
}
