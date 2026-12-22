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
use Nuevo5\AdminApi\Media\AlbumEditor;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Albums of the media manager (docs/admin-api/media.md). The tree is in {@see MediaLibraryController::albums()}.
 */
final class MediaAlbumController
{
    /**
     * Albums of the system have negative ids.
     */
    private const ID = ['id' => '-?[1-9][0-9]{0,9}'];

    public function __construct(private readonly AlbumEditor $albums)
    {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/albums/{id}', methods: ['GET'], name: 'media.albums.detail', acl: 'mediamanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->albums->detail(self::id($request));
    }

    #[AdminRoute(path: '/media/albums', methods: ['POST'], name: 'media.albums.create', acl: 'mediamanager:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->albums->create(JsonBody::decode($request)), Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/media/albums/{id}', methods: ['PUT'], name: 'media.albums.update', acl: 'mediamanager:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return $this->albums->update(self::id($request), JsonBody::decode($request));
    }

    #[AdminRoute(path: '/media/albums/{id}/position', methods: ['PUT'], name: 'media.albums.move', acl: 'mediamanager:update', requirements: self::ID)]
    public function move(Request $request, AdminApiContext $context): Response
    {
        $this->albums->move(self::id($request), JsonBody::decode($request));

        return ResponseFactory::noContent();
    }

    #[AdminRoute(path: '/media/albums/{id}', methods: ['DELETE'], name: 'media.albums.delete', acl: 'mediamanager:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $this->albums->delete(self::id($request), QueryValue::flag($request, 'force') ?? false);

        return ResponseFactory::noContent();
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }
}
