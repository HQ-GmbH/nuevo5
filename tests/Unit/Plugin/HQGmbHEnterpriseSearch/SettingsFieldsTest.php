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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use HQGmbHEnterpriseSearch\AdminApi\Input\SettingsFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Settings of the Enterprise Search in the Admin API: defaults, field descriptions and the limits of the Ext JS module.
 */
class SettingsFieldsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    public function testDefaultsWithoutStoredRow(): void
    {
        $values = SettingsFields::values(null);
        static::assertSame('koelnerphonetik', $values['phoneticType']);
        static::assertSame('or', $values['searchOperation']);
        static::assertTrue($values['traceAjaxSearch']);
        static::assertFalse($values['displayUnit']);
        static::assertSame(50, $values['fuzzyExpansions']);
        static::assertSame(0.0, $values['boostTopSeller']);
        static::assertCount(\count(SettingsFields::names()), $values);
    }

    public function testStoredRowIsConvertedToJsonTypes(): void
    {
        $values = SettingsFields::values(['id' => '3', 'shopId' => '1', 'fuzziness' => '2', 'replaceDefault' => '1', 'boostNew' => '2.5', 'phoneticType' => 'soundex']);
        static::assertSame(2, $values['fuzziness']);
        static::assertTrue($values['replaceDefault']);
        static::assertSame(2.5, $values['boostNew']);
        static::assertSame('soundex', $values['phoneticType']);
        static::assertArrayNotHasKey('id', $values);
        static::assertArrayNotHasKey('shopId', $values);
    }

    public function testDescriptions(): void
    {
        $fields = SettingsFields::describe(SettingsFields::values(null));
        static::assertSame(SettingsFields::names(), array_column($fields, 'name'));

        $byName = array_column($fields, null, 'name');
        static::assertSame('integer', $byName['fuzziness']['type']);
        static::assertSame(0.0, $byName['fuzziness']['min']);
        static::assertSame(2.0, $byName['fuzziness']['max']);
        static::assertSame('fuzzy', $byName['fuzziness']['group']);
        static::assertSame('select', $byName['searchOperation']['type']);
        static::assertSame(['or', 'and'], array_column($byName['searchOperation']['options'], 'value'));
        static::assertFalse($byName['replaceDefault']['inherited']);
        static::assertFalse($byName['replaceDefault']['readOnly']);
    }

    public function testValidChanges(): void
    {
        $result = SettingsFields::validate(['fuzziness' => 2, 'boostTopSeller' => 10, 'displayBlogs' => false, 'searchOperation' => 'and']);
        static::assertSame([], $result['errors']);
        static::assertSame(['fuzziness' => 2, 'boostTopSeller' => 10.0, 'displayBlogs' => false, 'searchOperation' => 'and'], $result['values']);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValues(array $values, string $field, string $code): void
    {
        $result = SettingsFields::validate($values);
        static::assertSame([['field' => $field, 'code' => $code]], $result['errors']);
        static::assertSame([], $result['values']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidValues(): iterable
    {
        // Data providers run before setUpBeforeClass().
        PluginAutoloader::register();

        yield 'unknown field' => [['shopId' => 2], 'shopId', 'unknown'];
        yield 'null' => [['fuzziness' => null], 'fuzziness', 'required'];
        yield 'above the Ext JS maximum' => [['fuzziness' => 3], 'fuzziness', 'max'];
        yield 'below the minimum' => [['fuzzyExpansions' => 0], 'fuzzyExpansions', 'min'];
        yield 'text instead of a number' => [['suggestTermCount' => '5'], 'suggestTermCount', 'type'];
        yield 'fraction for a whole number' => [['suggestTermCount' => 2.5], 'suggestTermCount', 'type'];
        yield 'number instead of yes/no' => [['displayFilter' => 1], 'displayFilter', 'type'];
        yield 'unknown option' => [['phoneticType' => 'double_metaphone'], 'phoneticType', 'option'];
        yield 'negative boost' => [['boostNew' => -1], 'boostNew', 'min'];
    }
}
