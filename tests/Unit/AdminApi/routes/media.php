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

/*
 * Admin API, module "media": every route with its method, path and privilege (tests/Unit/AdminApi/RoutingTest.php).
 */
return [
    'media.list' => ['GET /v1/media', 'mediamanager:read'],
    'media.schema' => ['GET /v1/media/schema', 'mediamanager:read'],
    'media.resolve' => ['GET /v1/media/resolve', 'mediamanager:read'],
    'media.albums' => ['GET /v1/media/albums', 'mediamanager:read'],
    'media.upload' => ['POST /v1/media', 'mediamanager:upload'],
    'media.options' => ['GET /v1/media/options', 'mediamanager:read'],
    'media.detail' => ['GET /v1/media/{id}', 'mediamanager:read'],
    'media.update' => ['PUT /v1/media/{id}', 'mediamanager:update'],
    'media.replace' => ['POST /v1/media/{id}/file', 'mediamanager:update'],
    'media.download' => ['GET /v1/media/{id}/download', 'mediamanager:read'],
    'media.move' => ['POST /v1/media/move', 'mediamanager:update'],
    'media.trash' => ['POST /v1/media/trash', 'mediamanager:delete'],
    'media.albums.detail' => ['GET /v1/media/albums/{id}', 'mediamanager:read'],
    'media.albums.create' => ['POST /v1/media/albums', 'mediamanager:create'],
    'media.albums.update' => ['PUT /v1/media/albums/{id}', 'mediamanager:update'],
    'media.albums.move' => ['PUT /v1/media/albums/{id}/position', 'mediamanager:update'],
    'media.albums.delete' => ['DELETE /v1/media/albums/{id}', 'mediamanager:delete'],
    'media.cleanup.list' => ['GET /v1/media/cleanup-runs', 'mediamanager:read'],
    'media.cleanup.create' => ['POST /v1/media/cleanup-runs', 'mediamanager:delete'],
    'media.cleanup.detail' => ['GET /v1/media/cleanup-runs/{id}', 'mediamanager:read'],
    'media.cleanup.items' => ['GET /v1/media/cleanup-runs/{id}/items', 'mediamanager:read'],
    'media.cleanup.select' => ['PUT /v1/media/cleanup-runs/{id}/selection', 'mediamanager:delete'],
    'media.cleanup.apply' => ['POST /v1/media/cleanup-runs/{id}/apply', 'mediamanager:delete'],
    'media.cleanup.undo' => ['POST /v1/media/cleanup-runs/{id}/undo', 'mediamanager:delete'],
    'media.cleanup.cancel' => ['POST /v1/media/cleanup-runs/{id}/cancel', 'mediamanager:delete'],
    'media.cleanup.resume' => ['POST /v1/media/cleanup-runs/{id}/resume', 'mediamanager:delete'],
    'media.thumbnails.list' => ['GET /v1/media/thumbnail-runs', 'mediamanager:read'],
    'media.thumbnails.create' => ['POST /v1/media/thumbnail-runs', 'mediamanager:update'],
    'media.thumbnails.cancel' => ['POST /v1/media/thumbnail-runs/{id}/cancel', 'mediamanager:update'],
];
