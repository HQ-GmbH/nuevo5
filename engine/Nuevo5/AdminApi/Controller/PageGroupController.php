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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\ShopPage\PageGroups;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Groups of the shop pages, with their shops (docs/backend/shop-pages.md). The Ext JS backend spread them over the shop
 * pages, the basic settings and the form of the shop.
 */
final class PageGroupController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly PageGroups $groups)
    {
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/page-groups', methods: ['GET'], name: 'page_groups.list', acl: 'site:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->groups->list()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/page-groups/{id}', methods: ['GET'], name: 'page_groups.detail', acl: 'site:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->groups->get((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/page-groups', methods: ['POST'], name: 'page_groups.create', acl: 'site:createGroup')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->groups->get($this->groups->create(JsonBody::decode($request))), 201);
    }

    /**
     * A changed key also needs the right to change the basic settings, where the Ext JS backend has it: the templates of
     * the theme name the key.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/page-groups/{id}', methods: ['PUT'], name: 'page_groups.update', acl: 'site:updateSite', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->groups->update($id, JsonBody::decode($request), static function () use ($context): void {
            if (!$context->isAllowed('config', 'update')) {
                throw ProblemException::forbidden('Changing the key needs the right to change the basic settings.');
            }
        });

        return $this->groups->get($id);
    }

    #[AdminRoute(path: '/page-groups/{id}', methods: ['DELETE'], name: 'page_groups.delete', acl: 'site:deleteGroup', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->groups->delete((int) $request->attributes->get('id'));

        return ResponseFactory::noContent();
    }
}
