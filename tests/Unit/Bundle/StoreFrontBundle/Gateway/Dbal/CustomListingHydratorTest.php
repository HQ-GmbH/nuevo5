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

namespace Shopware\Tests\Unit\Bundle\StoreFrontBundle\Gateway\Dbal;

use Enlight_Components_Snippet_Namespace;
use Migrations_Migration3008;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator\CustomListingHydrator;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomFacet;
use Shopware\Components\LogawareReflectionHelper;
use Shopware_Components_Snippet_Manager;

/**
 * nuevo5: delivered default labels of filters and sortings appear in the shop language;
 * changed or translated labels stay as they are.
 */
#[AllowMockObjectsWithoutExpectations]
class CustomListingHydratorTest extends TestCase
{
    private const ENGLISH = [
        'facet_manufacturer' => 'Manufacturer',
        'facet_price' => 'Price',
        'sorting_release_date' => 'Release date',
    ];

    public function testDefaultFacetLabelUsesSnippet(): void
    {
        $facet = $this->createHydrator()->hydrateFacet($this->facetRow('ManufacturerFacet', 'Hersteller'), []);

        static::assertNotNull($facet);
        static::assertSame('Manufacturer', $this->getFacetLabel($facet));
    }

    public function testChangedFacetLabelStays(): void
    {
        $facet = $this->createHydrator()->hydrateFacet($this->facetRow('PriceFacet', 'Unser Preis'), []);

        static::assertNotNull($facet);
        static::assertSame('Unser Preis', $this->getFacetLabel($facet));
    }

    public function testTranslatedFacetLabelStays(): void
    {
        $row = $this->facetRow('PriceFacet', 'Preis');
        $row['__customFacet_translation'] = serialize([4 => ['label' => 'Cost']]);

        $facet = $this->createHydrator()->hydrateFacet($row, []);

        static::assertNotNull($facet);
        static::assertSame('Cost', $this->getFacetLabel($facet));
    }

    public function testWithoutSnippetManagerTheDeliveredLabelStays(): void
    {
        $hydrator = new CustomListingHydrator($this->createReflector());
        $facet = $hydrator->hydrateFacet($this->facetRow('ManufacturerFacet', 'Hersteller'), []);

        static::assertNotNull($facet);
        static::assertSame('Hersteller', $this->getFacetLabel($facet));
    }

    public function testDefaultSortingLabelUsesSnippet(): void
    {
        $sorting = $this->createHydrator()->hydrateSorting($this->sortingRow('Erscheinungsdatum'));

        static::assertSame('Release date', $sorting->getLabel());
    }

    public function testChangedSortingLabelStays(): void
    {
        $sorting = $this->createHydrator()->hydrateSorting($this->sortingRow('Neueste zuerst'));

        static::assertSame('Neueste zuerst', $sorting->getLabel());
    }

    public function testMigrationAndSnippetFileCoverAllDefaults(): void
    {
        $root = \dirname(__DIR__, 6);
        $ini = parse_ini_file($root . '/snippets/frontend/listing/nuevo5_default_labels.ini', true);
        static::assertIsArray($ini);

        $names = array_merge(
            array_column(CustomListingHydrator::DEFAULT_FACET_LABELS, 1),
            array_values(CustomListingHydrator::DEFAULT_SORTING_LABELS)
        );
        $germanByName = array_column(CustomListingHydrator::DEFAULT_FACET_LABELS, 0, 1)
            + array_flip(CustomListingHydrator::DEFAULT_SORTING_LABELS);

        require_once $root . '/_sql/migrations/3008-default-listing-labels.php';
        $migration = array_column(Migrations_Migration3008::LABELS, null, 0);

        foreach ($names as $name) {
            static::assertSame($germanByName[$name], $ini['de_DE'][$name] ?? null, $name);
            static::assertNotEmpty($ini['en_GB'][$name] ?? null, $name);
            static::assertSame([$name, $ini['de_DE'][$name], $ini['en_GB'][$name]], $migration[$name] ?? null, $name);
        }
        static::assertCount(\count($names), $migration);
    }

    private function getFacetLabel(CustomFacet $customFacet): ?string
    {
        $facet = $customFacet->getFacet();
        static::assertNotNull($facet);
        static::assertTrue(method_exists($facet, 'getLabel'));

        return $facet->getLabel();
    }

    private function createHydrator(): CustomListingHydrator
    {
        $namespace = static::createStub(Enlight_Components_Snippet_Namespace::class);
        $namespace->method('get')->willReturnCallback(
            static function (string $name, ?string $default = null): ?string {
                return self::ENGLISH[$name] ?? $default;
            }
        );
        $snippets = static::createStub(Shopware_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturn($namespace);

        return new CustomListingHydrator($this->createReflector(), $snippets);
    }

    /**
     * The real reflection helper needs the kernel container; here the classes are created directly.
     */
    private function createReflector(): LogawareReflectionHelper
    {
        $reflector = $this->createMock(LogawareReflectionHelper::class);
        $reflector->method('unserialize')->willReturnCallback(
            static function (array $serialized): array {
                $objects = [];
                foreach ($serialized as $class => $arguments) {
                    $objects[] = new $class(...array_values($arguments));
                }

                return $objects;
            }
        );

        return $reflector;
    }

    /**
     * @return array<string, string|int>
     */
    private function facetRow(string $facetName, string $label): array
    {
        return [
            '__customFacet_id' => 4,
            '__customFacet_unique_key' => $facetName,
            '__customFacet_name' => $label,
            '__customFacet_position' => 1,
            '__customFacet_facet' => (string) json_encode([
                'Shopware\\Bundle\\SearchBundle\\Facet\\' . $facetName => ['label' => $label],
            ]),
        ];
    }

    /**
     * @return array<string, string|int>
     */
    private function sortingRow(string $label): array
    {
        return [
            '__customSorting_id' => 1,
            '__customSorting_label' => $label,
            '__customSorting_display_in_categories' => 1,
            '__customSorting_position' => 1,
            '__customSorting_sortings' => (string) json_encode([
                'Shopware\\Bundle\\SearchBundle\\Sorting\\ReleaseDateSorting' => ['direction' => 'DESC'],
            ]),
        ];
    }
}
