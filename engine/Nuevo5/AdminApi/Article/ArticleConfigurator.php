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

namespace Nuevo5\AdminApi\Article;

use Doctrine\DBAL\Connection;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\Article\Configurator\Dependency;
use Shopware\Models\Article\Configurator\Group;
use Shopware\Models\Article\Configurator\Option;
use Shopware\Models\Article\Configurator\PriceVariation;
use Shopware\Models\Article\Configurator\Set;

/**
 * Configurator of an article (step C3c6, docs/BACKEND-ARCHITEKTUR.md): reading with DBAL, writing through the
 * Doctrine models of the core (Set, Group, Option, Dependency, PriceVariation), as the Ext JS article module does
 * (saveConfiguratorSetAction, saveConfiguratorDependencyAction, ArticlePriceVariation). The REST API has no resource
 * for dependencies and price variations.
 *
 * As in the Ext JS module, groups and options are shared by all articles, and so is their order (position): sorting
 * them for one article sorts them everywhere. Unlike there, a configurator set used by more than one article is
 * copied before it is changed, so that a change does not reach the other articles unnoticed.
 */
final class ArticleConfigurator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
    ) {
    }

    /**
     * All groups with their options, in the order of the shop.
     *
     * @return list<array{id: int, name: string, description: string|null, position: int, options: list<array{id: int, name: string, position: int}>}>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, description, position FROM s_article_configurator_groups ORDER BY position, name, id') as $row) {
            $groups[(int) $row['id']] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'description' => \is_string($row['description']) && $row['description'] !== '' ? $row['description'] : null,
                'position' => (int) $row['position'],
                'options' => [],
            ];
        }
        foreach ($this->connection->fetchAllAssociative('SELECT id, group_id, name, position FROM s_article_configurator_options ORDER BY position, name, id') as $row) {
            $groupId = (int) $row['group_id'];
            if (isset($groups[$groupId])) {
                $groups[$groupId]['options'][] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'position' => (int) $row['position']];
            }
        }

        return array_values($groups);
    }

    /**
     * @return array<int, list<int>> group id => option ids
     */
    public function known(): array
    {
        $known = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_article_configurator_groups') as $id) {
            $known[(int) $id] = [];
        }
        foreach ($this->connection->fetchAllAssociative('SELECT id, group_id FROM s_article_configurator_options') as $row) {
            if (isset($known[(int) $row['group_id']])) {
                $known[(int) $row['group_id']][] = (int) $row['id'];
            }
        }

        return $known;
    }

    /**
     * The configurator set of an article, or null.
     *
     * @return array{id: int, name: string, type: int, public: bool, articles: int}|null
     */
    public function set(int $articleId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT s.id, s.name, s.type, s.public, (SELECT COUNT(*) FROM s_articles o WHERE o.configurator_set_id = s.id) AS articles
             FROM s_articles a INNER JOIN s_article_configurator_sets s ON s.id = a.configurator_set_id WHERE a.id = ?',
            [$articleId]
        );
        if ($row === false) {
            return null;
        }

        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'type' => (int) $row['type'], 'public' => (int) $row['public'] === 1, 'articles' => (int) $row['articles']];
    }

    /**
     * Groups and options of a set, in the order of the shop (positions of the groups and options).
     *
     * @return list<array{id: int, name: string, options: list<array{id: int, name: string}>}>
     */
    public function selection(int $setId): array
    {
        $groups = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT g.id, g.name FROM s_article_configurator_set_group_relations r
             INNER JOIN s_article_configurator_groups g ON g.id = r.group_id
             WHERE r.set_id = ? ORDER BY g.position, g.name, g.id',
            [$setId]
        ) as $row) {
            $groups[(int) $row['id']] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'options' => []];
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT o.id, o.group_id, o.name FROM s_article_configurator_set_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             WHERE r.set_id = ? ORDER BY o.position, o.name, o.id',
            [$setId]
        ) as $row) {
            $groupId = (int) $row['group_id'];
            if (isset($groups[$groupId])) {
                $groups[$groupId]['options'][] = ['id' => (int) $row['id'], 'name' => (string) $row['name']];
            }
        }

        // A group without selected options does not take part, as in the Ext JS module
        return array_values(array_filter($groups, static fn (array $group): bool => $group['options'] !== []));
    }

    /**
     * @return list<array{parentId: int, childId: int}>
     */
    public function dependencies(int $setId): array
    {
        return array_map(
            static fn (array $row): array => ['parentId' => (int) $row['parent_id'], 'childId' => (int) $row['child_id']],
            $this->connection->fetchAllAssociative(
                'SELECT parent_id, child_id FROM s_article_configurator_dependencies WHERE configurator_set_id = ? AND parent_id IS NOT NULL AND child_id IS NOT NULL ORDER BY id',
                [$setId]
            )
        );
    }

    /**
     * @return list<array{options: list<int>, variation: float, isGross: bool}>
     */
    public function priceVariations(int $setId): array
    {
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT options, variation, is_gross FROM s_article_configurator_price_variations WHERE configurator_set_id = ? ORDER BY id',
            [$setId]
        ) as $row) {
            $options = array_values(array_map('intval', array_filter(explode('|', trim((string) $row['options'], '|')), 'ctype_digit')));
            if ($options !== []) {
                $result[] = ['options' => $options, 'variation' => (float) $row['variation'], 'isGross' => (int) $row['is_gross'] === 1];
            }
        }

        return $result;
    }

    /**
     * Option ids of every variant of an article.
     *
     * @return array<int, list<int>> variant id => option ids
     */
    public function variantOptions(int $articleId): array
    {
        $result = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_articles_details WHERE articleID = ?', [$articleId]) as $id) {
            $result[(int) $id] = [];
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT r.article_id, r.option_id FROM s_article_configurator_option_relations r
             INNER JOIN s_articles_details d ON d.id = r.article_id WHERE d.articleID = ?',
            [$articleId]
        ) as $row) {
            $result[(int) $row['article_id']][] = (int) $row['option_id'];
        }

        return $result;
    }

    /**
     * Saves the configurator of an article. Creates a set ("Set-<number>", not public) if the article has none and
     * copies a set that other articles use. Dependencies and price variations that name options no longer selected
     * are removed.
     *
     * @param array{type?: int, name?: string, public?: bool, groups?: list<array{id: int, options: list<int>}>, dependencies?: list<array{parentId: int, childId: int}>, priceVariations?: list<array{options: list<int>, variation: float, isGross: bool}>} $values
     */
    public function save(int $articleId, array $values): void
    {
        $article = $this->models->find(Product::class, $articleId);
        if (!$article instanceof Product) {
            throw new RuntimeException('Unknown article.');
        }
        $set = $article->getConfiguratorSet();
        if (!$set instanceof Set) {
            $set = new Set();
            $set->setName('Set-' . $this->mainNumber($articleId));
            $set->setPublic(false);
            $set->setType(0);
            $this->models->persist($set);
            $article->setConfiguratorSet($set);
        } elseif ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE configurator_set_id = ?', [$set->getId()]) > 1) {
            $set = $this->copy($set, $set->getName() . '-' . $this->mainNumber($articleId), false);
            $article->setConfiguratorSet($set);
        }

        if (isset($values['type'])) {
            $set->setType(self::type($values['type']));
        }
        if (isset($values['name'])) {
            $set->setName($values['name']);
        }
        if (isset($values['public'])) {
            $set->setPublic($values['public']);
        }
        if (isset($values['groups'])) {
            $set->getGroups()->clear();
            $set->getOptions()->clear();
            foreach ($values['groups'] as $groupPosition => $groupData) {
                $group = $this->models->find(Group::class, $groupData['id']);
                if (!$group instanceof Group) {
                    continue;
                }
                // As saveConfiguratorSetAction: the order of the article is the order of the shop
                $group->setPosition($groupPosition);
                $set->getGroups()->add($group);
                foreach ($groupData['options'] as $optionPosition => $optionId) {
                    $option = $this->models->find(Option::class, $optionId);
                    if ($option instanceof Option) {
                        $option->setPosition($optionPosition);
                        $set->getOptions()->add($option);
                    }
                }
            }
        }
        $this->models->flush();
        $setId = (int) $set->getId();

        $selected = array_map('intval', $this->connection->fetchFirstColumn('SELECT option_id FROM s_article_configurator_set_option_relations WHERE set_id = ?', [$setId]));
        $dependencies = $values['dependencies'] ?? $this->dependencies($setId);
        $variations = $values['priceVariations'] ?? $this->priceVariations($setId);
        $this->replaceRules(
            $set,
            array_values(array_filter($dependencies, static fn (array $rule): bool => \in_array($rule['parentId'], $selected, true) && \in_array($rule['childId'], $selected, true))),
            array_values(array_filter($variations, static fn (array $rule): bool => array_diff($rule['options'], $selected) === []))
        );
        $this->models->clear();
    }

    /**
     * Gives the article a copy of a set (groups, options and type, not public), as "Konfigurator laden" in the Ext JS
     * module; the name gets the number of the main variant. The previous set of the article is removed if no other
     * article uses it and it is not public.
     */
    public function load(int $articleId, int $setId): void
    {
        $article = $this->models->find(Product::class, $articleId);
        $source = $this->models->find(Set::class, $setId);
        if (!$article instanceof Product || !$source instanceof Set) {
            throw new RuntimeException('Unknown article or set.');
        }
        $previous = $article->getConfiguratorSet();
        $copy = $this->copy($source, $source->getName() . '-' . $this->mainNumber($articleId), false, false);
        $article->setConfiguratorSet($copy);
        $this->models->flush();
        if ($previous instanceof Set && !$previous->getPublic()
            && (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles WHERE configurator_set_id = ?', [$previous->getId()]) === 0) {
            $this->removeRules((int) $previous->getId());
            $this->models->remove($previous);
            $this->models->flush();
        }
        $this->models->clear();
    }

    /**
     * Gives a copied article a copy of the configurator of the source article (groups, options, type, dependencies,
     * price variations; not public), as duplicateArticleConfigurator of the Ext JS module, but through the models.
     * The variants are not copied: as there, they are generated again for the copy.
     */
    public function duplicate(int $sourceArticleId, int $targetArticleId): void
    {
        $source = $this->models->find(Product::class, $sourceArticleId);
        $target = $this->models->find(Product::class, $targetArticleId);
        $set = $source instanceof Product ? $source->getConfiguratorSet() : null;
        if (!$target instanceof Product || !$set instanceof Set) {
            return;
        }
        $target->setConfiguratorSet($this->copy($set, $set->getName() . '-' . $this->mainNumber($targetArticleId), false));
        $this->models->flush();
        $this->models->clear();
    }

    /**
     * Copy of a set with groups, options and type, and with dependencies and price variations if $rules; persisted
     * and flushed.
     */
    public function copy(Set $source, string $name, bool $public, bool $rules = true): Set
    {
        $copy = new Set();
        $copy->setName(mb_substr($name, 0, 255));
        $copy->setPublic($public);
        $copy->setType(self::type((int) $source->getType()));
        foreach ($source->getGroups() as $group) {
            $copy->getGroups()->add($group);
        }
        foreach ($source->getOptions() as $option) {
            $copy->getOptions()->add($option);
        }
        $this->models->persist($copy);
        $this->models->flush();
        if ($rules) {
            $this->replaceRules($copy, $this->dependencies((int) $source->getId()), $this->priceVariations((int) $source->getId()));
        }

        return $copy;
    }

    /**
     * @param list<array{parentId: int, childId: int}>                         $dependencies
     * @param list<array{options: list<int>, variation: float, isGross: bool}> $variations
     */
    private function replaceRules(Set $set, array $dependencies, array $variations): void
    {
        $this->removeRules((int) $set->getId());
        foreach ($dependencies as $rule) {
            $parent = $this->models->find(Option::class, $rule['parentId']);
            $child = $this->models->find(Option::class, $rule['childId']);
            if (!$parent instanceof Option || !$child instanceof Option) {
                continue;
            }
            $dependency = new Dependency();
            $dependency->setConfiguratorSet($set);
            $dependency->setParentOption($parent);
            $dependency->setChildOption($child);
            $this->models->persist($dependency);
        }
        foreach ($variations as $rule) {
            $options = $rule['options'];
            sort($options);
            $variation = new PriceVariation();
            $variation->setConfiguratorSet($set);
            // Format of the Ext JS module (ArticlePriceVariation::implodePriceVariation): "|1|5|"
            $variation->setOptions('|' . implode('|', $options) . '|');
            $variation->setVariation((string) $rule['variation']);
            $variation->setIsGross($rule['isGross'] ? 1 : 0);
            $this->models->persist($variation);
        }
        $this->models->flush();
    }

    private function mainNumber(int $articleId): string
    {
        return (string) $this->connection->fetchOne('SELECT d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?', [$articleId]);
    }

    private function removeRules(int $setId): void
    {
        foreach ($this->models->getRepository(Dependency::class)->findBy(['configuratorSet' => $setId]) as $dependency) {
            $this->models->remove($dependency);
        }
        foreach ($this->models->getRepository(PriceVariation::class)->findBy(['configuratorSet' => $setId]) as $variation) {
            $this->models->remove($variation);
        }
        $this->models->flush();
    }

    /**
     * @return 0|1|2
     */
    private static function type(int $type): int
    {
        return match ($type) {
            1 => 1,
            2 => 2,
            default => 0,
        };
    }
}
