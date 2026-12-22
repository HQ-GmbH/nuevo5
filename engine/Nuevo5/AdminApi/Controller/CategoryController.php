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
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Category\CategoryDetails;
use Nuevo5\AdminApi\Category\CategoryInput;
use Nuevo5\AdminApi\Category\CategoryWriter;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Master data of the categories: reading, creating, changing, moving and deleting (docs/backend/categories.md).
 * The tree and the search are in {@see CategoryTreeController}. The root of the tree (id 1) is no category for these
 * routes; only "rebuild" accepts it, for the whole tree.
 *
 * Privileges of the resource "category": "read", "create", "update" (also moving and rebuilding) and "delete".
 */
final class CategoryController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly CategoryDetails $details,
        private readonly CategoryInput $input,
        private readonly CategoryWriter $writer,
        private readonly Shopware_Components_Config $config,
    ) {
    }

    /**
     * Choices of the form; the free text fields are at GET /attributes/s_categories_attributes.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/form-options', methods: ['GET'], name: 'categories.form_options', acl: 'category:read')]
    public function formOptions(): array
    {
        return [
            'templates' => self::templates((string) $this->config->get('categoryTemplates')),
            'boxLayouts' => CategoryInput::BOX_LAYOUTS,
            'customerGroups' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, groupkey, description FROM s_core_customergroups ORDER BY description, id')
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}', methods: ['GET'], name: 'categories.detail', acl: 'category:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context, $request);
    }

    /**
     * Creates a category below "parentId" (1: a new main category). If it would take over the articles of its parent,
     * the answer is 409 (code "takes_articles") until "takeOverArticles" is true.
     */
    #[AdminRoute(path: '/categories', methods: ['POST'], name: 'categories.create', acl: 'category:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $parentId = $body['parentId'] ?? null;
        $takeOver = $body['takeOverArticles'] ?? false;
        unset($body['parentId'], $body['takeOverArticles']);
        $checked = $this->input->check($body, null, null, $context);
        $errors = $checked['errors'];
        if (!\is_int($parentId) || $parentId < 1) {
            $errors[] = ['field' => 'parentId', 'code' => $parentId === null ? 'required' : 'type'];
        }
        if (!\is_bool($takeOver)) {
            $errors[] = ['field' => 'takeOverArticles', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $created = $this->writer->create((int) $parentId, $checked['values'], $checked['attributes'], $takeOver);

        return ResponseFactory::json($this->load($created['id'], $context, $request), 201);
    }

    /**
     * Changes a category. Only the fields sent are changed. "changed" must be the value of the last read; otherwise
     * the answer is 409 (code "changed") unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/categories/{id}', methods: ['PUT'], name: 'categories.update', acl: 'category:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->writer->update($id, function (array $row) use ($body, $id, $context): array {
            $changed = (string) $row['changed'];
            $input = ChangeGuard::check($changed !== '' && !str_starts_with($changed, '0000') ? $changed : null, $body, 'The category was changed in the meantime.');
            $checked = $this->input->check($input, $this->details->values($row), $id, $context);
            if ($checked['errors'] !== []) {
                throw ProblemException::invalidFields($checked['errors']);
            }

            return ['values' => $checked['values'], 'attributes' => $checked['attributes']];
        });

        return $this->load($id, $context, $request);
    }

    /**
     * Moves or sorts a category: below "parentId" (1: top level), behind "previousId" (null: first place).
     *
     * @return array{id: int, parentId: int, runId: int|null}
     */
    #[AdminRoute(path: '/categories/{id}/position', methods: ['PUT'], name: 'categories.move', acl: 'category:update', requirements: self::ID)]
    public function move(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['parentId', 'previousId'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $parentId = $body['parentId'] ?? null;
        if (!\is_int($parentId) || $parentId < 1) {
            $errors[] = ['field' => 'parentId', 'code' => $parentId === null ? 'required' : 'type'];
        }
        $previousId = $body['previousId'] ?? null;
        if ($previousId !== null && !\is_int($previousId)) {
            $errors[] = ['field' => 'previousId', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['id' => $id, 'parentId' => (int) $parentId, 'runId' => $this->writer->move($id, (int) $parentId, $previousId)];
    }

    /**
     * Repairs the paths, the articles shown and the SEO URLs of a category and everything below it in the background;
     * id 1 stands for the whole tree. Answers 202 with the run (GET /background-runs/category_tree/{runId}).
     */
    #[AdminRoute(path: '/categories/{id}/rebuild', methods: ['POST'], name: 'categories.rebuild', acl: 'category:update', requirements: self::ID)]
    public function rebuild(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json(['runId' => $this->writer->rebuild((int) $request->attributes->get('id'))], 202);
    }

    /**
     * Deletes a category with everything below it. Without "force=1" the answer is 409 (code "in_use") with what is
     * affected; the main category of a shop, categories of blog articles and of product exports are never deleted.
     */
    #[AdminRoute(path: '/categories/{id}', methods: ['DELETE'], name: 'categories.delete', acl: 'category:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') ?? false, $context);

        return ResponseFactory::noContent();
    }

    /**
     * Setting "categoryTemplates": "file.tpl:Name;file.tpl:Name".
     *
     * @return list<array{file: string, name: string}>
     */
    public static function templates(string $setting): array
    {
        $templates = [];
        foreach (explode(';', $setting) as $entry) {
            [$file, $name] = array_map('trim', explode(':', $entry, 2)) + [1 => ''];
            if ($file !== '') {
                $templates[] = ['file' => $file, 'name' => $name !== '' ? $name : $file];
            }
        }

        return $templates;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context, Request $request): array
    {
        return $this->details->read($id, $context, $request) ?? throw ProblemException::notFound('Unknown category.');
    }
}
