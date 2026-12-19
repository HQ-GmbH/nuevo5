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

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use JsonException;
use Nuevo5\AdminApi\Article\ArticleFilterFields;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Filter\ConditionTree;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filter builder and filter templates of the article overview (step C3c12, docs/BACKEND-ARCHITEKTUR.md), in place of
 * the query language and the saved filters of the Ext JS module (s_multi_edit_filter, which are not taken over).
 *
 * The fields of the builder come from {@see ArticleFilterFields}; GET /articles takes the conditions as query
 * parameter "conditions". Templates keep the conditions under a name, for the backend user who saved them or for
 * everyone (public).
 *
 * Privileges of the resource "articlelist", as in the Ext JS module: reading "read", saving a new template
 * "createFilters", changing "editFilters", deleting "deleteFilters". A template becomes public only with
 * "editFilters" (decided 19.12.2026: public only with the right to change filters); public templates can be changed
 * and deleted by everyone with the privilege, private ones only by their owner. Integrations (access tokens, C1d)
 * have no user and can only save public templates.
 */
final class ArticleFilterTemplateController
{
    public const TABLE = 's_nuevo5_article_filter_templates';

    public const MAX_NAME = 100;

    /**
     * Templates per user and in public, so that the list stays usable.
     */
    public const MAX_TEMPLATES = 200;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleFilterFields $filterFields,
    ) {
    }

    /**
     * Fields of the filter builder with their operators, and what the user may do with templates.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/filter-fields', methods: ['GET'], name: 'articles.filter_fields', acl: 'articlelist:read')]
    public function fields(Request $request, AdminApiContext $context): array
    {
        return [
            'fields' => $this->filterFields->tree($context->getIdentity()->locale ?? null)->describe(),
            'maxConditions' => ConditionTree::MAX_CONDITIONS,
            'maxDepth' => ConditionTree::MAX_DEPTH,
            'maxValues' => ConditionTree::MAX_VALUES,
            'canCreate' => $context->isAllowed('articlelist', 'createFilters'),
            'canEdit' => $context->isAllowed('articlelist', 'editFilters'),
            'canDelete' => $context->isAllowed('articlelist', 'deleteFilters'),
        ];
    }

    /**
     * Templates of the user and public templates, by name; with the names of the categories they use (a JSON object
     * keyed by category id, also when empty).
     *
     * @return array{items: list<array<string, mixed>>, categoryNames: stdClass}
     */
    #[AdminRoute(path: '/articles/filter-templates', methods: ['GET'], name: 'articles.filter_templates', acl: 'articlelist:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $userId = self::userId($context);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, conditions, user_id, public, created_at, changed_at FROM ' . self::TABLE . '
             WHERE public = 1 OR (user_id IS NOT NULL AND user_id = ?)
             ORDER BY name, id',
            [$userId ?? 0]
        );
        $items = array_map(fn (array $row): array => $this->present($row, $context), $rows);

        // Names of the categories in the conditions, so that the builder can show them without searching
        $categoryIds = [];
        foreach ($items as $item) {
            $result = $this->filterFields->tree()->parse($item['conditions']);
            foreach ($result['group']?->valuesOf('category') ?? [] as $id) {
                if (\is_int($id)) {
                    $categoryIds[$id] = true;
                }
            }
        }
        $names = new stdClass();
        if ($categoryIds !== []) {
            foreach ($this->connection->fetchAllKeyValue('SELECT id, description FROM s_categories WHERE id IN (?)', [array_keys($categoryIds)], [ArrayParameterType::INTEGER]) as $id => $name) {
                $names->{(string) $id} = (string) $name;
            }
        }

        return ['items' => $items, 'categoryNames' => $names];
    }

    /**
     * Saves the conditions under a name; "public" (default false) needs articlelist/editFilters.
     */
    #[AdminRoute(path: '/articles/filter-templates', methods: ['POST'], name: 'articles.filter_templates.create', acl: 'articlelist:createFilters')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        self::refuseUnknown($body);
        $errors = [];
        $name = self::name($body['name'] ?? null, $errors);
        $public = $body['public'] ?? false;
        if (!\is_bool($public)) {
            $errors[] = ['field' => 'public', 'code' => 'type'];
            $public = false;
        }
        $conditions = $this->conditions($body['conditions'] ?? null, $errors);
        $userId = self::userId($context);
        if (!$public && $userId === null) {
            $errors[] = ['field' => 'public', 'code' => 'user_required'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($public && !$context->isAllowed('articlelist', 'editFilters')) {
            throw ProblemException::forbidden('Public filter templates need the privilege articlelist/editFilters.');
        }
        $count = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ' . ($public ? 'public = 1' : 'public = 0 AND user_id = ?'),
            $public ? [] : [$userId]
        );
        if ($count >= self::MAX_TEMPLATES) {
            throw new ProblemException(409, 'Conflict', sprintf('At most %d filter templates.', self::MAX_TEMPLATES), 'about:blank', [], null, ['code' => 'too_many']);
        }

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->connection->insert(self::TABLE, [
            'name' => $name,
            'conditions' => $conditions,
            'user_id' => $userId,
            'public' => $public ? 1 : 0,
            'created_at' => $now,
            'changed_at' => $now,
        ]);

        return ResponseFactory::json($this->present($this->find((int) $this->connection->lastInsertId(), $context), $context), Response::HTTP_CREATED);
    }

    /**
     * Renames a template, replaces its conditions or makes it public or private (each optional).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/filter-templates/{id}', methods: ['PUT'], name: 'articles.filter_templates.update', acl: 'articlelist:editFilters', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $template = $this->find((int) $request->attributes->get('id'), $context);
        $body = JsonBody::decode($request);
        self::refuseUnknown($body);
        $errors = [];
        $data = [];
        if (\array_key_exists('name', $body)) {
            $data['name'] = self::name($body['name'], $errors);
        }
        if (\array_key_exists('conditions', $body)) {
            $data['conditions'] = $this->conditions($body['conditions'], $errors);
        }
        if (\array_key_exists('public', $body)) {
            if (!\is_bool($body['public'])) {
                $errors[] = ['field' => 'public', 'code' => 'type'];
            } elseif (!$body['public'] && $template['user_id'] === null) {
                // A template without owner (saved by an integration) cannot become private
                $errors[] = ['field' => 'public', 'code' => 'user_required'];
            } else {
                $data['public'] = $body['public'] ? 1 : 0;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($data !== []) {
            $data['changed_at'] = (new DateTimeImmutable())->format('Y-m-d H:i:s');
            $this->connection->update(self::TABLE, $data, ['id' => (int) $template['id']]);
        }

        return $this->present($this->find((int) $template['id'], $context), $context);
    }

    #[AdminRoute(path: '/articles/filter-templates/{id}', methods: ['DELETE'], name: 'articles.filter_templates.delete', acl: 'articlelist:deleteFilters', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $template = $this->find((int) $request->attributes->get('id'), $context);
        $this->connection->delete(self::TABLE, ['id' => (int) $template['id']]);

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * A template the user may see: public, or private of the user. Others are unknown (404).
     *
     * @return array<string, mixed>
     */
    private function find(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative('SELECT id, name, conditions, user_id, public, created_at, changed_at FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
        $userId = self::userId($context);
        if ($row === false || ((int) $row['public'] !== 1 && ($userId === null || (int) $row['user_id'] !== $userId))) {
            throw ProblemException::notFound('Unknown filter template.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function present(array $row, AdminApiContext $context): array
    {
        try {
            $conditions = json_decode((string) $row['conditions'], true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $conditions = null;
        }
        $userId = self::userId($context);
        $own = $userId !== null && $row['user_id'] !== null && (int) $row['user_id'] === $userId;

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'conditions' => \is_array($conditions) ? $conditions : ['match' => 'all', 'conditions' => []],
            'public' => (int) $row['public'] === 1,
            'own' => $own,
            'createdAt' => self::dateTime($row['created_at']),
            'changedAt' => self::dateTime($row['changed_at']),
            'canEdit' => $context->isAllowed('articlelist', 'editFilters'),
            'canDelete' => $context->isAllowed('articlelist', 'deleteFilters'),
        ];
    }

    /**
     * Checked conditions as JSON to store (normalised), or '' with errors.
     *
     * @param list<array{field: string, code: string}> $errors
     */
    private function conditions(mixed $input, array &$errors): string
    {
        $result = $this->filterFields->tree()->parse($input);
        if ($result['group'] === null) {
            array_push($errors, ...($result['errors'] !== [] ? $result['errors'] : [['field' => 'conditions', 'code' => 'type']]));

            return '';
        }
        if ($result['group']->isEmpty()) {
            $errors[] = ['field' => 'conditions', 'code' => 'required'];

            return '';
        }

        return (string) json_encode($result['group']->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private static function name(mixed $value, array &$errors): string
    {
        if (!\is_string($value)) {
            $errors[] = ['field' => 'name', 'code' => $value === null ? 'required' : 'type'];

            return '';
        }
        $value = trim($value);
        if ($value === '') {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        } elseif (mb_strlen($value) > self::MAX_NAME) {
            $errors[] = ['field' => 'name', 'code' => 'length'];
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function refuseUnknown(array $body): void
    {
        $errors = [];
        foreach (array_keys($body) as $key) {
            if (!\in_array($key, ['name', 'conditions', 'public'], true)) {
                $errors[] = ['field' => (string) $key, 'code' => 'unknown'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    /**
     * Backend user of the session, null for integrations (access tokens have no user).
     */
    private static function userId(AdminApiContext $context): ?int
    {
        $id = (int) ($context->getIdentity()->id ?? 0);

        return $context->getIntegrationTokenId() === null && $id > 0 ? $id : null;
    }

    private static function dateTime(mixed $value): ?string
    {
        $date = \is_string($value) ? date_create_immutable($value) : false;

        return $date === false ? null : $date->format(DATE_ATOM);
    }
}
