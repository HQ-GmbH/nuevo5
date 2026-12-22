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
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\ShopForm\FormPreview;
use Nuevo5\AdminApi\ShopForm\FormReader;
use Nuevo5\AdminApi\ShopForm\FormWriter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forms of the shop, e.g. the contact form, with their fields (docs/backend/forms.md). Privileges of the resource "form" as
 * in the Ext JS backend.
 */
final class ShopFormController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const FIELD_ID = ['id' => '[1-9][0-9]{0,9}', 'fieldId' => '[1-9][0-9]{0,9}'];

    private const MAX_DELETE = 100;

    public function __construct(
        private readonly Connection $connection,
        private readonly FormReader $forms,
        private readonly FormWriter $writer,
        private readonly FormPreview $preview,
    ) {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/forms/schema', methods: ['GET'], name: 'forms.schema', acl: 'form:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return FormReader::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/forms', methods: ['GET'], name: 'forms.list', acl: 'form:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('formulare', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = FormReader::definition();

        return $this->forms->list($definition->parse($request));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/forms/{id}', methods: ['GET'], name: 'forms.detail', acl: 'form:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->forms->detail((int) $request->attributes->get('id'), $request, $context);
    }

    /**
     * "fields" may contain the fields to begin with.
     */
    #[AdminRoute(path: '/forms', methods: ['POST'], name: 'forms.create', acl: 'form:createupdate')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->create(JsonBody::decode($request), $context);

        return ResponseFactory::json($this->forms->detail($id, $request, $context), 201);
    }

    /**
     * Changes the values sent, without the fields. "changed" is the value of the last read; 409 if someone else saved in
     * the meantime, unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/forms/{id}', methods: ['PUT'], name: 'forms.update', acl: 'form:createupdate', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->update($id, JsonBody::decode($request), $context);

        return $this->forms->detail($id, $request, $context);
    }

    #[AdminRoute(path: '/forms/{id}/duplicate', methods: ['POST'], name: 'forms.duplicate', acl: 'form:createupdate', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        if (array_diff(array_keys($body), ['name']) !== [] || !\is_string($body['name'] ?? null)) {
            throw ProblemException::badRequest('Send the name of the copy as "name" and nothing else.');
        }
        $id = $this->writer->duplicate((int) $request->attributes->get('id'), $body['name']);

        return ResponseFactory::json($this->forms->detail($id, $request, $context), 201);
    }

    /**
     * 409 with the texts and settings that lead to the form, unless "force" is set.
     */
    #[AdminRoute(path: '/forms/{id}', methods: ['DELETE'], name: 'forms.delete', acl: 'form:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown form.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * Deletes several forms, each on its own: those something leads to stay and are named in the answer.
     *
     * @return array{deleted: list<int>, notFound: list<int>, inUse: list<array{id: int, name: string, forceable: bool}>}
     */
    #[AdminRoute(path: '/forms/delete', methods: ['POST'], name: 'forms.delete_many', acl: 'form:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_DELETE);
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $result = ['deleted' => [], 'notFound' => [], 'inUse' => []];
        foreach ($ids as $id) {
            try {
                $result[$this->writer->delete($id, $force, $context) ? 'deleted' : 'notFound'][] = $id;
            } catch (ProblemException $exception) {
                $problem = $exception->toArray();
                if (($problem['code'] ?? null) !== 'in_use') {
                    throw $exception;
                }
                $result['inUse'][] = [
                    'id' => $id,
                    'name' => (string) $this->connection->fetchOne('SELECT name FROM s_cms_support WHERE id = ?', [$id]),
                    'forceable' => ($problem['forceable'] ?? false) === true,
                ];
            }
        }

        return $result;
    }

    /**
     * The form and its mail as a shop shows and sends them, also with values that are not saved yet. Sends no mail.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/forms/{id}/preview', methods: ['POST'], name: 'forms.preview', acl: 'form:read', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): array
    {
        return $this->preview->render((int) $request->attributes->get('id'), JsonBody::decode($request), $request);
    }

    #[AdminRoute(path: '/forms/{id}/fields', methods: ['POST'], name: 'forms.fields.create', acl: 'form:createupdate', requirements: self::ID)]
    public function createField(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->createField($id, JsonBody::decode($request));

        return ResponseFactory::json($this->forms->detail($id, $request, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/forms/{id}/fields/order', methods: ['PUT'], name: 'forms.fields.order', acl: 'form:createupdate', requirements: self::ID)]
    public function sortFields(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->sortFields($id, JsonBody::ids(JsonBody::decode($request), FormWriter::MAX_FIELDS * 10));

        return $this->forms->detail($id, $request, $context);
    }

    /**
     * Changes the values sent; "updatePlaceholders" takes a new name over into the mail of the form.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/forms/{id}/fields/{fieldId}', methods: ['PUT'], name: 'forms.fields.update', acl: 'form:createupdate', requirements: self::FIELD_ID)]
    public function updateField(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->updateField($id, (int) $request->attributes->get('fieldId'), JsonBody::decode($request));

        return $this->forms->detail($id, $request, $context);
    }

    #[AdminRoute(path: '/forms/{id}/fields/{fieldId}', methods: ['DELETE'], name: 'forms.fields.delete', acl: 'form:createupdate', requirements: self::FIELD_ID)]
    public function deleteField(Request $request, AdminApiContext $context): Response
    {
        $this->writer->deleteField((int) $request->attributes->get('id'), (int) $request->attributes->get('fieldId'));

        return ResponseFactory::noContent();
    }
}
