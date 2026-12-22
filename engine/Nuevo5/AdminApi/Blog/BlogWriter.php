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

namespace Nuevo5\AdminApi\Blog;

use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use RuntimeException;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Blog\Media as BlogMedia;
use Shopware\Models\Blog\Tag;
use Shopware\Models\Category\Category;
use Shopware\Models\Media\Media;
use Shopware\Models\User\User;
use Throwable;

/**
 * Creates, changes, copies and deletes blog articles through the models, so that the listeners of the core and of plugins
 * run as with the blog module of the Ext JS backend.
 *
 * Every change locks the row of the article first. Afterwards the pages of the former and the new category are renewed
 * and the SEO URL is written.
 */
final class BlogWriter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly BlogReader $articles,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly UsageCheck $usages,
        private readonly TranslationStore $translations,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     */
    public function create(array $body, AdminApiContext $context): int
    {
        [$id, $categoryId, $assigned] = $this->transactional(function () use ($body, $context): array {
            $checked = $this->check($body, null, $context);
            // Not visible in the shop before someone says so
            $values = $checked['values'] + ['active' => false, 'display_date' => date('Y-m-d H:i:s'), 'template' => '', 'description' => '', 'meta_title' => '', 'meta_keywords' => '', 'meta_description' => '', 'shop_ids' => null];
            $article = new Blog();
            $article->setViews(0);
            $this->apply($article, $values);
            $this->assign($article, $checked, ['tags' => [], 'mediaIds' => [], 'marked' => [], 'articleIds' => []]);
            $this->models->persist($article);
            $this->models->flush();
            $id = (int) $article->getId();
            // Also creates the row of the free text fields if none are sent
            $this->attributes->persist(BlogInput::ATTRIBUTE_TABLE, $id, $checked['attributes']);

            return [$id, (int) $values['category_id'], $checked['articleIds'] ?? []];
        });
        $this->renew($id, [$categoryId], $assigned);

        return $id;
    }

    /**
     * Changes the fields sent.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body, AdminApiContext $context): void
    {
        [$categories, $assigned] = $this->transactional(function () use ($id, $body, $context): array {
            $stored = $this->articles->row($id, true) ?? throw ProblemException::notFound('Unknown blog article.');
            $parts = $this->articles->parts($id);
            $body = ChangeGuard::check($this->articles->changed($stored, $parts), $body, 'The blog article was changed in the meantime.');
            $checked = $this->check($body, $stored, $context);
            $article = $this->model($id);
            $this->apply($article, $checked['values']);
            // Tags, pictures and free text fields are in other tables: without this, the article would be saved without
            // preUpdate and postUpdate, which plugins get for every save of the Ext JS module
            $this->models->getUnitOfWork()->scheduleForUpdate($article);
            $this->assign($article, $checked, $parts);
            $this->models->flush();
            if ($checked['attributes'] !== []) {
                $this->attributes->persist(BlogInput::ATTRIBUTE_TABLE, $id, $checked['attributes']);
            }

            // Without a former category the pages of the products already assigned carry no id of a category either
            $known = (int) $stored['category_id'] > 0 ? $parts['articleIds'] : [];

            return [[(int) $stored['category_id'], (int) ($checked['values']['category_id'] ?? 0)], array_diff($checked['articleIds'] ?? $parts['articleIds'], $known)];
        });
        $this->renew($id, $categories, $assigned);
    }

    /**
     * Copy with pictures, tags, articles, free text fields and translations. It is inactive and has no comments, no
     * calls and no translated title, which would hide its own.
     */
    public function duplicate(int $id, string $title): int
    {
        $checked = BlogInput::check(['title' => $title], ['title' => ''], [], []);
        $errors = trim($title) === '' ? [['field' => 'title', 'code' => 'required']] : $checked['errors'];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $title = (string) $checked['values']['title'];
        [$copyId, $categoryId, $assigned] = $this->transactional(function () use ($id, $title): array {
            $row = $this->articles->row($id, true) ?? throw ProblemException::notFound('Unknown blog article.');
            $parts = $this->articles->parts($id);
            $copy = new Blog();
            $copy->setViews(0);
            $this->apply($copy, ['title' => $title, 'active' => false] + $row);
            $this->assign($copy, ['tags' => $parts['tags'], 'mediaIds' => $this->existing('s_media', $parts['mediaIds']), 'previewMediaId' => null, 'articleIds' => $this->existing('s_articles', $parts['articleIds'])], ['tags' => [], 'mediaIds' => [], 'articleIds' => []] + $parts);
            $this->models->persist($copy);
            $this->models->flush();
            $copyId = (int) $copy->getId();

            if ($this->connection->fetchOne('SELECT 1 FROM s_blog_attributes WHERE blog_id = ?', [$id]) !== false) {
                $this->attributePersister->cloneAttribute(BlogInput::ATTRIBUTE_TABLE, $id, $copyId);
            } else {
                $this->attributes->persist(BlogInput::ATTRIBUTE_TABLE, $copyId, []);
            }
            $type = $this->translationType();
            $this->translations->copy($type, $id, $copyId);
            foreach ($this->translations->translatedShops($type, $copyId) as $shopId) {
                $this->translations->save($type, $copyId, $shopId, ['title' => null], [], static function (): void {
                });
            }

            return [$copyId, (int) $row['category_id'], $parts['articleIds']];
        });
        $this->renew($copyId, [$categoryId], $assigned);

        return $copyId;
    }

    /**
     * 409 with the places that link to the article, unless $force is true.
     *
     * @return bool false: there is no such article
     */
    public function delete(int $id, bool $force, AdminApiContext $context): bool
    {
        $categoryId = $this->remove($id, $force, $context);
        if ($categoryId !== null) {
            BlogPages::refresh($this->connection, $this->refresh, [$categoryId]);
        }

        return $categoryId !== null;
    }

    /**
     * Deletes several articles, each on its own: those something links to stay and are named in the answer.
     *
     * @param list<int> $ids
     *
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, name: string, forceable: bool}>}
     */
    public function deleteMany(array $ids, bool $force, AdminApiContext $context): array
    {
        $result = ['deleted' => [], 'notFound' => [], 'inUse' => []];
        $categories = [];
        try {
            foreach ($ids as $id) {
                try {
                    $categoryId = $this->remove($id, $force, $context);
                    $result[$categoryId === null ? 'notFound' : 'deleted'][] = $id;
                    $categories[] = $categoryId;
                } catch (ProblemException $exception) {
                    $problem = $exception->toArray();
                    if (($problem['code'] ?? null) !== 'in_use') {
                        throw $exception;
                    }
                    $result['inUse'][] = ['id' => $id, 'name' => (string) ($this->articles->row($id)['title'] ?? ''), 'forceable' => ($problem['forceable'] ?? false) === true];
                }
            }
        } finally {
            // Also after an error: the ones before it are deleted already
            BlogPages::refresh($this->connection, $this->refresh, $categories);
        }

        return $result;
    }

    /**
     * @return int|null category of the deleted article (0: none), null if there is no such article
     */
    private function remove(int $id, bool $force, AdminApiContext $context): ?int
    {
        return $this->transactional(function () use ($id, $force, $context): ?int {
            $row = $this->articles->row($id, true);
            if ($row === null) {
                return null;
            }
            $this->usages->assertDeletable('blog-article', $id, $force, $context);
            $this->translations->remove($this->translationType(), $id);
            // Comments, tags and links to pictures and articles go with the model
            $this->models->remove($this->model($id));
            $this->models->flush();

            return (int) $row['category_id'];
        });
    }

    /**
     * @param list<int>  $categoryIds
     * @param array<int> $assigned    newly assigned products: their pages do not carry the id of the category yet
     */
    private function renew(int $id, array $categoryIds, array $assigned = []): void
    {
        BlogPages::refresh($this->connection, $this->refresh, $categoryIds);
        $this->refresh->articles($assigned);
        $this->refresh->seo('blog-article', $id);
    }

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored
     *
     * @return array{values: array<string, string|int|bool|null>, tags: list<string>|null, mediaIds: list<int>|null, previewMediaId: int|null, articleIds: list<int>|null, attributes: array<string, mixed>}
     */
    private function check(array $body, ?array $stored, AdminApiContext $context): array
    {
        $shops = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
        $checked = BlogInput::check($body, $stored, $shops, array_column($this->articles->templates(), 'id'));
        $id = (int) ($stored['id'] ?? 0);
        $attributes = $this->attributes->validate($this->articles->attributeFields($context), $checked['attributes'], 'attributes.', BlogInput::ATTRIBUTE_TABLE, $id, $context);
        $errors = [...$checked['errors'], ...$attributes['errors']];

        $categoryId = $checked['values']['category_id'] ?? null;
        if ($categoryId !== null && $categoryId !== (int) ($stored['category_id'] ?? 0)) {
            $blog = $this->connection->fetchOne('SELECT blog FROM s_categories WHERE id = ?', [$categoryId]);
            if ((int) $blog !== 1) {
                $errors[] = ['field' => 'categoryId', 'code' => $blog === false ? 'not_found' : 'no_blog'];
            }
        }
        $authorId = $checked['values']['author_id'] ?? null;
        if ($authorId !== null && $authorId !== (int) ($stored['author_id'] ?? 0) && $this->connection->fetchOne('SELECT id FROM s_core_auth WHERE id = ?', [$authorId]) === false) {
            $errors[] = ['field' => 'authorId', 'code' => 'not_found'];
        }
        // Pictures and articles deleted meanwhile are left out only if they were assigned before
        $parts = $stored !== null ? $this->articles->parts($id) : ['mediaIds' => [], 'articleIds' => []];
        $sentMediaIds = $checked['mediaIds'] ?? $parts['mediaIds'];
        foreach (['mediaIds' => 's_media', 'articleIds' => 's_articles'] as $name => $table) {
            if ($checked[$name] === null) {
                continue;
            }
            $existing = $this->existing($table, $checked[$name]);
            if (array_diff($checked[$name], $existing, $parts[$name]) !== []) {
                $errors[] = ['field' => $name, 'code' => 'not_found'];
            }
            $checked[$name] = $existing;
        }
        if ($checked['mediaIds'] !== null && $this->connection->fetchOne("SELECT id FROM s_media WHERE id IN (?) AND id NOT IN (?) AND type NOT IN ('IMAGE', 'VECTOR') LIMIT 1", [[...$checked['mediaIds'], 0], [...$parts['mediaIds'], 0]], [ArrayParameterType::INTEGER, ArrayParameterType::INTEGER]) !== false) {
            $errors[] = ['field' => 'mediaIds', 'code' => 'not_image'];
        }
        // A picture deleted meanwhile is no error here: assign() marks the next one
        if ($checked['previewMediaId'] !== null && !\in_array($checked['previewMediaId'], $sentMediaIds, true)) {
            $errors[] = ['field' => 'previewMediaId', 'code' => 'not_found'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return [
            'values' => $checked['values'],
            'tags' => $checked['tags'],
            'mediaIds' => $checked['mediaIds'],
            'previewMediaId' => $checked['previewMediaId'],
            'articleIds' => $checked['articleIds'],
            'attributes' => $attributes['values'],
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> those with a record, in the same order
     */
    private function existing(string $table, array $ids): array
    {
        $found = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM ' . $table . ' WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]));

        return array_values(array_filter($ids, static fn (int $id): bool => \in_array($id, $found, true)));
    }

    /**
     * @param array<string, mixed> $values by column
     */
    private function apply(Blog $article, array $values): void
    {
        foreach ($values as $column => $value) {
            match ($column) {
                'title' => $article->setTitle((string) $value),
                'active' => $article->setActive((bool) $value),
                'short_description' => $article->setShortDescription((string) $value),
                'description' => $article->setDescription((string) $value),
                'display_date' => $article->setDisplayDate(new DateTime(str_starts_with((string) $value, '0000-00-00') ? 'now' : (string) $value)),
                'template' => $article->setTemplate((string) $value),
                'meta_title' => $article->setMetaTitle((string) $value),
                'meta_keywords' => $article->setMetaKeyWords((string) $value),
                'meta_description' => $article->setMetaDescription((string) $value),
                'shop_ids' => $article->setShopIds($value !== null ? (string) $value : null),
                'author_id' => $article->setAuthor($value !== null ? $this->models->find(User::class, $value) : null),
                'category_id' => $this->setCategory($article, (int) $value),
                default => null,
            };
        }
    }

    /**
     * The model maps the column twice: listeners read the id, the shop the category.
     */
    private function setCategory(Blog $article, int $id): void
    {
        $category = $id > 0 ? $this->models->find(Category::class, $id) : null;
        // A deleted category stays as it is stored
        if ($category !== null) {
            $article->setCategoryId($id);
            $article->setCategory($category);
        }
    }

    /**
     * Tags, pictures and articles. Exactly one picture is marked as preview, also for an article of the Ext JS module with
     * none or several.
     *
     * @param array{tags: list<string>|null, mediaIds: list<int>|null, previewMediaId: int|null, articleIds: list<int>|null, ...} $checked
     * @param array{tags: list<string>, mediaIds: list<int>, marked: list<int>, articleIds: list<int>}                            $stored
     */
    private function assign(Blog $article, array $checked, array $stored): void
    {
        if ($checked['tags'] !== null && $checked['tags'] !== $stored['tags']) {
            foreach ($article->getTags() as $tag) {
                $this->models->remove($tag);
            }
            $tags = [];
            foreach ($checked['tags'] as $name) {
                $tag = new Tag();
                $tag->setName($name);
                $tag->setBlog($article);
                $this->models->persist($tag);
                $tags[] = $tag;
            }
            $article->getTags()->clear();
            foreach ($tags as $tag) {
                $article->getTags()->add($tag);
            }
        }

        $mediaIds = $checked['mediaIds'] ?? $stored['mediaIds'];
        // A picture whose file was deleted cannot be the preview: lists would show none
        $preview = BlogInput::preview($this->existing('s_media', $mediaIds), $checked['previewMediaId'], $stored['marked']);
        if ($mediaIds === $stored['mediaIds']) {
            $seen = [];
            foreach ($article->getMedia() as $picture) {
                $id = (int) $picture->getMedia()->getId();
                $marked = $id === $preview && !isset($seen[$id]);
                $seen[$id] = true;
                if ((bool) $picture->getPreview() !== $marked) {
                    $picture->setPreview($marked);
                }
            }
        } else {
            // The shop shows the pictures in the order of their rows
            $article->getMedia()->clear();
            foreach ($mediaIds as $id) {
                $medium = $this->models->find(Media::class, $id);
                if ($medium === null) {
                    continue;
                }
                $picture = new BlogMedia();
                $picture->setBlog($article);
                $picture->setMedia($medium);
                $picture->setPreview($id === $preview);
                $article->getMedia()->add($picture);
            }
        }

        if ($checked['articleIds'] !== null && $checked['articleIds'] !== $stored['articleIds']) {
            $assigned = $article->getAssignedArticles();
            $assigned->clear();
            foreach ($checked['articleIds'] as $id) {
                $assigned->add($this->models->find(Article::class, $id));
            }
        }
    }

    private function translationType(): TranslationType
    {
        return $this->translationTypes->get('blog-article') ?? throw new RuntimeException('The translation type "blog-article" is missing.');
    }

    private function model(int $id): Blog
    {
        return $this->models->find(Blog::class, $id) ?? throw ProblemException::notFound('Unknown blog article.');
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
            $this->models->clear();
            throw $exception;
        }
    }
}
