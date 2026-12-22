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

use InvalidArgumentException;
use Nuevo5\AdminApi\SearchSettings\FacetDefinition;
use Nuevo5\AdminApi\SearchSettings\SearchFormTexts;
use Nuevo5\AdminApi\SearchSettings\SortingDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\SearchBundle\Facet as F;
use Shopware\Bundle\SearchBundle\Sorting as S;

/**
 * Stored form of filters and sortings (docs/backend/search-settings.md).
 */
class SearchSettingsTest extends TestCase
{
    public function testFacetKeepsArgumentsItDoesNotKnow(): void
    {
        $json = (string) json_encode([F\WeightFacet::class => ['label' => 'Weight', 'suffix' => 'kg', 'digits' => '2', 'extra' => ['a' => 1]], 'Acme\Second' => ['b' => 2]]);
        $facet = FacetDefinition::read($json);

        static::assertSame('weight', $facet->type);
        static::assertSame(['label' => 'Weight', 'suffix' => 'kg', 'digits' => 2], $facet->settings());
        static::assertSame(
            [F\WeightFacet::class => ['label' => 'Heavy', 'suffix' => 'kg', 'digits' => '2', 'extra' => ['a' => 1]], 'Acme\Second' => ['b' => 2]],
            json_decode($facet->with(['label' => 'Heavy']), true)
        );
    }

    public function testVariantGroupsAreStoredAsTheShopExpectsThem(): void
    {
        $facet = FacetDefinition::read((string) json_encode([F\VariantFacet::class => ['groupIds' => '|3|7|', 'expandGroupIds' => '']]));

        static::assertSame(['groupIds' => [3, 7], 'expandGroupIds' => []], $facet->settings());
        $stored = json_decode($facet->with(['groupIds' => [7, 9], 'expandGroupIds' => [9]]), true);
        static::assertSame(['groupIds' => '|7|9|', 'expandGroupIds' => '|9|'], $stored[F\VariantFacet::class]);
    }

    public function testStreamOfACombinedFilterCanBeRemoved(): void
    {
        $facet = FacetDefinition::read((string) json_encode([F\CombinedConditionFacet::class => ['label' => 'Sale', 'requestParameter' => 'sale', 'streamId' => '4', 'conditions' => '{}']]));

        static::assertSame(4, $facet->settings()['streamId']);
        static::assertArrayNotHasKey('streamId', json_decode($facet->with(['streamId' => null]), true)[F\CombinedConditionFacet::class]);
    }

    public function testFacetOfAPluginCannotBeChanged(): void
    {
        $facet = FacetDefinition::read('{"Acme\\\\ColourFacet":{"label":"Colour"}}');

        static::assertSame([FacetDefinition::UNKNOWN, 'Acme\ColourFacet', []], [$facet->type, $facet->className, $facet->settings()]);
        $this->expectException(InvalidArgumentException::class);
        $facet->with([]);
    }

    #[DataProvider('brokenDefinitions')]
    public function testBrokenDefinitionsAreUnknown(?string $json): void
    {
        static::assertSame(FacetDefinition::UNKNOWN, FacetDefinition::read($json)->type);
        static::assertSame([], SortingDefinition::read($json));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function brokenDefinitions(): iterable
    {
        yield 'nothing' => [null];
        yield 'empty' => [''];
        yield 'no JSON' => ['{'];
        yield 'text' => ['"x"'];
        yield 'empty object' => ['{}'];
    }

    public function testSortingKeepsCriteriaOfPlugins(): void
    {
        $json = (string) json_encode([
            S\PriceSorting::class => ['direction' => 'desc', 'extra' => 1],
            'Acme\MarginSorting' => ['direction' => 'DESC'],
            S\ProductAttributeSorting::class . '|attr1' => ['field' => 'attr1', 'direction' => 'ASC', 'backend_label' => 'Mine'],
        ]);
        $criteria = SortingDefinition::read($json);
        static::assertSame([
            ['type' => 'price', 'direction' => 'DESC'],
            ['type' => 'unknown', 'key' => 'Acme\MarginSorting'],
            ['type' => 'attribute', 'direction' => 'ASC', 'field' => 'attr1'],
        ], $criteria);

        // A client that leaves the unknown one out does not lose it
        $checked = SortingDefinition::check([$criteria[2], ['type' => 'price', 'direction' => 'ASC']], [], $json);
        static::assertSame([], $checked['errors']);
        static::assertSame([
            S\ProductAttributeSorting::class . '|attr1' => ['field' => 'attr1', 'direction' => 'ASC', 'backend_label' => 'Mine'],
            S\PriceSorting::class => ['direction' => 'ASC', 'extra' => 1],
            'Acme\MarginSorting' => ['direction' => 'DESC'],
        ], json_decode(SortingDefinition::toStored($checked['criteria'], $json), true));

        $removed = SortingDefinition::check([['type' => 'price', 'direction' => 'ASC']], [], $json, ['Acme\MarginSorting']);
        static::assertSame([['type' => 'price', 'direction' => 'ASC']], $removed['criteria']);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    #[DataProvider('wrongCriteria')]
    public function testCriteriaAreChecked(mixed $input, array $errors): void
    {
        static::assertSame($errors, SortingDefinition::check($input, ['attr1' => 'attr1'])['errors']);
    }

    /**
     * @return iterable<string, array{mixed, list<array{field: string, code: string}>}>
     */
    public static function wrongCriteria(): iterable
    {
        $price = ['type' => 'price', 'direction' => 'ASC'];
        yield 'missing' => [null, [['field' => 'criteria', 'code' => 'required']]];
        yield 'empty' => [[], [['field' => 'criteria', 'code' => 'required']]];
        yield 'no list' => ['x', [['field' => 'criteria', 'code' => 'type']]];
        yield 'too many' => [array_fill(0, 21, $price), [['field' => 'criteria', 'code' => 'too_many']]];
        yield 'class name' => [[['type' => S\PriceSorting::class, 'direction' => 'ASC']], [['field' => 'criteria.0.type', 'code' => 'option']]];
        yield 'no direction' => [[['type' => 'price']], [['field' => 'criteria.0.direction', 'code' => 'required']]];
        yield 'SQL as direction' => [[['type' => 'price', 'direction' => 'ASC, 1']], [['field' => 'criteria.0.direction', 'code' => 'option']]];
        yield 'least relevant first' => [[['type' => 'searchRanking', 'direction' => 'ASC']], [['field' => 'criteria.0.direction', 'code' => 'option']]];
        yield 'SQL as field' => [[['type' => 'attribute', 'direction' => 'ASC', 'field' => 'attr1, SLEEP(5)']], [['field' => 'criteria.0.field', 'code' => 'option']]];
        yield 'twice' => [[$price, $price], [['field' => 'criteria.1.type', 'code' => 'duplicate']]];
        yield 'unknown one that is not stored' => [[$price, ['type' => 'unknown', 'key' => 'Acme\X']], [['field' => 'criteria.1.key', 'code' => 'option']]];
        yield 'unknown property' => [[$price + ['class' => 'x']], [['field' => 'criteria.0.class', 'code' => 'unknown']]];
    }

    public function testManufacturerAndDeliveryTime(): void
    {
        $criteria = [['type' => 'deliveryTime', 'direction' => 'ASC'], ['type' => 'manufacturer', 'direction' => 'DESC']];
        $checked = SortingDefinition::check($criteria, []);
        static::assertSame(['criteria' => $criteria, 'errors' => []], $checked);
        $json = SortingDefinition::toStored($checked['criteria']);
        static::assertSame([
            S\DeliveryTimeSorting::class => ['direction' => 'ASC'],
            S\ManufacturerSorting::class => ['direction' => 'DESC'],
        ], json_decode($json, true));
        static::assertSame($criteria, SortingDefinition::read($json));
    }

    public function testLabelOfTheFieldIsEscapedForTheClassicBackend(): void
    {
        $stored = json_decode(SortingDefinition::toStored([['type' => 'attribute', 'direction' => 'ASC', 'field' => 'attr1']], null, ['attr1' => '<img src=x>']), true);

        static::assertStringContainsString('&lt;img', $stored[S\ProductAttributeSorting::class . '|attr1']['backend_label']);
    }

    public function testFormTextsBelongToTheSearchOnly(): void
    {
        $texts = new SearchFormTexts();
        static::assertNull($texts->describe('Router', 'de_DE'));
        static::assertNotNull($texts->describe('Search', 'de_DE'));
        static::assertNotNull($texts->describe('Search', 'en_GB'));
    }
}
