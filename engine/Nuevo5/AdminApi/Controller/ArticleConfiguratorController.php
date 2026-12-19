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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\ArticleConfigurator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleVariantInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Configurator\Group;
use Shopware\Models\Article\Configurator\Option;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Configurator of the article page (step C3c6, docs/BACKEND-ARCHITEKTUR.md), as the tab "Varianten" of the Ext JS
 * article module: groups and options (shared by all articles; create, rename, delete unused ones), the
 * configurator of an article (selected groups and options in their order, type standard/selection/picture,
 * dependencies, price variations) and stored configurator sets (load a public set, save the own set as a public
 * one). Writing goes through the Doctrine models of the core ({@see ArticleConfigurator}).
 *
 * Privileges of the resource "article": "read" to read, "save" to change, "delete" to delete groups and options. The
 * Ext JS controller checked no privilege for these actions; its module showed the buttons with "save".
 */
final class ArticleConfiguratorController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ArticleConfigurator $configurator,
    ) {
    }

    /**
     * All configurator groups with their options, in the order of the shop.
     *
     * @return array{groups: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/configurator/groups', methods: ['GET'], name: 'articles.configurator.groups', acl: 'article:read')]
    public function groups(Request $request, AdminApiContext $context): array
    {
        return ['groups' => $this->configurator->groups()];
    }

    /**
     * Creates a configurator group ("Gruppe anlegen"); the name must not exist yet.
     */
    #[AdminRoute(path: '/articles/configurator/groups', methods: ['POST'], name: 'articles.configurator.groups.create', acl: 'article:save')]
    public function createGroup(Request $request, AdminApiContext $context): Response
    {
        $values = $this->groupInput(JsonBody::decode($request), null);
        $group = new Group();
        $group->setName($values['name'] ?? '');
        $group->setDescription($values['description'] ?? null);
        $group->setPosition((int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), -1) + 1 FROM s_article_configurator_groups'));
        $this->models->persist($group);
        $this->models->flush();
        $id = (int) $group->getId();
        $this->models->clear();

        return ResponseFactory::json($this->group($id), 201);
    }

    /**
     * Changes name and description of a group (Ext JS: "Gruppe bearbeiten"); it changes for all articles.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/configurator/groups/{id}', methods: ['PUT'], name: 'articles.configurator.groups.update', acl: 'article:save', requirements: self::ID)]
    public function updateGroup(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $group = $this->models->find(Group::class, $id);
        if (!$group instanceof Group) {
            throw ProblemException::notFound('Unknown configurator group.');
        }
        $values = $this->groupInput(JsonBody::decode($request), $id);
        if (isset($values['name'])) {
            $group->setName($values['name']);
        }
        if (\array_key_exists('description', $values)) {
            $group->setDescription($values['description']);
        }
        $this->models->flush();
        $this->models->clear();

        return $this->group($id);
    }

    /**
     * Deletes a group with its options. Groups used by variants or configurator sets answer 409 (code "in_use",
     * with up to ten article numbers); the Ext JS module only checked the variants.
     */
    #[AdminRoute(path: '/articles/configurator/groups/{id}', methods: ['DELETE'], name: 'articles.configurator.groups.delete', acl: 'article:delete', requirements: self::ID)]
    public function deleteGroup(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $group = $this->models->find(Group::class, $id);
        if (!$group instanceof Group) {
            throw ProblemException::notFound('Unknown configurator group.');
        }
        $this->refuseInUse(
            'SELECT d.ordernumber FROM s_article_configurator_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_articles_details d ON d.id = r.article_id
             WHERE o.group_id = ? ORDER BY d.ordernumber LIMIT 10',
            'SELECT COUNT(*) FROM s_article_configurator_set_group_relations WHERE group_id = ?',
            $id
        );
        $this->models->remove($group);
        $this->models->flush();
        $this->models->clear();

        return new Response(null, 204);
    }

    /**
     * Creates an option of a group ("Option anlegen"); the name must not exist in the group yet.
     */
    #[AdminRoute(path: '/articles/configurator/groups/{id}/options', methods: ['POST'], name: 'articles.configurator.options.create', acl: 'article:save', requirements: self::ID)]
    public function createOption(Request $request, AdminApiContext $context): Response
    {
        $groupId = (int) $request->attributes->get('id');
        $group = $this->models->find(Group::class, $groupId);
        if (!$group instanceof Group) {
            throw ProblemException::notFound('Unknown configurator group.');
        }
        $name = $this->optionName(JsonBody::decode($request), $groupId, null);
        $option = new Option();
        $option->setName($name);
        $option->setGroup($group);
        $option->setPosition((int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), -1) + 1 FROM s_article_configurator_options WHERE group_id = ?', [$groupId]));
        $this->models->persist($option);
        $this->models->flush();
        $id = (int) $option->getId();
        $this->models->clear();

        return ResponseFactory::json(['id' => $id, 'groupId' => $groupId, 'name' => $name, 'position' => $option->getPosition()], 201);
    }

    /**
     * Renames an option (Ext JS: "Option bearbeiten"); it changes for all articles.
     *
     * @return array{id: int, groupId: int, name: string, position: int}
     */
    #[AdminRoute(path: '/articles/configurator/options/{id}', methods: ['PUT'], name: 'articles.configurator.options.update', acl: 'article:save', requirements: self::ID)]
    public function updateOption(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $option = $this->models->find(Option::class, $id);
        if (!$option instanceof Option) {
            throw ProblemException::notFound('Unknown configurator option.');
        }
        $groupId = (int) $this->connection->fetchOne('SELECT group_id FROM s_article_configurator_options WHERE id = ?', [$id]);
        $option->setName($this->optionName(JsonBody::decode($request), $groupId, $id));
        $this->models->flush();
        $result = ['id' => $id, 'groupId' => $groupId, 'name' => (string) $option->getName(), 'position' => (int) $option->getPosition()];
        $this->models->clear();

        return $result;
    }

    /**
     * Deletes an option. Options used by variants or configurator sets answer 409 (code "in_use").
     */
    #[AdminRoute(path: '/articles/configurator/options/{id}', methods: ['DELETE'], name: 'articles.configurator.options.delete', acl: 'article:delete', requirements: self::ID)]
    public function deleteOption(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $option = $this->models->find(Option::class, $id);
        if (!$option instanceof Option) {
            throw ProblemException::notFound('Unknown configurator option.');
        }
        $this->refuseInUse(
            'SELECT d.ordernumber FROM s_article_configurator_option_relations r
             INNER JOIN s_articles_details d ON d.id = r.article_id
             WHERE r.option_id = ? ORDER BY d.ordernumber LIMIT 10',
            'SELECT COUNT(*) FROM s_article_configurator_set_option_relations WHERE option_id = ?',
            $id
        );
        $this->models->remove($option);
        $this->models->flush();
        $this->models->clear();

        return new Response(null, 204);
    }

    /**
     * Public configurator sets ("Konfigurator laden"), with their groups and options.
     *
     * @return array{sets: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/articles/configurator/sets', methods: ['GET'], name: 'articles.configurator.sets', acl: 'article:read')]
    public function sets(Request $request, AdminApiContext $context): array
    {
        $sets = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, type FROM s_article_configurator_sets WHERE public = 1 ORDER BY name, id') as $row) {
            $sets[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'type' => (int) $row['type'], 'groups' => $this->configurator->selection((int) $row['id'])];
        }

        return ['sets' => $sets];
    }

    /**
     * The configurator of an article: set, selected groups and options, dependencies and price variations.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/configurator', methods: ['GET'], name: 'articles.configurator', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Saves the configurator of an article: "groups" (in their order, each with the selected options in their order)
     * replaces the selection; "type", "name" and "public" ("Konfigurator speichern" as a public set),
     * "dependencies" and "priceVariations" replace the stored ones. Creates the set if the article has none. Variants
     * are not changed; they follow with the generation (POST /articles/{id}/variants/generate).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/configurator', methods: ['PUT'], name: 'articles.configurator.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = $this->articleId($request);
        $set = $this->configurator->set($id);
        $current = $set !== null ? array_merge([], ...array_map(
            static fn (array $group): array => array_column($group['options'], 'id'),
            $this->configurator->selection($set['id'])
        )) : [];
        $checked = ArticleVariantInput::configurator(JsonBody::decode($request), $this->configurator->known(), $current);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $this->transaction(fn () => $this->configurator->save($id, $checked['values']));

        return $this->load($id, $context);
    }

    /**
     * Loads a public configurator set into the article ("Konfigurator laden"): the article gets a copy of its groups,
     * options and type. As in the Ext JS module only without variants besides the main variant (409, code
     * "variants_exist"; delete them first with POST /articles/{id}/variants/delete).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/configurator/load-set', methods: ['POST'], name: 'articles.configurator.load_set', acl: 'article:save', requirements: self::ID)]
    public function loadSet(Request $request, AdminApiContext $context): array
    {
        $id = $this->articleId($request);
        $body = JsonBody::decode($request);
        $setId = $body['setId'] ?? null;
        if (!\is_int($setId) || $this->connection->fetchOne('SELECT 1 FROM s_article_configurator_sets WHERE id = ? AND public = 1', [$setId]) === false) {
            throw ProblemException::invalidFields([['field' => 'setId', 'code' => 'option']]);
        }
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID WHERE a.id = ? AND d.id <> a.main_detail_id', [$id]) > 0) {
            throw new ProblemException(409, 'Conflict', 'Delete the variants before loading a configurator set.', 'about:blank', [], null, ['code' => 'variants_exist']);
        }
        $this->transaction(fn () => $this->configurator->load($id, $setId));

        return $this->load($id, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $article = $this->connection->fetchAssociative(
            'SELECT a.id, a.main_detail_id, t.tax FROM s_articles a LEFT JOIN s_core_tax t ON t.id = a.taxID WHERE a.id = ?',
            [$id]
        );
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $set = $this->configurator->set($id);

        return [
            'articleId' => $id,
            'set' => $set !== null ? ['id' => $set['id'], 'name' => $set['name'], 'type' => $set['type'], 'public' => $set['public']] : null,
            'groups' => $set !== null ? $this->configurator->selection($set['id']) : [],
            'dependencies' => $set !== null ? $this->configurator->dependencies($set['id']) : [],
            'priceVariations' => $set !== null ? $this->configurator->priceVariations($set['id']) : [],
            'taxRate' => (float) $article['tax'],
            'mainVariantId' => (int) $article['main_detail_id'] > 0 ? (int) $article['main_detail_id'] : null,
            'variantCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details WHERE articleID = ?', [$id]),
            'canSave' => $context->isAllowed('article', 'save'),
            'canDelete' => $context->isAllowed('article', 'delete'),
        ];
    }

    private function articleId(Request $request): int
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT 1 FROM s_articles WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown article.');
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function group(int $id): array
    {
        foreach ($this->configurator->groups() as $group) {
            if ($group['id'] === $id) {
                return $group;
            }
        }
        throw ProblemException::notFound('Unknown configurator group.');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{name?: string, description?: string|null}
     */
    private function groupInput(array $body, ?int $id): array
    {
        $errors = [];
        $values = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['name', 'description'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        if (\array_key_exists('name', $body) || $id === null) {
            $name = $body['name'] ?? null;
            $name = \is_string($name) ? trim($name) : $name;
            if (!\is_string($name)) {
                $errors[] = ['field' => 'name', 'code' => $name === null ? 'required' : 'type'];
            } elseif ($name === '') {
                $errors[] = ['field' => 'name', 'code' => 'required'];
            } elseif (mb_strlen($name) > 255) {
                $errors[] = ['field' => 'name', 'code' => 'length'];
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_article_configurator_groups WHERE name = ? AND id <> ?', [$name, $id ?? 0]) !== false) {
                // The REST API finds groups by name; two groups with one name could not be told apart
                $errors[] = ['field' => 'name', 'code' => 'taken'];
            } else {
                $values['name'] = $name;
            }
        }
        if (\array_key_exists('description', $body)) {
            $description = $body['description'];
            if ($description !== null && !\is_string($description)) {
                $errors[] = ['field' => 'description', 'code' => 'type'];
            } elseif (\is_string($description) && mb_strlen($description) > 65535) {
                $errors[] = ['field' => 'description', 'code' => 'length'];
            } else {
                $values['description'] = \is_string($description) && trim($description) !== '' ? trim($description) : null;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function optionName(array $body, int $groupId, ?int $id): string
    {
        foreach (array_keys($body) as $name) {
            if ($name !== 'name') {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
        }
        $name = $body['name'] ?? null;
        $name = \is_string($name) ? trim($name) : $name;
        $code = match (true) {
            !\is_string($name) => $name === null ? 'required' : 'type',
            $name === '' => 'required',
            mb_strlen($name) > 255 => 'length',
            $this->connection->fetchOne('SELECT 1 FROM s_article_configurator_options WHERE group_id = ? AND name = ? AND id <> ?', [$groupId, $name, $id ?? 0]) !== false => 'taken',
            default => null,
        };
        if ($code !== null) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => $code]]);
        }
        \assert(\is_string($name));

        return $name;
    }

    /**
     * 409 with code "in_use" if variants or configurator sets use a group or option.
     */
    private function refuseInUse(string $variantsSql, string $setsSql, int $id): void
    {
        $numbers = array_map('strval', $this->connection->fetchFirstColumn($variantsSql, [$id]));
        $sets = (int) $this->connection->fetchOne($setsSql, [$id]);
        if ($numbers !== [] || $sets > 0) {
            throw new ProblemException(409, 'Conflict', 'The group or option is used by variants or configurator sets.', 'about:blank', [], null, ['code' => 'in_use', 'numbers' => $numbers, 'sets' => $sets]);
        }
    }

    /**
     * @param callable(): void $action
     */
    private function transaction(callable $action): void
    {
        $this->connection->beginTransaction();
        try {
            $action();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }
}
