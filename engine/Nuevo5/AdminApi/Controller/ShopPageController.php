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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\ShopPage\PageGroups;
use Nuevo5\AdminApi\ShopPage\PageReader;
use Nuevo5\AdminApi\ShopPage\PageWriter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop pages: tree, list and form (docs/backend/shop-pages.md). Privileges of the resource "site" as in the Ext JS
 * backend.
 */
final class ShopPageController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly PageReader $pages,
        private readonly PageWriter $writer,
        private readonly PageGroups $groups,
    ) {
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/shop-pages/schema', methods: ['GET'], name: 'shop_pages.schema', acl: 'site:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return PageReader::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/shop-pages', methods: ['GET'], name: 'shop_pages.list', acl: 'site:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('shopseiten', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = PageReader::definition();

        return $this->pages->list($definition->parse($request));
    }

    /**
     * All groups and pages at once: a shop has some dozens.
     *
     * @return array{groups: list<array<string, mixed>>, pages: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/shop-pages/tree', methods: ['GET'], name: 'shop_pages.tree', acl: 'site:read')]
    public function tree(Request $request, AdminApiContext $context): array
    {
        return ['groups' => $this->groups->list(), 'pages' => $this->pages->tree()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-pages/{id}', methods: ['GET'], name: 'shop_pages.detail', acl: 'site:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->pages->detail((int) $request->attributes->get('id'), $request, $context);
    }

    #[AdminRoute(path: '/shop-pages', methods: ['POST'], name: 'shop_pages.create', acl: 'site:createSite')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->writer->create(JsonBody::decode($request), $context);

        return ResponseFactory::json($this->pages->detail($id, $request, $context), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-pages/{id}', methods: ['PUT'], name: 'shop_pages.update', acl: 'site:updateSite', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->writer->update($id, JsonBody::decode($request), $context);

        return $this->pages->detail($id, $request, $context);
    }

    #[AdminRoute(path: '/shop-pages/{id}/position', methods: ['PUT'], name: 'shop_pages.move', acl: 'site:updateSite', requirements: self::ID)]
    public function move(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        foreach (['parentId', 'previousId'] as $name) {
            $value = $body[$name] ?? null;
            if (!\array_key_exists($name, $body) || $value !== null && (!\is_int($value) || $value < 1)) {
                throw ProblemException::badRequest(\sprintf('"%s" is required: an id or null.', $name));
            }
        }
        $this->writer->move((int) $request->attributes->get('id'), $body['parentId'], $body['previousId']);

        return ResponseFactory::noContent();
    }

    /**
     * 409 with the texts that link to the page, unless "force" is set.
     */
    #[AdminRoute(path: '/shop-pages/{id}', methods: ['DELETE'], name: 'shop_pages.delete', acl: 'site:deleteSite', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->writer->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }
}
