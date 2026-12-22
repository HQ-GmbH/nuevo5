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
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shipping\Holidays;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holidays for shipping methods (docs/backend/shipping-methods.md). Privileges of the resource "shipping", as in the
 * Ext JS backend, where holidays could only be chosen.
 */
final class HolidayController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly Holidays $holidays)
    {
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/holidays', methods: ['GET'], name: 'holidays.list', acl: 'shipping:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->holidays->all()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/holidays/{id}', methods: ['GET'], name: 'holidays.detail', acl: 'shipping:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->holidays->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/holidays', methods: ['POST'], name: 'holidays.create', acl: 'shipping:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->holidays->load($this->holidays->save(null, JsonBody::decode($request))), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/holidays/{id}', methods: ['PUT'], name: 'holidays.update', acl: 'shipping:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return $this->holidays->load($this->holidays->save((int) $request->attributes->get('id'), JsonBody::decode($request)));
    }

    /**
     * ?force=1 confirms that shipping methods are offered on this day again.
     */
    #[AdminRoute(path: '/holidays/{id}', methods: ['DELETE'], name: 'holidays.delete', acl: 'shipping:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->holidays->delete((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context);

        return ResponseFactory::noContent();
    }
}
