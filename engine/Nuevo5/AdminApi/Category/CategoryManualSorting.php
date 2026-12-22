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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nuevo5\AdminApi\Entity\EntityItem;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Bundle\SearchBundle\Sorting\ManualSorting;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CustomSortingServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Search\CustomSorting;
use Shopware\Components\ManualSorting\PositionServiceInterface;
use Shopware\Components\ManualSorting\ProductLoaderInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;

/**
 * Order of the articles of a category set by hand: articles with a position come first, the others follow in the order
 * of a sorting of the shop ("sortingId"). Loading and setting positions is done by the services of the core, seen from
 * the main shop as in the category module.
 */
final class CategoryManualSorting
{
    public const MAX_ARTICLES = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly CategoryDetails $details,
        private readonly CategoryLock $lock,
        private readonly CategoryProductPages $pages,
        private readonly ProductLoaderInterface $loader,
        private readonly PositionServiceInterface $positions,
        private readonly CustomSortingServiceInterface $sortings,
        private readonly ContextServiceInterface $context,
        private readonly ShopRegistrationServiceInterface $shops,
        private readonly EntityTypeRegistry $entities,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(int $categoryId, int $page, int $limit, ?int $sortingId): array
    {
        $this->details->row($categoryId) ?? throw ProblemException::notFound('Unknown category.');
        $sortings = $this->sortings($categoryId);
        $choices = self::baseSortings($sortings);
        $sorting = $sortingId === null ? reset($choices) : $choices[$sortingId] ?? throw ProblemException::badRequest('The category has no such sorting.');
        $answer = $sorting instanceof CustomSorting ? $this->loader->load($categoryId, ($page - 1) * $limit, $limit, $sorting) : ['data' => [], 'total' => 0];
        $articles = $this->articles(array_map(static fn (array $row): int => (int) $row['id'], $answer['data']));
        $first = reset($sortings);

        $data = [];
        foreach ($answer['data'] as $index => $row) {
            $article = $articles[(int) $row['id']] ?? null;
            $data[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => $article?->description,
                'image' => $article?->image,
                'price' => $row['price'] !== null ? (float) $row['price'] : null,
                'place' => ($page - 1) * $limit + $index + 1,
                'position' => $row['position'] !== null ? (int) $row['position'] : null,
            ];
        }

        return [
            'data' => $data,
            'meta' => [
                'total' => (int) $answer['total'],
                'page' => $page,
                'limit' => $limit,
                'sortingId' => $sorting instanceof CustomSorting ? (int) $sorting->getId() : null,
                'fixed' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_categories_manual_sorting WHERE category_id = ?', [$categoryId]),
                // The shop goes by the positions only with this sorting: as the first one it applies without a choice
                'usedByDefault' => $first instanceof CustomSorting && self::isManual($first),
                'offered' => array_filter($sortings, self::isManual(...)) !== [],
            ],
            'sortings' => array_values(array_map(static fn (CustomSorting $item): array => ['id' => (int) $item->getId(), 'name' => (string) $item->getLabel()], $choices)),
        ];
    }

    /**
     * @param array<int, int> $positions article => position, checked by {@see self::check()}
     */
    public function assign(int $categoryId, int $sortingId, array $positions): void
    {
        $this->lock->run(fn () => $this->connection->transactional(function () use ($categoryId, $sortingId, $positions): void {
            $this->details->row($categoryId, true) ?? throw ProblemException::notFound('Unknown category.');
            $choices = self::baseSortings($this->sortings($categoryId));
            if ($choices === []) {
                throw new ProblemException(409, 'Conflict', 'The category offers no active sorting.', extensions: ['code' => 'no_sorting']);
            }
            if (!isset($choices[$sortingId])) {
                throw ProblemException::invalidFields([['field' => 'sortingId', 'code' => 'not_found']]);
            }
            $this->assertShown($categoryId, $positions);
            $this->positions->assign($categoryId, $sortingId, $positions);
        }));
        $this->pages->categories($categoryId);
    }

    /**
     * The articles go back to the order of the sorting, behind those with a position.
     *
     * @param list<int> $articleIds
     *
     * @return int number of articles released
     */
    public function release(int $categoryId, array $articleIds): int
    {
        return $this->delete($categoryId, $articleIds);
    }

    public function reset(int $categoryId): int
    {
        return $this->delete($categoryId, null);
    }

    /**
     * Checks [{articleId, position}, …].
     *
     * @return array{positions: array<int, int>, code: string|null}
     */
    public static function check(mixed $value): array
    {
        $positions = [];
        $code = match (true) {
            $value === null || $value === [] => 'required',
            !\is_array($value) || !array_is_list($value) => 'type',
            \count($value) > self::MAX_ARTICLES => 'too_many',
            default => null,
        };
        foreach ($code === null ? $value : [] as $entry) {
            $articleId = \is_array($entry) ? $entry['articleId'] ?? null : null;
            $position = \is_array($entry) ? $entry['position'] ?? null : null;
            if (!\is_int($articleId) || !\is_int($position) || $articleId < 1 || \count($entry) !== 2) {
                return ['positions' => [], 'code' => 'type'];
            }
            if ($position < 1) {
                return ['positions' => [], 'code' => 'min'];
            }
            if (isset($positions[$articleId]) || \in_array($position, $positions, true)) {
                return ['positions' => [], 'code' => 'duplicate'];
            }
            $positions[$articleId] = $position;
        }

        return ['positions' => $positions, 'code' => $code];
    }

    /**
     * @param list<int>|null $articleIds null: all
     */
    private function delete(int $categoryId, ?array $articleIds): int
    {
        $released = $this->lock->run(fn (): array => $this->connection->transactional(function () use ($categoryId, $articleIds): array {
            $this->details->row($categoryId, true) ?? throw ProblemException::notFound('Unknown category.');
            $where = 'category_id = ?' . ($articleIds !== null ? ' AND product_id IN (?)' : '');
            $params = [$categoryId, ...($articleIds !== null ? [$articleIds] : [])];
            $types = [ParameterType::INTEGER, ...($articleIds !== null ? [ArrayParameterType::INTEGER] : [])];
            $released = array_map('intval', $this->connection->fetchFirstColumn('SELECT product_id FROM s_categories_manual_sorting WHERE ' . $where, $params, $types));
            $this->connection->executeStatement('DELETE FROM s_categories_manual_sorting WHERE ' . $where, $params, $types);

            return $released;
        }));
        if ($released !== []) {
            $this->pages->index($released);
            $this->pages->categories($categoryId);
        }

        return \count($released);
    }

    /**
     * Every article must be shown in the category, and no position may lie behind the last article: the core would
     * fix the place of every article before it.
     *
     * @param array<int, int> $positions
     */
    private function assertShown(int $categoryId, array $positions): void
    {
        $shown = (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT articleID) FROM s_articles_categories_ro WHERE categoryID = ? AND articleID IN (?)',
            [$categoryId, array_keys($positions)],
            [ParameterType::INTEGER, ArrayParameterType::INTEGER]
        );
        $total = (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT articleID) FROM s_articles_categories_ro WHERE categoryID = ?', [$categoryId]);
        $code = match (true) {
            $shown !== \count($positions) => 'not_found',
            max([0, ...array_values($positions)]) > $total => 'max',
            default => null,
        };
        if ($code !== null) {
            throw ProblemException::invalidFields([['field' => 'positions', 'code' => $code]]);
        }
    }

    /**
     * Active sortings of the category as the main shop offers them, the default one first.
     *
     * @return array<int, CustomSorting>
     */
    private function sortings(int $categoryId): array
    {
        /** @var ShopRepository $repository */
        $repository = $this->models->getRepository(Shop::class);
        $this->shops->registerShop($repository->getActiveDefault());
        $sortings = [];
        foreach ($this->sortings->getSortingsOfCategories([$categoryId], $this->context->getShopContext())[$categoryId] ?? [] as $sorting) {
            $sortings[(int) $sorting->getId()] = $sorting;
        }

        return $sortings;
    }

    /**
     * Sortings that put the articles without a position in order: one that only goes by the positions does not, so it
     * is offered only if there is no other.
     *
     * @param array<int, CustomSorting> $sortings
     *
     * @return array<int, CustomSorting>
     */
    private static function baseSortings(array $sortings): array
    {
        $useful = array_filter($sortings, static fn (CustomSorting $sorting): bool => array_filter(
            $sorting->getSortings(),
            static fn (object $part): bool => !$part instanceof ManualSorting
        ) !== []);

        return $useful !== [] ? $useful : $sortings;
    }

    private static function isManual(CustomSorting $sorting): bool
    {
        return array_filter($sorting->getSortings(), static fn (object $part): bool => $part instanceof ManualSorting) !== [];
    }

    /**
     * Number, manufacturer and image.
     *
     * @param list<int> $ids
     *
     * @return array<int, EntityItem>
     */
    private function articles(array $ids): array
    {
        $items = [];
        foreach ($this->entities->get('article')?->resolve($ids, 'id') ?? [] as $item) {
            $items[$item->id] = $item;
        }

        return $items;
    }
}
