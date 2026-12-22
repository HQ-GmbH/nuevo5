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

namespace Nuevo5\AdminApi\Category;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Category\Category;
use Shopware_Components_Config;

/**
 * Which sortings and filters the listing of a category offers: its own choice or that of the shop (an empty list), and
 * whether they are shown at all. The sortings and filters themselves are managed elsewhere.
 */
final class CategoryListing
{
    public const PART_SORTINGS = 'sortings';

    public const PART_FILTERS = 'filters';

    /**
     * The core shows the subcategories by itself, the category module never offered this filter
     */
    private const CATEGORY_FACET = 'CategoryFacet';

    private const MAX_ENTRIES = 200;

    private const CHUNK = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CategoryDetails $details,
        private readonly CategoryPaths $paths,
        private readonly CategoryLock $lock,
        private readonly ContentRefresh $refresh,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(int $id): array
    {
        $row = $this->details->row($id) ?? throw ProblemException::notFound('Unknown category.');
        $sortings = $this->sortings();
        $facets = $this->facets();
        $default = (int) $this->config->get('defaultListingSorting', 1);
        $offered = array_column(array_filter($sortings, static fn (array $sorting): bool => $sorting['inCategories'] || $sorting['id'] === $default), 'id');

        return ['id' => $id] + self::values($row) + [
            'changed' => self::changed($row),
            'subcategoryCount' => \count($this->paths->subtree($id)) - 1,
            'sortings' => $sortings,
            // As the shop does it: its default sorting first
            'defaultSortingIds' => \in_array($default, $offered, true) ? [$default, ...array_values(array_diff($offered, [$default]))] : $offered,
            'facets' => $facets,
            'defaultFacetIds' => array_column(array_filter($facets, static fn (array $facet): bool => $facet['inCategories']), 'id'),
        ];
    }

    /**
     * Only the fields sent are changed.
     *
     * @param array<string, mixed> $body
     */
    public function save(int $id, array $body): void
    {
        $this->connection->transactional(function () use ($id, $body): void {
            $row = $this->details->row($id, true) ?? throw ProblemException::notFound('Unknown category.');
            $input = ChangeGuard::check(self::changed($row), $body, 'The category was changed in the meantime.');
            $values = $this->check($input, self::values($row));
            $category = $this->models->find(Category::class, $id);
            if ($values === [] || !$category instanceof Category) {
                return;
            }
            $this->apply($category, $values);
            $this->models->flush();
        });
        $this->refresh->category($id);
    }

    /**
     * Gives all categories below the sortings or the filters of this category.
     *
     * @param self::PART_* $part
     *
     * @return int number of categories changed
     */
    public function copyDown(int $id, string $part): int
    {
        $changed = $this->lock->run(fn (): array => $this->connection->transactional(function () use ($id, $part): array {
            $row = $this->details->row($id, true) ?? throw ProblemException::notFound('Unknown category.');
            $names = $part === self::PART_SORTINGS ? ['hideSortings', 'sortingIds'] : ['hideFilter', 'facetIds'];
            $values = array_intersect_key(self::values($row), array_flip($names));
            $changed = [];
            foreach (array_chunk(array_values(array_diff($this->paths->subtree($id), [$id])), self::CHUNK) as $ids) {
                foreach ($this->models->getRepository(Category::class)->findBy(['id' => $ids]) as $category) {
                    $current = $part === self::PART_SORTINGS
                        ? ['hideSortings' => (bool) $category->hideSortings(), 'sortingIds' => self::ids($category->getSortingIds())]
                        : ['hideFilter' => (bool) $category->getHideFilter(), 'facetIds' => self::ids($category->getFacetIds())];
                    if ($current !== $values) {
                        $this->apply($category, $values);
                        $changed[] = (int) $category->getId();
                    }
                }
                $this->models->flush();
            }

            return $changed;
        }));
        if (\count($changed) > ContentRefresh::MAX_SINGLE) {
            $this->refresh->everything();
        } else {
            array_map($this->refresh->category(...), $changed);
        }

        return \count($changed);
    }

    /**
     * Ids of "|3|5|" as the core stores them.
     *
     * @return list<int>
     */
    public static function ids(?string $stored): array
    {
        return array_values(array_filter(array_map('intval', explode('|', (string) $stored))));
    }

    /**
     * Whether a stored sorting ("s_search_custom_sorting.sortings") goes by the positions set by hand.
     */
    public static function isManual(string $sortings): bool
    {
        $decoded = json_decode($sortings, true);

        return \is_array($decoded) && \array_key_exists(ManualSorting::class, $decoded);
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $stored
     *
     * @return array<string, mixed>
     */
    private function check(array $input, array $stored): array
    {
        $errors = [];
        $values = [];
        foreach ($input as $name => $value) {
            $code = match ($name) {
                'hideSortings', 'hideFilter' => \is_bool($value) ? null : 'type',
                'sortingIds' => $this->checkIds($value, array_column($this->sortings(), 'id'), $stored[$name]),
                'facetIds' => $this->checkIds($value, array_column($this->facets(), 'id'), $stored[$name]),
                default => 'unknown',
            };
            if ($code !== null) {
                $errors[] = ['field' => (string) $name, 'code' => $code];
            } elseif ($value !== $stored[$name]) {
                $values[$name] = $value;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $values;
    }

    /**
     * An entry that was deleted since stays valid as long as the category has it.
     *
     * @param list<int> $known
     * @param list<int> $stored
     */
    private function checkIds(mixed $value, array $known, array $stored): ?string
    {
        if (!\is_array($value) || !array_is_list($value) || array_filter($value, static fn (mixed $id): bool => !\is_int($id)) !== []) {
            return 'type';
        }

        return match (true) {
            \count($value) > self::MAX_ENTRIES => 'too_many',
            \count(array_unique($value)) !== \count($value) => 'duplicate',
            array_diff($value, $known, $stored) !== [] => 'not_found',
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $values
     */
    private function apply(Category $category, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'hideSortings' => $category->setHideSortings($value),
                'hideFilter' => $category->setHideFilter($value),
                'sortingIds' => $category->setSortingIds(self::text($value)),
                'facetIds' => $category->setFacetIds(self::text($value)),
                default => null,
            };
        }
        $category->setChanged(new DateTime());
    }

    /**
     * @param list<int> $ids
     */
    private static function text(array $ids): ?string
    {
        return $ids !== [] ? '|' . implode('|', $ids) . '|' : null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{hideSortings: bool, sortingIds: list<int>, hideFilter: bool, facetIds: list<int>}
     */
    private static function values(array $row): array
    {
        return [
            'hideSortings' => (int) $row['hide_sortings'] === 1,
            'sortingIds' => self::ids($row['sorting_ids']),
            'hideFilter' => (int) $row['hidefilter'] === 1,
            'facetIds' => self::ids($row['facet_ids']),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function changed(array $row): ?string
    {
        $changed = (string) $row['changed'];

        return $changed !== '' && !str_starts_with($changed, '0000') ? $changed : null;
    }

    /**
     * @return list<array{id: int, name: string, active: bool, inCategories: bool, manual: bool}>
     */
    private function sortings(): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['label'],
                'active' => (int) $row['active'] === 1,
                'inCategories' => (int) $row['display_in_categories'] === 1,
                'manual' => self::isManual((string) $row['sortings']),
            ],
            $this->connection->fetchAllAssociative('SELECT id, label, active, display_in_categories, sortings FROM s_search_custom_sorting ORDER BY position, id')
        );
    }

    /**
     * @return list<array{id: int, name: string, active: bool, inCategories: bool}>
     */
    private function facets(): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'active' => (int) $row['active'] === 1,
                'inCategories' => (int) $row['display_in_categories'] === 1,
            ],
            $this->connection->fetchAllAssociative(
                'SELECT id, name, active, display_in_categories FROM s_search_custom_facet WHERE COALESCE(unique_key, \'\') <> ? ORDER BY position, id',
                [self::CATEGORY_FACET]
            )
        );
    }
}
