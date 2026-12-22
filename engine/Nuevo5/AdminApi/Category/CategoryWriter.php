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
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\CategorySubscriber;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Banner\Banner;
use Shopware\Models\Category\Category;
use Shopware\Models\Customer\Group;
use Shopware\Models\Media\Media;
use Shopware\Models\ProductStream\ProductStream;
use Shopware_Components_Translation;
use Throwable;

/**
 * Creates, changes, moves and deletes categories through the model, so that the listeners of the core and of plugins
 * (HTTP cache, search index) run as with the category module. Only one request changes the tree at a time.
 */
final class CategoryWriter
{
    public const ROOT = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly CategoryPaths $paths,
        private readonly CategoryRuns $runs,
        private readonly CategoryArticles $articles,
        private readonly CategoryDetails $details,
        private readonly CategoryLock $lock,
        private readonly CategorySubscriber $subscriber,
        private readonly UsageCheck $usages,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * Creates a category as the last one below its parent. The first subcategory takes over the articles of its
     * parent; without $takeOver this is refused with the number of articles, so that the user can be asked.
     *
     * @param array<string, mixed> $values     from {@see CategoryInput::check()}
     * @param array<string, mixed> $attributes
     *
     * @return array{id: int, runId: int|null}
     */
    public function create(int $parentId, array $values, array $attributes, bool $takeOver): array
    {
        return $this->lock->run(function () use ($parentId, $values, $attributes, $takeOver): array {
            $parent = $this->category($parentId, 'parentId');
            $articles = $this->takenOver($parentId);
            if ($articles > 0 && !$takeOver) {
                throw self::conflict('The first subcategory takes over the articles of the category.', 'takes_articles', ['articleCount' => $articles]);
            }
            $path = $parentId === self::ROOT ? '' : CategoryPaths::path([$parentId, ...$this->paths->ancestors($parentId)]);
            if (\strlen($path) > CategoryPaths::MAX_PATH) {
                throw ProblemException::invalidFields([['field' => 'parentId', 'code' => 'too_deep']]);
            }

            [$id, $runId] = $this->transactional(function () use ($parent, $values, $attributes, $articles): array {
                $category = new Category();
                $category->setParent($parent);
                $category->setPosition(1 + (int) $this->connection->fetchOne('SELECT MAX(position) FROM s_categories WHERE parent = ?', [$parent->getId()]));
                $category->setExternalTarget('');
                $this->apply($category, $values);
                $this->models->persist($category);
                $this->models->flush();
                $id = $category->getId();
                // Also creates the row of the free text fields if none are sent
                $this->attributes->persist(CategoryInput::ATTRIBUTE_TABLE, $id, $attributes);
                $runId = null;
                if ($articles > CategoryRuns::DIRECT_ARTICLES) {
                    $runId = $this->runs->create(CategoryRuns::KIND_ARTICLES, $id, $articles, $parent->getId());
                } elseif ($articles > 0) {
                    $this->articles->take($parent->getId(), $id, 0, $articles);
                }

                return [$id, $runId];
            });
            $this->runs->refresh([$id]);
            // Its page lists the subcategories
            if ($parentId !== self::ROOT) {
                $this->runs->refreshPage($parentId);
            }

            return ['id' => $id, 'runId' => $runId];
        });
    }

    /**
     * Number of articles a first subcategory would take over.
     */
    public function takenOver(int $parentId): int
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_categories WHERE parent = ? LIMIT 1', [$parentId]) === false
            ? $this->articles->count($parentId)
            : 0;
    }

    /**
     * Reads the category, checks the change and saves it in one transaction, so that nobody else can save in between.
     *
     * @param callable(array<string, mixed>): array{values: array<string, mixed>, attributes: array<string, mixed>} $check gets the stored row and answers only what changes
     *
     * @return int|null run that writes the SEO URLs of a large branch again
     */
    public function update(int $id, callable $check): ?int
    {
        [$runId, $refresh] = $this->transactional(function () use ($id, $check): array {
            $row = $this->details->row($id, true) ?? throw ProblemException::notFound('Unknown category.');
            ['values' => $values, 'attributes' => $attributes] = $check($row);
            $renamed = \array_key_exists('name', $values);
            $branch = $renamed ? $this->paths->subtree($id) : [$id];
            $large = $renamed && $this->runs->isLarge($branch);
            $category = $this->category($id, 'id');
            $this->apply($category, $values);
            $this->models->flush();
            if ($attributes !== []) {
                $this->attributes->persist(CategoryInput::ATTRIBUTE_TABLE, $id, $attributes);
            }

            return $large ? [$this->runs->create(CategoryRuns::KIND_RENAME, $id, \count($branch)), [$id]] : [null, $branch];
        });
        $this->runs->refresh($refresh);

        return $runId;
    }

    /**
     * Moves a category with everything below it behind $previousId (null: to the first place) below $parentId, or
     * sorts it within its parent.
     *
     * @return int|null run that finishes the move of a large branch
     */
    public function move(int $id, int $parentId, ?int $previousId): ?int
    {
        return $this->lock->run(function () use ($id, $parentId, $previousId): ?int {
            $row = $this->details->row($id) ?? throw ProblemException::notFound('Unknown category.');
            $oldParent = (int) $row['parent'];
            $moved = $oldParent !== $parentId;
            $target = $this->category($parentId, 'parentId');
            $branch = [];
            $path = '';
            if ($moved) {
                $shops = $this->details->shopsOf($id);
                if ($shops !== []) {
                    throw self::conflict('The category is the main category of a shop.', 'main_category', ['shops' => $shops]);
                }
                $branch = $this->paths->subtree($id);
                if (\in_array($parentId, $branch, true)) {
                    throw ProblemException::invalidFields([['field' => 'parentId', 'code' => 'own_branch']]);
                }
                $path = $parentId === self::ROOT ? '' : CategoryPaths::path([$parentId, ...$this->paths->ancestors($parentId)]);
                if (!$this->paths->fits($id, $path)) {
                    throw ProblemException::invalidFields([['field' => 'parentId', 'code' => 'too_deep']]);
                }
            }
            $order = $this->order($id, $parentId, $previousId);
            $large = $moved && $this->runs->isLarge($branch);

            $runId = $this->transactional(function () use ($id, $target, $moved, $path, $order, $branch, $large): ?int {
                $changed = array_filter($this->models->getRepository(Category::class)->findBy(['id' => array_keys($order)]), static fn (Category $category): bool => $category->getId() === $id || $category->getPosition() !== $order[$category->getId()]);
                foreach ($changed as $category) {
                    $category->setPosition($order[$category->getId()]);
                    if ($moved && $category->getId() === $id) {
                        $category->setParent($target);
                        $category->internalSetPath($path);
                    }
                }
                if ($moved) {
                    // The core would rebuild the whole branch within the request; paths and articles follow below
                    $this->subscriber->disableForNextFlush();
                }
                $this->models->flush();
                if (!$moved) {
                    return null;
                }
                $this->paths->moveBelow($id, $path);
                if ($large) {
                    return $this->runs->create(CategoryRuns::KIND_MOVE, $id, \count($branch));
                }
                foreach ($branch as $category) {
                    $this->paths->repair($category);
                }

                return null;
            });
            if ($moved) {
                $this->runs->refresh(array_values(array_unique([...($large ? [$id] : $branch), ...array_diff([$oldParent, $parentId], [self::ROOT])])));
            }

            return $runId;
        });
    }

    /**
     * Repairs paths, articles shown and SEO URLs of a branch ({@see self::ROOT}: the whole tree) in the background.
     * Runs of the branch that stopped after an error go on as well.
     */
    public function rebuild(int $id): int
    {
        $branch = $this->paths->subtree($id);
        if ($branch === []) {
            throw ProblemException::notFound('Unknown category.');
        }
        $this->runs->recover($branch);
        $open = $this->runs->openRun($id);

        return $open !== null && $this->runs->isWaiting($open) ? $open : $this->runs->create(CategoryRuns::KIND_REBUILD, $id, \count($branch));
    }

    /**
     * Deletes a category with everything below it and what belongs only to these categories.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->lock->run(function () use ($id, $force, $context): void {
            $row = $this->details->row($id) ?? throw ProblemException::notFound('Unknown category.');
            $this->transactional(function () use ($id, $force, $context): void {
                $branch = $this->paths->subtree($id);
                // The check goes by the paths, deleting by the parents: a wrong path must not hide a shop or blog article
                foreach ($branch as $category) {
                    $this->paths->repairPath($category);
                }
                $this->usages->assertDeletable('category', $id, $force, $context);
                foreach ($this->models->getRepository(Banner::class)->findBy(['categoryId' => $branch]) as $banner) {
                    $this->models->remove($banner);
                }
                // Each one instead of the cascade of the model, which only knows the children it has loaded
                foreach ($this->models->getRepository(Category::class)->findBy(['id' => $branch]) as $category) {
                    $this->models->remove($category);
                }
                $this->models->flush();
                foreach ($branch as $deleted) {
                    $this->translation->delete(null, 'category', $deleted);
                    $this->translation->delete(null, CategoryInput::ATTRIBUTE_TABLE, $deleted);
                }
                // Assignments without a model or without a relation to the category
                foreach (['s_articles_categories_seo' => 'category_id', 's_categories_manual_sorting' => 'category_id', 's_export_categories' => 'categoryID', 's_premium_dispatch_categories' => 'categoryID'] as $table => $column) {
                    $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE %s IN (?)', $table, $column), [$branch], [ArrayParameterType::INTEGER]);
                }
            });
            $parent = (int) $row['parent'];
            if ($parent !== self::ROOT) {
                $this->runs->refresh([$parent]);
            }
        });
    }

    /**
     * @param array<string, mixed> $values
     */
    private function apply(Category $category, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'name' => $category->setName($value),
                'active' => $category->setActive($value),
                'blog' => $category->setBlog($value),
                'hideTop' => $category->setHideTop($value),
                'external' => $category->setExternal($value),
                'externalTarget' => $category->setExternalTarget((string) $value),
                'template' => $category->setTemplate($value),
                'productBoxLayout' => $category->setProductBoxLayout($value),
                'streamId' => $category->setStream($value !== null ? $this->models->find(ProductStream::class, $value) : null),
                'mediaId' => $category->setMedia($value !== null ? $this->models->find(Media::class, $value) : null),
                'cmsHeadline' => $category->setCmsHeadline($value),
                'cmsText' => $category->setCmsText($value),
                'metaTitle' => $category->setMetaTitle($value),
                'metaDescription' => $category->setMetaDescription($value),
                'metaKeywords' => $category->setMetaKeywords($value),
                'shopIds' => $category->setShops($value !== [] ? '|' . implode('|', array_unique($value)) . '|' : null),
                'blockedCustomerGroupIds' => $category->setCustomerGroups(new ArrayCollection($this->models->getRepository(Group::class)->findBy(['id' => $value]))),
                default => null,
            };
        }
        $category->setChanged(new DateTime());
    }

    /**
     * New positions of the categories below the target.
     *
     * @return array<int, int> category => position
     */
    private function order(int $id, int $parentId, ?int $previousId): array
    {
        // The order of the tree (CategoryTree)
        $siblings = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_categories WHERE parent = ? AND id <> ? ORDER BY position, description, id', [$parentId, $id]));
        $place = 0;
        if ($previousId !== null) {
            $index = array_search($previousId, $siblings, true);
            if ($index === false) {
                throw ProblemException::invalidFields([['field' => 'previousId', 'code' => 'not_found']]);
            }
            $place = $index + 1;
        }
        array_splice($siblings, $place, 0, [$id]);

        return array_flip($siblings);
    }

    private function category(int $id, string $field): Category
    {
        $category = $this->models->find(Category::class, $id);
        if ($category instanceof Category) {
            return $category;
        }
        throw $field === 'id' ? ProblemException::notFound('Unknown category.') : ProblemException::invalidFields([['field' => $field, 'code' => 'not_found']]);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $extensions
     */
    private static function conflict(string $detail, string $code, array $extensions = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => $code] + $extensions);
    }
}
