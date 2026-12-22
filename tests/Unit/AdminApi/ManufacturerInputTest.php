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

use Nuevo5\AdminApi\Form\ManufacturerInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ManufacturerInputTest extends TestCase
{
    public function testValuesAreTrimmedAndEmptyOnesNull(): void
    {
        $checked = ManufacturerInput::check([
            'name' => ' Example ',
            'link' => 'https://example.org/',
            'description' => "<p>Text</p>\n",
            'metaTitle' => '   ',
            'gpsr' => ['address' => "Street 1\r\n12345 Town ", 'email' => 'https://example.org/contact', 'outsideEu' => true, 'responsibleEmail' => ''],
        ], true);

        static::assertSame([], $checked['errors']);
        static::assertSame(['name' => 'Example', 'link' => 'https://example.org/', 'description' => "<p>Text</p>\n", 'metaTitle' => null], $checked['values']);
        static::assertSame([
            'nuevo5_gpsr_address' => "Street 1\n12345 Town",
            'nuevo5_gpsr_email' => 'https://example.org/contact',
            'nuevo5_gpsr_outside_eu' => true,
            'nuevo5_gpsr_rp_email' => null,
        ], $checked['gpsr']);
    }

    /**
     * @param array<string, mixed>        $body
     * @param array{0: string, 1: string} $expected
     */
    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInput(array $body, bool $creating, array $expected): void
    {
        static::assertSame([['field' => $expected[0], 'code' => $expected[1]]], ManufacturerInput::check($body, $creating)['errors']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: bool, 2: array{0: string, 1: string}}>
     */
    public static function invalidInput(): iterable
    {
        yield 'new without name' => [[], true, ['name', 'required']];
        yield 'empty name' => [['name' => ' '], false, ['name', 'required']];
        yield 'long name' => [['name' => str_repeat('a', 101)], false, ['name', 'length']];
        yield 'long link' => [['link' => 'https://example.org/' . str_repeat('a', 90)], false, ['link', 'length']];
        yield 'script as link' => [['link' => 'javascript:alert(1)'], false, ['link', 'invalid']];
        yield 'link without scheme' => [['link' => 'www.example.org'], false, ['link', 'invalid']];
        yield 'link with markup' => [['link' => 'https://example.org/"><b>'], false, ['link', 'invalid']];
        yield 'number as text' => [['metaTitle' => 5], false, ['metaTitle', 'type']];
        yield 'unknown field' => [['changedBy' => 'x'], false, ['changedBy', 'unknown']];
        yield 'gpsr as list' => [['gpsr' => ['x']], false, ['gpsr', 'type']];
        yield 'unknown gpsr field' => [['gpsr' => ['phone' => '1']], false, ['gpsr.phone', 'unknown']];
        yield 'gpsr switch as text' => [['gpsr' => ['outsideEu' => '1']], false, ['gpsr.outsideEu', 'type']];
        yield 'no electronic address' => [['gpsr' => ['email' => 'call us']], false, ['gpsr.email', 'invalid']];
    }
}
