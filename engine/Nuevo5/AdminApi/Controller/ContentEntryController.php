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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\ContentEntry\EntryField;
use Nuevo5\AdminApi\ContentEntry\EntryList;
use Nuevo5\AdminApi\ContentEntry\EntryManager;
use Nuevo5\AdminApi\ContentEntry\EntryType;
use Nuevo5\AdminApi\ContentEntry\EntryTypes;
use Nuevo5\AdminApi\ContentType\TypeRegistration;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entries of the content types (docs/backend/content-entries.md). Every type has a resource of its own, "custom<name>",
 * so the routes are open to every signed-in user and EntryTypes::get() checks the right of the type first.
 */
final class ContentEntryController
{
    private const NAME = ['name' => '[A-Za-z0-9][A-Za-z0-9_-]{0,99}'];
    private const ENTRY = self::NAME + ['id' => '[1-9][0-9]{0,9}'];
    private const MAX_DELETE = 100;

    public function __construct(
        private readonly EntryTypes $types,
        private readonly EntryList $entries,
        private readonly EntryManager $manager,
        private readonly TypeRegistration $registration,
    ) {
    }

    /**
     * Fields, groups and texts of the form, in the language of the user. "classicFields" have no input here.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-entries/{name}/form', methods: ['GET'], name: 'content_entries.form', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME)]
    public function form(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request, 'read', $context);
        $groups = [];
        $groupOf = [];
        foreach ($type->groups as $index => $group) {
            if ($group['fields'] === []) {
                continue;
            }
            $groups[] = ['name' => 'group' . $index, 'label' => $group['label']];
            $groupOf += array_fill_keys($group['fields'], 'group' . $index);
        }
        $fields = [];
        $classic = [];
        foreach ($type->fields as $name => $field) {
            $input = $field->input();
            if ($input !== null) {
                $fields[] = $input + ['group' => $groupOf[$name] ?? null, 'listed' => $field->listed];
            } else {
                $classic[] = ['name' => $field->name, 'label' => $field->label, 'type' => $field->type->name, 'known' => $field->type->known, 'required' => $field->required, 'listed' => $field->listed];
            }
        }

        return [
            'name' => $type->name,
            'label' => $type->label,
            'recordType' => $type->recordType(),
            'showInFrontend' => $type->showInFrontend,
            'titleField' => $type->title()?->name,
            'menuId' => $this->registration->menuId($type->name),
            'groups' => $groups,
            'fields' => $fields,
            'classicFields' => $classic,
            'translatable' => array_filter($type->fields, static fn (EntryField $field): bool => $field->translatable && $field->input() !== null) !== [],
        ];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/content-entries/{name}/schema', methods: ['GET'], name: 'content_entries.schema', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME)]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return EntryList::definition($this->type($request, 'read', $context))->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/content-entries/{name}', methods: ['GET'], name: 'content_entries.list', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME, query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    // The fields are free, so they can hold data of persons, e.g. of a team
    #[ListExport('eintraege', personalData: true, acl: 'custom{name}:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request, 'read', $context);
        $definition = EntryList::definition($type);

        return $this->entries->page($type, $definition->parse($request), $request->attributes->get(ListDefinition::ATTR_EXPORT) === true, $context);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-entries/{name}/{id}', methods: ['GET'], name: 'content_entries.detail', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ENTRY)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->entry($this->type($request, 'read', $context), self::id($request), $request, $context);
    }

    #[AdminRoute(path: '/content-entries/{name}', methods: ['POST'], name: 'content_entries.create', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $type = $this->type($request, 'create', $context);
        $id = $this->manager->create($type, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->entry($type, $id, $request, $context), 201);
    }

    /**
     * Changes the values sent. "changed" is the value of the last read; 409 if someone else saved in the meantime, unless
     * "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-entries/{name}/{id}', methods: ['PUT'], name: 'content_entries.update', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ENTRY)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request, 'edit', $context);
        $this->manager->update($type, self::id($request), JsonBody::decode($request), $context);

        return $this->entry($type, self::id($request), $request, $context);
    }

    /**
     * 409 with the records that select the entry, unless "force" is set.
     */
    #[AdminRoute(path: '/content-entries/{name}/{id}', methods: ['DELETE'], name: 'content_entries.delete', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ENTRY, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $type = $this->type($request, 'delete', $context);
        if (!$this->manager->delete($type, self::id($request), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown entry.');
        }
        $this->manager->refresh($type);

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several entries, each on its own: those that are selected somewhere stay and are named in the answer.
     *
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, name: string, forceable: bool}>}
     */
    #[AdminRoute(path: '/content-entries/{name}/delete', methods: ['POST'], name: 'content_entries.delete_many', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::NAME)]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $type = $this->type($request, 'delete', $context);
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_DELETE);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $result = ['deleted' => [], 'notFound' => [], 'inUse' => []];
        try {
            foreach ($ids as $id) {
                try {
                    $result[$this->manager->delete($type, $id, $force, $context) ? 'deleted' : 'notFound'][] = $id;
                } catch (ProblemException $exception) {
                    $problem = $exception->toArray();
                    if (($problem['code'] ?? null) !== 'in_use') {
                        throw $exception;
                    }
                    $result['inUse'][] = ['id' => $id, 'name' => $this->manager->label($type, $id, $context), 'forceable' => ($problem['forceable'] ?? false) === true];
                }
            }
        } finally {
            // Also if one of them fails: the pages must not show those already deleted
            if ($result['deleted'] !== []) {
                $this->manager->refresh($type);
            }
        }

        return $result;
    }

    /**
     * @param 'read'|'create'|'edit'|'delete' $privilege
     */
    private function type(Request $request, string $privilege, AdminApiContext $context): EntryType
    {
        return $this->types->get((string) $request->attributes->get('name'), $privilege, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function entry(EntryType $type, int $id, Request $request, AdminApiContext $context): array
    {
        return $this->manager->detail($type, $id, $request->getSchemeAndHttpHost(), $context);
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
