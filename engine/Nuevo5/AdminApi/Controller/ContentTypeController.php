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
use Nuevo5\AdminApi\ContentType\TypeManager;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Management of the content types (docs/admin-api/content-types.md): which types there are, their fields and how the
 * shop shows them. The entries have endpoints and rights of their own.
 */
final class ContentTypeController
{
    private const NAME = ['name' => '[A-Za-z0-9][A-Za-z0-9_-]{0,99}'];

    private const CONFIRM_LENGTH = 100;

    public function __construct(private readonly TypeManager $types)
    {
    }

    /**
     * @return array{types: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/content-types', methods: ['GET'], name: 'content_types.list', acl: 'contenttypemanager:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return ['types' => $this->types->all()];
    }

    /**
     * Choices of the form.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-type-options', methods: ['GET'], name: 'content_types.options', acl: 'contenttypemanager:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        return $this->types->options();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-types/{name}', methods: ['GET'], name: 'content_types.detail', acl: 'contenttypemanager:read', requirements: self::NAME)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->types->detail(self::name($request), $request->getSchemeAndHttpHost());
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-type-preview', methods: ['POST'], name: 'content_types.create.preview', acl: 'contenttypemanager:edit')]
    public function createPreview(Request $request, AdminApiContext $context): array
    {
        return $this->types->preview(null, self::settings(JsonBody::decode($request)));
    }

    #[AdminRoute(path: '/content-types', methods: ['POST'], name: 'content_types.create', acl: 'contenttypemanager:edit')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $result = $this->types->create(self::settings(JsonBody::decode($request)));

        return ResponseFactory::json($this->present($result, $request), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-types/{name}/change-preview', methods: ['POST'], name: 'content_types.update.preview', acl: 'contenttypemanager:edit', requirements: self::NAME)]
    public function updatePreview(Request $request, AdminApiContext $context): array
    {
        return $this->types->preview(self::name($request), self::settings(JsonBody::decode($request)));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-types/{name}', methods: ['PUT'], name: 'content_types.update', acl: 'contenttypemanager:edit', requirements: self::NAME)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $confirm = self::confirmation($body);
        unset($body['confirm']);

        return $this->present($this->types->update(self::name($request), $body, $confirm, $context), $request);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-types/{name}/repair', methods: ['POST'], name: 'content_types.repair', acl: 'contenttypemanager:edit', requirements: self::NAME)]
    public function repair(Request $request, AdminApiContext $context): array
    {
        return $this->present($this->types->repair(self::name($request), self::confirmation(JsonBody::decode($request)), $context), $request);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/content-types/{name}/delete-preview', methods: ['GET'], name: 'content_types.delete.preview', acl: 'contenttypemanager:delete', requirements: self::NAME)]
    public function deletePreview(Request $request, AdminApiContext $context): array
    {
        return $this->types->deletePreview(self::name($request), $context);
    }

    /**
     * @return array{notices: array<string, bool>}
     */
    #[AdminRoute(path: '/content-types/{name}', methods: ['DELETE'], name: 'content_types.delete', acl: 'contenttypemanager:delete', requirements: self::NAME, query: ['confirm'])]
    public function delete(Request $request, AdminApiContext $context): array
    {
        return ['notices' => $this->types->delete(self::name($request), QueryValue::text($request, 'confirm', self::CONFIRM_LENGTH), $context)];
    }

    /**
     * @param array{name: string, notices: array<string, bool>} $result
     *
     * @return array<string, mixed>
     */
    private function present(array $result, Request $request): array
    {
        return $this->types->detail($result['name'], $request->getSchemeAndHttpHost()) + ['notices' => $result['notices']];
    }

    private static function name(Request $request): string
    {
        return (string) $request->attributes->get('name');
    }

    /**
     * The page sends the same body for the preview and for saving.
     *
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private static function settings(array $body): array
    {
        unset($body['changed'], $body['force'], $body['confirm']);

        return $body;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function confirmation(array $body): ?string
    {
        $confirm = $body['confirm'] ?? null;
        if ($confirm !== null && !\is_string($confirm)) {
            throw ProblemException::badRequest('"confirm" must be the value of the preview.');
        }

        return $confirm;
    }
}
