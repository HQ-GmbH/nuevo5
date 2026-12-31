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

use Nuevo5\AdminApi\Payment\CountrySurcharges;
use Nuevo5\AdminApi\Payment\PaymentMethodInput;
use Nuevo5\AdminApi\Payment\ProductExports;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PaymentMethodInputTest extends TestCase
{
    private const STORED = [
        'name' => 'old name!', 'description' => 'Old', 'additionalDescription' => '', 'active' => true, 'position' => 1, 'esdActive' => false,
        'mobileInactive' => false, 'surcharge' => 1.23456, 'debitPercent' => 0.0, 'countryIds' => [2], 'shopIds' => [],
        'countrySurcharges' => [['iso' => 'DE', 'amount' => 5.5], ['iso' => 'x', 'amount' => null]], 'class' => 'a b', 'template' => '', 'table' => '', 'embedIFrame' => '',
    ];

    public function testKeepsWhatDidNotChange(): void
    {
        static::assertSame(['values' => [], 'errors' => []], PaymentMethodInput::check(self::STORED, self::STORED, false));
        // Also with a plugin, whose fields are only refused if they change
        static::assertSame(['values' => ['active' => false], 'errors' => []], PaymentMethodInput::check(['active' => false] + self::STORED, self::STORED, true));
        static::assertSame(
            ['name' => 'from_plugin', 'class' => 'from_plugin'],
            array_column(PaymentMethodInput::check(['name' => 'new', 'class' => 'x', 'description' => 'New'], self::STORED, true)['errors'], 'code', 'field')
        );
    }

    public function testAcceptsTheFields(): void
    {
        $body = [
            'name' => 'my_payment', 'description' => ' Mine ', 'additionalDescription' => '<p>Text</p>', 'active' => true, 'position' => 3, 'esdActive' => true,
            'mobileInactive' => true, 'surcharge' => -2, 'debitPercent' => 1.5, 'countryIds' => [3, 2, 3], 'shopIds' => [], 'countrySurcharges' => [['iso' => 'AT', 'amount' => 1]],
            'class' => 'Acme\Payment', 'template' => 'dir/file.tpl', 'table' => 's_acme', 'embedIFrame' => 'engine/page.php?x=1',
        ];
        $checked = PaymentMethodInput::check($body, null, false);
        static::assertSame([], $checked['errors']);
        $expected = ['description' => 'Mine', 'surcharge' => -2.0, 'countryIds' => [2, 3], 'countrySurcharges' => [['iso' => 'AT', 'amount' => 1.0]]] + $body;
        $values = $checked['values'];
        ksort($expected);
        ksort($values);
        static::assertSame($expected, $values);
    }

    /**
     * @param array<string, mixed>  $body
     * @param array<string, string> $errors
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, bool $creating, array $errors): void
    {
        static::assertSame($errors, array_column(PaymentMethodInput::check($body, $creating ? null : self::STORED, false)['errors'], 'code', 'field'));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string>}>
     */
    public static function invalidInput(): iterable
    {
        yield 'new without fields' => [[], true, ['description' => 'required', 'name' => 'required']];
        yield 'unknown' => [['source' => 1], false, ['source' => 'unknown']];
        yield 'types' => [['active' => 1, 'position' => '1', 'surcharge' => '1,00', 'countryIds' => ['2'], 'shopIds' => null, 'countrySurcharges' => 'DE:1'], false, [
            'active' => 'type', 'position' => 'type', 'surcharge' => 'type', 'countryIds' => 'type', 'shopIds' => 'required', 'countrySurcharges' => 'type',
        ]];
        yield 'texts' => [['description' => '', 'additionalDescription' => 'a 😀', 'name' => 'a b'], false, ['description' => 'required', 'name' => 'format', 'additionalDescription' => 'characters']];
        yield 'technical' => [['class' => 'a;b', 'template' => '../config.php', 'table' => 's_user; --', 'embedIFrame' => 'https://example.org'], false, [
            'class' => 'format', 'template' => 'format', 'table' => 'format', 'embedIFrame' => 'format',
        ]];
        yield 'surcharges' => [['countrySurcharges' => [['iso' => 'DE', 'amount' => 5.5], ['iso' => 'DE', 'amount' => 1], ['iso' => 'at', 'amount' => null], 1]], false, [
            'countrySurcharges.1.iso' => 'duplicate', 'countrySurcharges.2.amount' => 'required', 'countrySurcharges.2.iso' => 'format', 'countrySurcharges.3' => 'type',
        ]];
    }

    /**
     * @param 'class'|'template'|'table'|'embedIFrame' $name
     */
    #[DataProvider('technicalValues')]
    public function testChecksASingleTechnicalField(string $name, string $value, bool $expected): void
    {
        static::assertSame($expected, PaymentMethodInput::isAllowed($name, $value));
    }

    /**
     * @return iterable<string, array{'class'|'template'|'table'|'embedIFrame', string, bool}>
     */
    public static function technicalValues(): iterable
    {
        yield 'no table' => ['table', '', true];
        yield 'table' => ['table', 's_acme', true];
        yield 'table with a space' => ['table', 'not a table', false];
        yield 'long table' => ['table', str_repeat('a', 71), false];
        yield 'class with a file extension' => ['class', 'debit.php', true];
        yield 'class with a space' => ['class', 'not a class', false];
        yield 'template' => ['template', 'debit.tpl', true];
        yield 'template in another directory' => ['template', '../debit.tpl', false];
    }

    public function testSurchargesKeepTheirForm(): void
    {
        $stored = 'DE:5,50;AT:3;x';
        $parsed = CountrySurcharges::parse($stored);
        static::assertSame([['iso' => 'DE', 'amount' => 5.5], ['iso' => 'AT', 'amount' => 3.0], ['iso' => 'x', 'amount' => null]], $parsed);
        static::assertSame($stored, CountrySurcharges::format($parsed, $stored));
        static::assertSame('DE:5,50;AT:3.5;CH:2', CountrySurcharges::format([$parsed[0], ['iso' => 'AT', 'amount' => 3.5], ['iso' => 'CH', 'amount' => 2.0]], $stored));
        static::assertSame('', CountrySurcharges::format([], $stored));
        static::assertSame([], CountrySurcharges::parse(''));
    }

    public function testFindsPaymentMethodsInExports(): void
    {
        $template = '{$sArticle|@shippingcost:"prepayment":"de":"DHL"|escape}';
        static::assertTrue(ProductExports::names($template, 'Prepayment'));
        static::assertFalse(ProductExports::names($template, 'pay'));
        static::assertFalse(ProductExports::names($template, 'de'));
        static::assertTrue(ProductExports::names('{$a|shippingcost:5}', '5'));
        static::assertFalse(ProductExports::names($template, ''));
    }
}
