<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class TablesController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(private readonly SizeTables $tables)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/tables', methods: ['GET'], name: 'plugin.acme_size_advisor.tables', acl: 'acme_size_advisor:read')]
    public function tables(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->tables->all()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/tables/{id}', methods: ['GET'], name: 'plugin.acme_size_advisor.table', acl: 'acme_size_advisor:read', requirements: self::ID)]
    public function table(Request $request, AdminApiContext $context): array
    {
        return $this->tables->find((int) $request->attributes->get('id')) ?? throw ProblemException::notFound();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/tables', methods: ['POST'], name: 'plugin.acme_size_advisor.table_create', acl: 'acme_size_advisor:update')]
    public function create(Request $request, AdminApiContext $context): array
    {
        return ['id' => $this->tables->save(null, SizeTables::read(JsonBody::decode($request)))];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/plugins/acme-size-advisor/tables/{id}', methods: ['PUT'], name: 'plugin.acme_size_advisor.table_update', acl: 'acme_size_advisor:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return ['id' => $this->tables->save((int) $request->attributes->get('id'), SizeTables::read(JsonBody::decode($request)))];
    }

    #[AdminRoute(path: '/plugins/acme-size-advisor/tables/{id}', methods: ['DELETE'], name: 'plugin.acme_size_advisor.table_delete', acl: 'acme_size_advisor:update', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->tables->delete((int) $request->attributes->get('id'));

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
