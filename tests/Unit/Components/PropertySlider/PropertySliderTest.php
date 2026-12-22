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

namespace Shopware\Tests\Unit\Components\PropertySlider;

use Nuevo5\Components\PropertySlider\PropertyNumbers;
use Nuevo5\Components\PropertySlider\PropertyRange;
use Nuevo5\Components\PropertySlider\PropertyRangeCondition;
use Nuevo5\Components\PropertySlider\PropertyRangeFacetResult;
use Nuevo5\Components\PropertySlider\PropertySliderSettings;
use ONGR\ElasticsearchDSL\Search;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\FacetResult\ValueListItem;
use Shopware\Bundle\SearchBundleES\ConditionHandler\PropertyConditionHandler;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Slider for properties (docs/backend/properties.md): numbers of the values, steps, parameters of the address.
 */
class PropertySliderTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string, 2: float|null, 3?: string|null, 4?: float|null}>
     */
    public static function texts(): iterable
    {
        yield 'whole number' => ['12', '', 12.0];
        yield 'zero' => ['0', '', 0.0];
        yield 'comma' => ['12,5 cm', 'cm', 12.5];
        yield 'point, unit attached' => ['12.5cm', 'cm', 12.5];
        yield 'case and point of the unit' => ['5 KG.', 'kg', 5.0];
        yield 'negative' => ['-5 °C', '°C', -5.0];
        yield 'minus sign' => ["\u{2212}5", '', -5.0];
        yield 'both separators, German' => ['1.234,56 €', '€', 1234.56];
        yield 'both separators, English' => ['1,234.56 €', '€', 1234.56];
        yield 'several thousands' => ['1.234.567', '', 1234567.0];
        yield 'blank as separator' => ["1\u{00A0}500 W", 'W', 1500.0];
        yield 'three decimals after zero' => ['0,125 l', 'l', 0.125];
        yield 'square metres' => ['3 m²', 'm2', 3.0];
        yield 'inch' => ['27 Zoll', '"', 27.0];
        yield 'unit only in the text' => ['12 cm', '', 12.0];
        yield 'unit only at the property' => ['12', 'cm', 12.0];
        yield 'thousands or decimals' => ['1.500 W', 'W', null, 'ambiguous', 1500.0];
        yield 'decimals or thousands' => ['1,250', '', null, 'ambiguous', 1.25];
        yield 'convertible unit' => ['2 m', 'cm', null, 'unit', 200.0];
        yield 'other unit' => ['2 kg', 'cm', null, 'unit', null];
        yield 'milli is not mega' => ['5 mW', 'MW', null, 'unit', null];
        yield 'mega' => ['5 MW', 'MW', 5.0];
        yield 'capitals without another meaning' => ['5 MM', 'mm', 5.0];
        yield 'range' => ['10-20 cm', 'cm', null, 'none'];
        yield 'range with dash and blanks' => ['10 – 20 cm', 'cm', null, 'none'];
        yield 'fraction' => ['1/2 Zoll', '"', null, 'none'];
        yield 'mixed fraction' => ['1 1/2"', '"', null, 'none'];
        yield 'fraction sign' => ['1 ½ "', '"', null, 'none'];
        yield 'dimensions' => ['10 x 20', '', null, 'none'];
        yield 'text before the number' => ['M8', '', null, 'none'];
        yield 'approximately' => ['ca. 10 cm', 'cm', null, 'none'];
        yield 'text' => ['rot', '', null, 'none'];
        yield 'empty' => ['', '', null, 'none'];
        yield 'broken number' => ['1.2.3', '', null, 'none'];
        yield 'invalid UTF-8' => ["5 \xFF", '', null, 'none'];
        yield 'too large' => ['9999999999999', '', null, 'none'];
    }

    #[DataProvider('texts')]
    public function testNumberOfAText(string $text, string $unit, ?float $number, ?string $reason = null, ?float $suggestion = null): void
    {
        static::assertSame(
            ['number' => $number, 'source' => $number !== null ? 'text' : null, 'reason' => $reason, 'suggestion' => $suggestion],
            PropertyNumbers::of([['id' => 7, 'value' => $text, 'number' => null]], $unit)[7]
        );
    }

    public function testMixedUnitsAndNumbersEnteredByHand(): void
    {
        $values = [
            ['id' => 1, 'value' => '10 cm', 'number' => null],
            ['id' => 2, 'value' => '2 m', 'number' => null],
            ['id' => 3, 'value' => '5', 'number' => null],
        ];
        $numbers = PropertyNumbers::of($values, '');
        static::assertSame(['unit', 'unit', null], array_column($numbers, 'reason'), '10 and 2 cannot be compared');

        $values[1]['number'] = 200.0;
        $numbers = PropertyNumbers::of($values, '');
        static::assertSame([10.0, 200.0, 5.0], array_column($numbers, 'number'));
        static::assertSame(['text', 'manual', 'text'], array_column($numbers, 'source'));
    }

    /**
     * @return iterable<string, array{0: float|null, 1: int, 2: float, 3: float, 4: array{min: float, max: float, step: float}}>
     */
    public static function ranges(): iterable
    {
        yield 'small' => [null, 0, 3.0, 9.0, ['min' => 3.0, 'max' => 9.0, 'step' => 1.0]];
        yield 'hundred steps' => [null, 0, 0.0, 100.0, ['min' => 0.0, 'max' => 100.0, 'step' => 1.0]];
        yield 'large' => [null, 0, 13.0, 1987.0, ['min' => 0.0, 'max' => 2000.0, 'step' => 20.0]];
        yield 'decimals' => [null, 1, 0.3, 2.5, ['min' => 0.3, 'max' => 2.5, 'step' => 0.1]];
        yield 'fewer decimals than the numbers' => [null, 0, 0.3, 2.5, ['min' => 0.0, 'max' => 3.0, 'step' => 1.0]];
        yield 'own step' => [2.5, 1, 1.0, 11.0, ['min' => 0.0, 'max' => 12.5, 'step' => 2.5]];
        yield 'negative' => [5.0, 0, -12.0, -1.0, ['min' => -15.0, 'max' => 0.0, 'step' => 5.0]];
        yield 'exact ends' => [0.1, 1, 0.3, 0.7, ['min' => 0.3, 'max' => 0.7, 'step' => 0.1]];
    }

    /**
     * @param array{min: float, max: float, step: float} $expected
     */
    #[DataProvider('ranges')]
    public function testRange(?float $step, int $digits, float $min, float $max, array $expected): void
    {
        static::assertSame($expected, (new PropertySliderSettings(1, '', '', $digits, $step))->range($min, $max));
    }

    public function testParameters(): void
    {
        $ranges = PropertyRange::fromParameters([
            'propertyMin5' => '1.5',
            'propertyMax5' => '3,5',
            'propertyMin6' => '0',
            'propertyMin7' => '9',
            'propertyMax7' => '-2',
            'propertyMin8' => 'x',
            'propertyMax8' => ['1'],
            'propertyMin05' => '1',
            'propertyMin' => '1',
            'min5' => '1',
            3 => 'y',
        ]);
        static::assertEquals([5 => new PropertyRange(5, 1.5, 3.5), 6 => new PropertyRange(6, 0.0, null), 7 => new PropertyRange(7, -2.0, 9.0)], $ranges);
        static::assertTrue($ranges[5]->contains(1.5));
        static::assertTrue($ranges[5]->contains(3.5));
        static::assertFalse($ranges[5]->contains(3.6));
        static::assertTrue($ranges[6]->contains(1000000.0));
        static::assertFalse($ranges[6]->contains(-0.1));
        static::assertTrue(PropertyRange::isParameter('propertyMax12'));
        static::assertFalse(PropertyRange::isParameter('propertyMax'));
    }

    /**
     * The ids are found in the database, so Elasticsearch gets the same query as for selected values.
     */
    public function testElasticsearchGetsTheValuesInTheRange(): void
    {
        $handler = new PropertyConditionHandler();
        $condition = new PropertyRangeCondition(new PropertyRange(4, 1.0, 2.0), [12, 11], [15]);
        static::assertTrue($handler->supports($condition));
        static::assertSame('property_range_4', $condition->getName());

        $search = new Search();
        $handler->handleFilter($condition, new Criteria(), $search, static::createStub(ShopContextInterface::class));
        static::assertStringContainsString('"terms":{"properties.id":[11,12,15]}', (string) json_encode($search->toArray()));

        static::assertSame([0], (new PropertyRangeCondition(new PropertyRange(4, 1.0, 2.0), []))->getValueIds(), 'nothing in the range: no article, not all');
    }

    public function testFacetResult(): void
    {
        $settings = new PropertySliderSettings(4, 'cm', 'cm', 1, 0.5);
        $values = [new ValueListItem(11, '1 cm', false)];
        $range = ['min' => 0.0, 'max' => 10.0, 'step' => 0.5];
        $facet = new PropertyRangeFacetResult($settings, 'Länge', $values, $range, ['min' => 2.0, 'max' => 99.0]);
        static::assertTrue($facet->isActive());
        static::assertSame([2.0, 10.0], [$facet->getActiveMin(), $facet->getActiveMax()]);
        static::assertSame(['propertyRange4', 'propertyMin4', 'propertyMax4', 'cm', 1], [$facet->getFacetName(), $facet->getMinFieldName(), $facet->getMaxFieldName(), $facet->getSuffix(), $facet->getDigits()]);
        static::assertSame($values, $facet->getValues());

        $json = json_decode((string) json_encode($facet), true);
        static::assertIsArray($json);
        static::assertSame(0.5, $json['step']);
        static::assertArrayNotHasKey('values', $json);
        static::assertFalse((new PropertyRangeFacetResult($settings, 'Länge', $values, $range, null))->isActive());
    }
}
