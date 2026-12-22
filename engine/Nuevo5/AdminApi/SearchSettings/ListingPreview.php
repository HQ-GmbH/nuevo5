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

namespace Nuevo5\AdminApi\SearchSettings;

use Closure;
use Doctrine\DBAL\Connection;
use Shopware\Bundle\SearchBundle\Condition\CategoryCondition;
use Shopware\Bundle\SearchBundle\Condition\CustomerGroupCondition;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\FacetResult as R;
use Shopware\Bundle\SearchBundle\ProductNumberSearchInterface;
use Shopware\Bundle\SearchBundle\SortingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\LogawareReflectionHelper;
use Throwable;

/**
 * Creates filters and sortings from their stored form, saved or not, and shows what a filter offers the visitors of a
 * shop for all its articles.
 *
 * @phpstan-type FacetView array{kind: string, label: string, values: list<string>, valueCount: int, min: float|null, max: float|null, suffix: string, digits: int}
 */
final class ListingPreview
{
    private const MAX_VALUES = 20;

    /**
     * @param Closure(): ProductNumberSearchInterface $search
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $search,
        private readonly LogawareReflectionHelper $reflector,
    ) {
    }

    /**
     * Filter as the shop creates it; null if it cannot be created, e.g. because its plugin is not active.
     */
    public function facet(string $json): ?FacetInterface
    {
        $definition = json_decode($json, true);
        $definition = \is_array($definition) ? \array_slice($definition, 0, 1) : [];
        foreach ($definition as $class => $arguments) {
            $arguments = \is_array($arguments) ? $arguments : [];
            if (isset($arguments['streamId'])) {
                $stream = $this->connection->fetchAssociative(
                    'SELECT s.conditions, GROUP_CONCAT(d.ordernumber) AS numbers FROM s_product_streams s
                       LEFT JOIN s_product_streams_selection a ON a.stream_id = s.id
                       LEFT JOIN s_articles_details d ON d.articleID = a.article_id AND d.kind = 1
                      WHERE s.id = ? GROUP BY s.id, s.conditions',
                    [$arguments['streamId']]
                );
                $arguments['stream'] = $stream !== false ? $stream : null;
            }
            $definition[$class] = $arguments;
        }

        return $this->create($definition, FacetInterface::class)[0] ?? null;
    }

    /**
     * @return list<SortingInterface>
     */
    public function sortings(string $json): array
    {
        $definition = json_decode($json, true);

        return $this->create(\is_array($definition) ? $definition : [], SortingInterface::class);
    }

    /**
     * What the filter shows; several entries for e.g. the properties, none if no article fits it.
     *
     * @return list<FacetView>
     */
    public function show(FacetInterface $facet, ShopContextInterface $context): array
    {
        $criteria = new Criteria();
        $criteria->offset(0);
        $criteria->limit(1);
        $criteria->addBaseCondition(new CustomerGroupCondition([(int) $context->getCurrentCustomerGroup()->getId()]));
        $criteria->addBaseCondition(new CategoryCondition([(int) $context->getShop()->getCategory()->getId()]));
        $criteria->addFacet($facet);
        $views = [];
        foreach (($this->search)()->search($criteria, $context)->getFacets() as $result) {
            array_push($views, ...$this->views($result));
        }

        return $views;
    }

    /**
     * @template T of object
     *
     * @param array<array-key, mixed> $definition
     * @param class-string<T>         $interface
     *
     * @return list<T>
     */
    private function create(array $definition, string $interface): array
    {
        $created = [];
        foreach ($definition as $class => $arguments) {
            try {
                $objects = $this->reflector->unserialize([$class => \is_array($arguments) ? $arguments : []], 'Preview in the backend');
            } catch (Throwable) {
                // Stored by a plugin with arguments that its class no longer takes
                continue;
            }
            foreach ($objects as $object) {
                if ($object instanceof $interface) {
                    $created[] = $object;
                }
            }
        }

        return $created;
    }

    /**
     * @return list<FacetView>
     */
    private function views(object $result): array
    {
        if ($result instanceof R\FacetResultGroup) {
            $views = [];
            foreach ($result->getFacetResults() as $child) {
                array_push($views, ...$this->views($child));
            }

            return $views;
        }
        $view = ['kind' => 'other', 'label' => '', 'values' => [], 'valueCount' => 0, 'min' => null, 'max' => null, 'suffix' => '', 'digits' => 0];
        if ($result instanceof R\RangeFacetResult) {
            return [[
                'kind' => 'range',
                'label' => (string) $result->getLabel(),
                // A date comes as text; its range is shown as two values
                'values' => is_numeric($result->getMin()) ? [] : [(string) $result->getMin(), (string) $result->getMax()],
                'min' => is_numeric($result->getMin()) ? (float) $result->getMin() : null,
                'max' => is_numeric($result->getMax()) ? (float) $result->getMax() : null,
                'suffix' => (string) $result->getSuffix(),
                'digits' => (int) $result->getDigits(),
            ] + $view];
        }
        if ($result instanceof R\BooleanFacetResult) {
            return [['kind' => 'checkbox', 'label' => (string) $result->getLabel()] + $view];
        }
        if ($result instanceof R\TreeFacetResult) {
            $values = self::tree($result->getValues());

            return [['kind' => 'tree', 'label' => (string) $result->getLabel(), 'values' => \array_slice($values, 0, self::MAX_VALUES), 'valueCount' => \count($values)] + $view];
        }
        if ($result instanceof R\RadioFacetResult || $result instanceof R\ValueListFacetResult || $result instanceof R\MediaListFacetResult) {
            $rating = str_contains((string) $result->getTemplate(), 'facet-rating');
            $values = [];
            foreach ($result->getValues() as $item) {
                // For ratings the id is the number of stars and the label the number of articles
                $values[] = (string) ($rating ? $item->getId() : $item->getLabel());
            }

            return [[
                'kind' => $rating ? 'rating' : ($result instanceof R\RadioFacetResult ? 'radio' : 'list'),
                'label' => (string) $result->getLabel(),
                'values' => \array_slice($values, 0, self::MAX_VALUES),
                'valueCount' => \count($values),
            ] + $view];
        }

        return [$view];
    }

    /**
     * @param array<R\TreeItem> $items
     *
     * @return list<string>
     */
    private static function tree(array $items, string $indent = ''): array
    {
        $values = [];
        foreach ($items as $item) {
            array_push($values, $indent . $item->getLabel(), ...self::tree($item->getValues(), $indent . '– '));
        }

        return $values;
    }
}
