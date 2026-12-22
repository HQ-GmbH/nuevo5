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

use Nuevo5\AdminApi\Country\CodeReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CodeReferenceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool, bool, string}>
     */
    public static function patterns(): iterable
    {
        yield 'code alone' => ['AT', true, true, 'ZZ'];
        yield 'alternatives' => ['DE|AT|CH', true, true, 'DE|ZZ|CH'];
        yield 'anchored' => ['^(AT|DE)$', true, true, '^(ZZ|DE)$'];
        yield 'twice' => ['AT|AT', true, true, 'ZZ|ZZ'];
        yield 'other country' => ['DE', false, false, 'DE'];
        yield 'part of a word' => ['AUT|NATO', false, false, 'AUT|NATO'];
        yield 'pattern that does not name it' => ['A.', false, true, 'A.'];
        yield 'class of characters' => ['[AD]T', false, true, '[AD]T'];
        yield 'no valid pattern' => ['(AT', true, false, '(ZZ'];
    }

    #[DataProvider('patterns')]
    public function testPatternsOfRiskRules(string $pattern, bool $names, bool $matches, string $replaced): void
    {
        static::assertSame($names, CodeReference::names($pattern, 'AT'));
        static::assertSame($matches, CodeReference::matches($pattern, 'AT'));
        static::assertSame($replaced, CodeReference::replace($pattern, 'AT', 'ZZ'));
    }

    public function testNothingRefersToAnEmptyCode(): void
    {
        static::assertFalse(CodeReference::names('AT', ''));
        static::assertFalse(CodeReference::matches('AT', ''));
        static::assertSame('AT', CodeReference::replace('AT', '', 'ZZ'));
        static::assertFalse(CodeReference::hasSurcharge(':5', ''));
    }

    public function testTheNewCodeIsNoReplacementPattern(): void
    {
        static::assertSame('$0|DE', CodeReference::replace('AT|DE', 'AT', '$0'));
    }

    public function testSurcharges(): void
    {
        static::assertSame('DE:3;ZZ:5,50', CodeReference::moveSurcharge('DE:3;AT:5,50', 'AT', 'ZZ'));
        static::assertSame('DE:3', CodeReference::moveSurcharge('DE:3;AT:5', 'AT', null));
        static::assertSame('', CodeReference::moveSurcharge('AT:5', 'AT', null));
        static::assertSame('DE:3', CodeReference::moveSurcharge('AT:5;DE:3', 'AT', 'DE'), 'The new code keeps the surcharge it has');
        static::assertSame('DE:3', CodeReference::moveSurcharge('DE:3', 'AT', 'ZZ'));
        static::assertFalse(CodeReference::hasSurcharge('AUT:3', 'AT'));
    }

    public function testShippingCostsInProductExports(): void
    {
        foreach (['{$sArticle|@shippingcost:"prepayment":"at"}', '{$sArticle|@shippingcost:"cash":"AT":"Post"|escape:"number"}', "{\$a|shippingcost:'cash':'at'}", '{$a|shippingcost:$payment:at}'] as $template) {
            static::assertTrue(CodeReference::inExport($template, 'AT'), $template);
        }
        foreach (['{$sArticle|@shippingcost:"prepayment":"de"}', '{$sArticle|@shippingcost:"at":"de"}', '{$sArticle|@shippingcost:"cash":"aut"}', 'AT:Standard', ''] as $template) {
            static::assertFalse(CodeReference::inExport($template, 'AT'), $template);
        }
        static::assertFalse(CodeReference::inExport('shippingcost:"cash":""', ''));
    }
}
