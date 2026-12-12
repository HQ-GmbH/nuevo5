<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\StoreFrontBundle\Gateway\DBAL\Hydrator;

use Shopware\Bundle\SearchBundle\Facet\CategoryFacet;
use Shopware\Bundle\SearchBundle\Facet\HeightFacet;
use Shopware\Bundle\SearchBundle\Facet\ImmediateDeliveryFacet;
use Shopware\Bundle\SearchBundle\Facet\LengthFacet;
use Shopware\Bundle\SearchBundle\Facet\ManufacturerFacet;
use Shopware\Bundle\SearchBundle\Facet\PriceFacet;
use Shopware\Bundle\SearchBundle\Facet\ShippingFreeFacet;
use Shopware\Bundle\SearchBundle\Facet\VoteAverageFacet;
use Shopware\Bundle\SearchBundle\Facet\WeightFacet;
use Shopware\Bundle\SearchBundle\Facet\WidthFacet;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomFacet;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomSorting;
use Shopware\Components\LogawareReflectionHelper;
use Shopware_Components_Snippet_Manager;

class CustomListingHydrator extends Hydrator
{
    /**
     * nuevo5: snippet namespace with the delivered default labels of filters and sortings in every shop language.
     */
    public const DEFAULT_LABEL_NAMESPACE = 'frontend/listing/nuevo5_default_labels';

    /**
     * nuevo5: delivered (German) labels of the default filters, facet class => [delivered label, snippet name].
     */
    public const DEFAULT_FACET_LABELS = [
        CategoryFacet::class => ['Kategorien', 'facet_category'],
        ImmediateDeliveryFacet::class => ['Sofort lieferbar', 'facet_immediate_delivery'],
        ManufacturerFacet::class => ['Hersteller', 'facet_manufacturer'],
        PriceFacet::class => ['Preis', 'facet_price'],
        ShippingFreeFacet::class => ['Versandkostenfrei', 'facet_shipping_free'],
        VoteAverageFacet::class => ['Bewertung', 'facet_vote_average'],
        WeightFacet::class => ['Gewicht', 'facet_weight'],
        WidthFacet::class => ['Breite', 'facet_width'],
        HeightFacet::class => ['Höhe', 'facet_height'],
        LengthFacet::class => ['Länge', 'facet_length'],
    ];

    /**
     * nuevo5: delivered (German) labels of the default sortings, delivered label => snippet name.
     */
    public const DEFAULT_SORTING_LABELS = [
        'Erscheinungsdatum' => 'sorting_release_date',
        'Beliebtheit' => 'sorting_popularity',
        'Niedrigster Preis' => 'sorting_price_asc',
        'Höchster Preis' => 'sorting_price_desc',
        'Artikelbezeichnung' => 'sorting_product_name',
        'Beste Ergebnisse' => 'sorting_search_ranking',
    ];

    private LogawareReflectionHelper $reflector;

    private ?Shopware_Components_Snippet_Manager $snippetManager;

    public function __construct(LogawareReflectionHelper $reflector, ?Shopware_Components_Snippet_Manager $snippetManager = null)
    {
        $this->reflector = $reflector;
        $this->snippetManager = $snippetManager;
    }

    /**
     * @return CustomSorting
     */
    public function hydrateSorting(array $data)
    {
        $id = (int) $data['__customSorting_id'];
        $translation = $this->getTranslation($data, '__customSorting', [], $id);
        $data = array_merge($data, $translation);

        if (!\array_key_exists('__customSorting_label', $translation)) {
            $data['__customSorting_label'] = $this->localizeSortingLabel((string) $data['__customSorting_label']);
        }

        $sorting = new CustomSorting();
        $sorting->setId($id);
        $sorting->setDisplayInCategories((bool) $data['__customSorting_display_in_categories']);
        $sorting->setLabel($data['__customSorting_label']);
        $sorting->setPosition((int) $data['__customSorting_position']);

        /** @var array<SortingInterface> $sortings */
        $sortings = $this->reflector->unserialize(
            json_decode($data['__customSorting_sortings'], true),
            sprintf('Serialization error in custom sorting %s', $sorting->getLabel())
        );

        $sorting->setSortings($sortings);

        return $sorting;
    }

    /**
     * @return CustomFacet|null
     */
    public function hydrateFacet(array $data, array $streams)
    {
        $id = (int) $data['__customFacet_id'];
        $translation = $this->getTranslation($data, '__customFacet', [], $id);
        $data = array_merge($data, $translation);

        $customFacet = new CustomFacet();

        $customFacet->setId($id);
        $customFacet->setUniqueKey($data['__customFacet_unique_key']);
        $customFacet->setName($data['__customFacet_name']);
        $customFacet->setPosition((int) $data['__customFacet_position']);

        $translation = $this->extractFields('__customFacet_', $translation);
        $facets = json_decode($data['__customFacet_facet'], true);

        foreach ($facets as $class => &$facet) {
            $facet = array_merge($facet, $translation);

            if (!\array_key_exists('label', $translation)) {
                $facet = $this->localizeFacetLabel((string) $class, $facet);
            }

            if (\array_key_exists('streamId', $facet)) {
                $facet['stream'] = $streams[$facet['streamId']];
            }
        }

        $facets = $this->reflector->unserialize(
            $facets,
            sprintf('Serialization error in custom facet %s', $customFacet->getName())
        );

        if (empty($facets)) {
            return null;
        }
        $firstFacet = array_shift($facets);
        if (!$firstFacet instanceof FacetInterface) {
            return null;
        }

        $customFacet->setFacet($firstFacet);

        return $customFacet;
    }

    /**
     * nuevo5: shows the delivered default label of a filter in the shop language, as long as it is unchanged and
     * not translated in the backend. Changed or translated labels stay as they are.
     *
     * @param array<string, mixed> $facet
     *
     * @return array<string, mixed>
     */
    private function localizeFacetLabel(string $class, array $facet): array
    {
        if (!isset(self::DEFAULT_FACET_LABELS[$class], $facet['label'])) {
            return $facet;
        }

        [$default, $snippetName] = self::DEFAULT_FACET_LABELS[$class];
        if ($facet['label'] !== $default) {
            return $facet;
        }

        $facet['label'] = $this->getDefaultLabel($snippetName, $default);

        return $facet;
    }

    /**
     * nuevo5: like localizeFacetLabel() for the delivered default sortings.
     */
    private function localizeSortingLabel(string $label): string
    {
        if (!isset(self::DEFAULT_SORTING_LABELS[$label])) {
            return $label;
        }

        return $this->getDefaultLabel(self::DEFAULT_SORTING_LABELS[$label], $label);
    }

    private function getDefaultLabel(string $snippetName, string $default): string
    {
        if ($this->snippetManager === null) {
            return $default;
        }

        $value = $this->snippetManager->getNamespace(self::DEFAULT_LABEL_NAMESPACE)->get($snippetName, $default);

        return \is_string($value) && $value !== '' ? $value : $default;
    }
}
